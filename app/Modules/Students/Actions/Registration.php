<?php

declare(strict_types=1);

namespace App\Modules\Students\Actions;

use App\Modules\Admissions\Models\Applicant;
use App\Modules\Admissions\Models\ApplicantStatus;
use App\Modules\Guardians\Actions\Guardians;
use App\Modules\Guardians\Models\Guardian;
use App\Modules\Identity\Contracts\Identity;
use App\Modules\LearnerIdentity\Matching\MatchResult;
use App\Modules\LearnerIdentity\Matching\NameKey;
use App\Modules\LearnerIdentity\Matching\OwnRecord;
use App\Modules\LearnerIdentity\Service\LearnerIdentityService;
use App\Modules\LearnerIdentity\Service\ReuseDecision;
use App\Modules\Students\CustomFields\CustomFields;
use App\Modules\Students\Ids\StudentIdGenerator;
use App\Modules\Students\Models\PreviousSchoolReference;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Models\StudentIdentifier;
use App\Modules\Students\Models\StudentStatus;
use App\Modules\Students\Support\LiberianPhone;
use App\Support\Audit\AuditDomain;
use App\Support\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The registrar flow (§10.2.2 C, §10.2.3 Registered; Prompt 16 task 9; ADR 0021 §6–§7):
 *   1. check(): validate, call the central match, add the school's OWN records that look like the same person;
 *   2. register(): the registrar confirms "same learner" (with the verification method) or "new learner"; the central
 *      service gives the Learner ID; the school issues its Student ID in the same school transaction that saves the
 *      student, guardians, custom fields and previous school; the central registration then becomes active.
 * A retry with the same identity check returns the same student (registration_key). Nothing is merged automatically.
 */
final class Registration
{
    public function __construct(
        private readonly StudentAuthority $authority,
        private readonly LearnerIdentityService $identity,
        private readonly StudentIdGenerator $ids,
        private readonly Guardians $guardians,
        private readonly CustomFields $customFields,
        private readonly StudentLifecycle $lifecycle,
        private readonly AuditLogger $audit,
        private readonly CentralRegistrationSync $central,
    ) {}

    public function check(?Identity $actor, RegistrationInput $input): MatchResult
    {
        $this->authority->requireRegistration($actor);
        // Core and school-defined fields are checked together, so every error shows at once (§30.3 beginner-first).
        $errors = [];
        try {
            $input = $input->validated();
        } catch (StudentRefused $e) {
            $errors = $e->errors;
        }
        try {
            $this->customFields->validate('student', $input->custom);
        } catch (StudentRefused $e) {
            $errors += $e->errors;
        }
        if ($errors !== []) {
            throw StudentRefused::fields($errors);
        }
        $network = $this->identity->match($actor, $input->matchFields());

        return new MatchResult($network->requestId, $network->candidates, $this->ownRecords($input));
    }

    public function register(?Identity $actor, RegistrationInput $input, string $matchRequestId, ?ReuseDecision $reuse): Student
    {
        $this->authority->requireRegistration($actor);
        $input = $input->validated();
        $custom = $this->customFields->validate('student', $input->custom);

        $existing = Student::query()->where('registration_key', $matchRequestId)->first();
        if ($existing !== null) {
            // A retry completes a central registration left pending by an earlier failure (review C16-4).
            $this->central->afterCommit($existing);

            return $existing;
        }
        $applicant = null;
        if ($input->applicantId !== null) {
            // Linking an application is an admissions action as well (§29.A.3 "Applicant data restricted").
            $this->authority->require($actor, StudentAuthority::ADMISSIONS);
            $applicant = Applicant::query()->find($input->applicantId);
            if ($applicant === null || $applicant->status !== ApplicantStatus::Accepted || $applicant->registered_student_id !== null) {
                throw new StudentRefused('Only an accepted application that is not registered yet can be registered.');
            }
        }

        $admitted = $input->admissionDate();
        $this->ids->assertCanIssue($admitted->year);
        $reservation = $this->identity->reserve($actor, $matchRequestId, $input->matchFields(), $reuse, $admitted->year);

        $this->ids->prepare($admitted->year);
        $student = DB::connection('tenant')->transaction(function () use ($actor, $input, $custom, $matchRequestId, $reservation, $admitted, $applicant) {
            $now = CarbonImmutable::now('UTC');
            if ($applicant !== null) {
                // Locked and re-checked inside the school transaction (review C16-5): two registrars registering the
                // same accepted application at once get one student; the unique key on students.applicant_id backs it.
                $applicant = Applicant::query()->whereKey($applicant->id)->lockForUpdate()->first();
                if ($applicant === null || $applicant->status !== ApplicantStatus::Accepted || $applicant->registered_student_id !== null) {
                    throw new StudentRefused('Only an accepted application that is not registered yet can be registered.');
                }
            }
            $studentId = $this->ids->next($admitted->year);
            $student = new Student;
            $student->forceFill([
                'learner_id' => $reservation->learnerId, 'student_id' => $studentId, 'admission_year' => $admitted->year, 'admitted_on' => $admitted->toDateString(),
                'first_name' => $input->firstName, 'middle_name' => $input->middleName, 'last_name' => $input->lastName, 'preferred_name' => $input->preferredName,
                'name_key' => NameKey::of($input->firstName, $input->lastName), 'date_of_birth' => $input->dateOfBirth, 'sex' => $input->sex,
                'status' => StudentStatus::Registered, 'status_changed_at' => $now, 'applicant_id' => $applicant?->id, 'registration_key' => $matchRequestId,
            ])->save();

            $by = $actor?->identityId();
            foreach ([['learner_id', $reservation->learnerId, null, $reservation->reused ? 'Existing Learner ID, verified' : 'New Learner ID'], ['student_id', $studentId, null, 'Issued at registration']] as [$kind, $value, $authority, $reason]) {
                (new StudentIdentifier)->forceFill(['student_id' => $student->id, 'kind' => $kind, 'value' => $value, 'authority' => $authority,
                    'valid_from' => $now, 'reason' => $reason, 'recorded_by' => $by, 'created_at' => $now])->save();
            }
            foreach ($input->externalIds as $external) {
                (new StudentIdentifier)->forceFill(['student_id' => $student->id, 'kind' => 'external', 'value' => mb_substr($external['number'], 0, 64),
                    'authority' => mb_substr($external['authority'], 0, 120), 'verification_method' => 'declared', 'valid_from' => $now, 'recorded_by' => $by, 'created_at' => $now])->save();
            }
            $this->lifecycle->record($student, null, StudentStatus::Registered, $admitted->toDateString(), $reservation->reused ? 'Registered with a verified existing Learner ID' : 'Registered', null, $by);
            foreach ($input->guardians as $guardian) {
                $this->guardians->attach($student, $guardian);
            }
            $this->customFields->save('student', $student->id, $custom);
            if ($input->previousSchool !== []) {
                (new PreviousSchoolReference)->forceFill([
                    'student_id' => $student->id, 'school_name' => $input->previousSchool['school_name'] ?? '', 'school_code' => $input->previousSchool['school_code'] ?? null,
                    'previous_student_id' => isset($input->previousSchool['student_id']) ? strtoupper($input->previousSchool['student_id']) : null,
                    'previous_class' => $input->previousSchool['class'] ?? null, 'admitted_on' => $input->previousSchool['admitted_on'] ?? null,
                    'departed_on' => $input->previousSchool['departed_on'] ?? null,
                ])->save();
            }
            if ($applicant !== null) {
                $applicant->forceFill(['registered_student_id' => $student->id])->save();
            }
            $this->audit->record('students.registered', $student, after: ['student_id' => $studentId, 'reused_identity' => $reservation->reused,
                'flagged_for_review' => $reservation->flaggedForReview], domain: AuditDomain::School);

            return $student;
        });

        $this->central->afterCommit($student);

        return $student;
    }

    /**
     * The school's own students and applicants that look like the same person (§14.4.3 server check): same name and
     * date of birth, the presented Learner ID, or the same guardian phone with the same first initial.
     *
     * @return list<OwnRecord>
     */
    private function ownRecords(RegistrationInput $input): array
    {
        $key = NameKey::of($input->firstName, $input->lastName);
        $found = [];
        $add = function (Student $s, string $reason) use (&$found) {
            $found['s'.$s->id] ??= new OwnRecord('student', $s->id, $s->fullName(), $s->student_id, $s->status->label(), $reason);
        };

        foreach (Student::query()->where('name_key', $key)->whereDate('date_of_birth', $input->dateOfBirth)->limit(10)->get() as $student) {
            $add($student, 'Same name and date of birth');
        }
        if ($input->presentedLearnerId !== null) {
            foreach (Student::query()->where('learner_id', $input->presentedLearnerId)->limit(5)->get() as $student) {
                $add($student, 'Has the Learner ID you entered');
            }
        }
        $phones = array_values(array_filter(array_map(fn ($g) => LiberianPhone::normalize($g->phone), $input->guardians)));
        if ($phones !== []) {
            $initial = NameKey::initial($input->firstName);
            $guardianIds = Guardian::query()->whereIn('phone', $phones)->limit(20)->pluck('id');
            $students = Student::query()->whereIn('id', DB::connection('tenant')->table('student_guardians')->whereIn('guardian_id', $guardianIds)->limit(50)->pluck('student_id'))
                ->whereDate('date_of_birth', $input->dateOfBirth)->limit(10)->get();
            foreach ($students as $student) {
                if (NameKey::initial($student->first_name) === $initial) {
                    $add($student, 'Same guardian phone, first initial and date of birth');
                }
            }
        }
        foreach (Applicant::query()->where('name_key', $key)->whereDate('date_of_birth', $input->dateOfBirth)->whereNull('registered_student_id')
            ->whereNotIn('id', array_filter([$input->applicantId]))->limit(5)->get() as $applicant) {
            $found['a'.$applicant->id] ??= new OwnRecord('applicant', $applicant->id, $applicant->fullName(), null, $applicant->status->label(), 'An application with the same name and date of birth');
        }

        return array_values($found);
    }
}
