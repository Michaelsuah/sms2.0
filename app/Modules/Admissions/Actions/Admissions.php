<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Actions;

use App\Modules\AcademicCalendar\Api\AcademicCalendar;
use App\Modules\Admissions\Models\Applicant;
use App\Modules\Admissions\Models\ApplicantReview;
use App\Modules\Admissions\Models\ApplicantStatus;
use App\Modules\Identity\Contracts\Identity;
use App\Modules\LearnerIdentity\Matching\NameKey;
use App\Modules\Students\Actions\RegistrationInput;
use App\Modules\Students\Actions\StudentAuthority;
use App\Modules\Students\Actions\StudentRefused;
use App\Modules\Students\CustomFields\CustomFields;
use App\Modules\Students\Support\LiberianPhone;
use App\Support\Audit\AuditDomain;
use App\Support\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Applicant & Admissions Management, the foundation (§10.2, §10.2.1, §10.2.3; STU-04; ADR 0021 §11). Centrally activated
 * (D-49): every action needs admissions.manage AND the Admissions feature. An offer creates no registration; an ACCEPTED
 * application is registered through the same Learner Identity flow as any learner (Registration, with the applicant
 * id), which links it to the student. The offer letter is a note until its document type exists (Prompt 27); the
 * website application form is Prompt 33.
 */
final class Admissions
{
    public function __construct(
        private readonly StudentAuthority $authority,
        private readonly CustomFields $customFields,
        private readonly AuditLogger $audit,
    ) {}

    /** @param array<string, mixed> $data first_name, middle_name, last_name, date_of_birth, sex, guardian_name, guardian_phone, academic_level_id, academic_year_id, custom */
    public function receive(?Identity $actor, array $data): Applicant
    {
        $this->authority->require($actor, StudentAuthority::ADMISSIONS);
        $input = RegistrationInput::fromArray($data)->validated();
        $errors = [];
        $guardianName = is_string($data['guardian_name'] ?? null) ? trim($data['guardian_name']) : '';
        $guardianPhone = is_string($data['guardian_phone'] ?? null) && trim($data['guardian_phone']) !== '' ? LiberianPhone::normalize($data['guardian_phone']) : null;
        if (mb_strlen($guardianName) > 160) {
            $errors['guardian_name'] = 'Keep the name under 160 characters.';
        }
        if (is_string($data['guardian_phone'] ?? null) && trim($data['guardian_phone']) !== '' && $guardianPhone === null) {
            $errors['guardian_phone'] = LiberianPhone::message();
        }
        $level = is_string($data['academic_level_id'] ?? null) && $data['academic_level_id'] !== '' ? $data['academic_level_id'] : null;
        $year = is_string($data['academic_year_id'] ?? null) && $data['academic_year_id'] !== '' ? $data['academic_year_id'] : null;
        if ($level !== null && app(AcademicCalendar::class)->level($level)?->retired !== false) {
            $errors['academic_level_id'] = 'Choose a level your school offers.';
        }
        if ($year !== null && app(AcademicCalendar::class)->year($year) === null) {
            $errors['academic_year_id'] = 'Choose one of your school\'s academic years.';
        }
        try {
            $custom = $this->customFields->validate('applicant', is_array($data['custom'] ?? null) ? $data['custom'] : []);
        } catch (StudentRefused $e) {
            $errors += $e->errors;
            $custom = [];
        }
        if ($errors !== []) {
            throw StudentRefused::fields($errors);
        }

        return DB::connection('tenant')->transaction(function () use ($actor, $input, $guardianName, $guardianPhone, $level, $year, $custom) {
            $applicant = new Applicant;
            $applicant->forceFill([
                'first_name' => $input->firstName, 'middle_name' => $input->middleName, 'last_name' => $input->lastName,
                'name_key' => NameKey::of($input->firstName, $input->lastName), 'date_of_birth' => $input->dateOfBirth, 'sex' => $input->sex,
                'guardian_name' => $guardianName === '' ? null : $guardianName, 'guardian_phone' => $guardianPhone,
                'academic_level_id' => $level, 'academic_year_id' => $year, 'status' => ApplicantStatus::Received,
            ])->save();
            $this->customFields->save('applicant', $applicant->id, $custom);
            $this->step($applicant, null, ApplicantStatus::Received, null, $actor->identityId());
            $this->audit->record('admissions.received', $applicant, domain: AuditDomain::School);

            return $applicant;
        });
    }

    public function move(?Identity $actor, Applicant $applicant, ApplicantStatus $to, ?string $note = null): void
    {
        $this->authority->require($actor, StudentAuthority::ADMISSIONS);
        $note = $note === null || trim($note) === '' ? null : trim($note);
        if ($note !== null && mb_strlen($note) > 1000) {
            throw StudentRefused::fields(['note' => 'Keep the note under 1000 characters.']);
        }
        if ($to === ApplicantStatus::Rejected && ($note === null || mb_strlen($note) < 5)) {
            throw StudentRefused::fields(['note' => 'Say why the application is not admitted (at least 5 characters).']);
        }
        if ($to === ApplicantStatus::Offered && ($note === null || mb_strlen($note) < 5)) {
            throw StudentRefused::fields(['note' => 'Write the offer (class, start date, conditions) — at least 5 characters.']);
        }

        DB::connection('tenant')->transaction(function () use ($actor, $applicant, $to, $note) {
            $locked = Applicant::query()->whereKey($applicant->id)->lockForUpdate()->firstOrFail();
            $from = $locked->status;
            if (! in_array($to, $from->next(), true)) {
                throw new StudentRefused("An application that is {$from->label()} cannot become {$to->label()}.");
            }
            $locked->forceFill(['status' => $to] + ($to === ApplicantStatus::Offered ? ['offer_note' => $note] : [])
                + (in_array($to, [ApplicantStatus::Accepted, ApplicantStatus::Rejected], true) ? ['decided_at' => CarbonImmutable::now('UTC')] : []))->save();
            $this->step($locked, $from, $to, $note, $actor->identityId());
            $this->audit->record('admissions.status_changed', $locked, before: ['status' => $from->value], after: ['status' => $to->value], domain: AuditDomain::School);
            $applicant->setRawAttributes($locked->getAttributes(), true);
        });
    }

    /**
     * The registration form values for an accepted application (registration happens through Registration with the
     * applicant id, so the Learner Identity check always runs).
     *
     * @return array<string, mixed>
     */
    public function registrationDraft(?Identity $actor, Applicant $applicant): array
    {
        $this->authority->require($actor, StudentAuthority::ADMISSIONS);
        if ($applicant->status !== ApplicantStatus::Accepted || $applicant->registered_student_id !== null) {
            throw new StudentRefused('Only an accepted application that is not registered yet can be registered.');
        }
        $guardian = $applicant->guardian_name === null ? [] : explode(' ', $applicant->guardian_name, 2);

        return [
            'first_name' => $applicant->first_name, 'middle_name' => $applicant->middle_name, 'last_name' => $applicant->last_name,
            'date_of_birth' => $applicant->date_of_birth->toDateString(), 'sex' => $applicant->sex, 'applicant_id' => $applicant->id,
            'guardians' => $applicant->guardian_phone === null ? [] : [['first_name' => $guardian[0] ?? '', 'last_name' => $guardian[1] ?? '', 'phone' => $applicant->guardian_phone,
                'relationship' => 'guardian', 'primary' => true]],
        ];
    }

    private function step(Applicant $applicant, ?ApplicantStatus $from, ApplicantStatus $to, ?string $note, ?string $by): void
    {
        (new ApplicantReview)->forceFill(['applicant_id' => $applicant->id, 'from_status' => $from, 'to_status' => $to, 'note' => $note,
            'recorded_by' => $by, 'created_at' => CarbonImmutable::now('UTC')])->save();
    }
}
