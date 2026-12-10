<?php

declare(strict_types=1);

namespace App\Modules\Students\Actions;

use App\Modules\Identity\Contracts\Identity;
use App\Modules\LearnerIdentity\Changes\IdentityChanges;
use App\Modules\LearnerIdentity\Ids\LearnerIdentityRefused;
use App\Modules\LearnerIdentity\Matching\NameKey;
use App\Modules\LearnerIdentity\Service\LearnerIdentityService;
use App\Modules\Students\CustomFields\CustomFields;
use App\Modules\Students\Models\PreviousSchoolReference;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Models\StudentIdentifier;
use App\Support\Audit\AuditDomain;
use App\Support\Audit\AuditLogger;
use App\Support\Files\FileStore;
use App\Support\Files\PhotoSanitizer;
use App\Support\Files\StoredFile;
use App\Support\Files\TenantFileObject;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Changes to a student record (§10.2, §10.2.1, §10.2.2 E–G; STU-01, STU-03, LID-04). Every action authorizes on the
 * server (StudentAuthority), works in the resolved school only, and refuses changes to a learner who has left until
 * re-enrolled (§10.2.3). The Learner ID and Student ID are never edited here: a correction of the central identity
 * is REQUESTED from AfroLandTech (§10.2.2 G) and done there by two people.
 */
final class Students
{
    public const PHOTO_TYPES = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png'];

    public const PHOTO_MAX_BYTES = 2 * 1024 * 1024;

    public const PHOTO_MAX_SIDE = 4000;

    /** Photos of minors: short-lived links only (§18, data-privacy). */
    public const PHOTO_LINK_SECONDS = 300;

    public function __construct(
        private readonly StudentAuthority $authority,
        private readonly CustomFields $customFields,
        private readonly AuditLogger $audit,
        private readonly FileStore $files,
        private readonly LearnerIdentityService $identity,
        private readonly IdentityChanges $changes,
    ) {}

    /** @param array<string, mixed> $data first_name, middle_name, last_name, preferred_name, date_of_birth, sex */
    public function updateDetails(?Identity $actor, Student $student, array $data): void
    {
        $this->authority->require($actor, StudentAuthority::EDIT);
        StudentLifecycle::requireWritable($student);
        $input = RegistrationInput::fromArray($data + ['admitted_on' => $student->admitted_on->toDateString()])->validated();
        $fields = ['first_name' => $input->firstName, 'middle_name' => $input->middleName, 'last_name' => $input->lastName,
            'preferred_name' => $input->preferredName, 'date_of_birth' => $input->dateOfBirth, 'sex' => $input->sex];
        $changed = array_keys(array_filter($fields, fn ($value, $key) => (string) $value !== (string) ($key === 'date_of_birth' ? $student->date_of_birth->toDateString() : $student->getAttribute($key)), ARRAY_FILTER_USE_BOTH));
        if ($changed === []) {
            return;
        }
        $student->forceFill($fields + ['name_key' => NameKey::of($input->firstName, $input->lastName)])->save();
        // Field names only; the school's own audit log keeps who changed which field and when (§18.2).
        $this->audit->record('students.details_updated', $student, after: ['fields' => $changed], domain: AuditDomain::School);

        // The central registry changes only through a two-person correction (§10.2.2 G). A change to the legal name,
        // date of birth or sex in the school record therefore files that request for AfroLandTech (review F16-10),
        // so the two never drift apart silently. If filing fails, the school's change stands and the page says so.
        $legal = array_values(array_intersect($changed, IdentityChanges::CORRECTABLE));
        if ($legal !== []) {
            $after = [];
            foreach ($legal as $field) {
                $after[$field] = $fields[$field] === null ? null : (string) $fields[$field];
            }
            try {
                app(IdentityChanges::class)->requestCorrection($actor, $student->learner_id, $after,
                    'Changed in the school record: '.implode(', ', array_map(fn ($f) => str_replace('_', ' ', $f), $legal)),
                    'School record updated by the school; see the school audit log');
            } catch (StudentRefused|LearnerIdentityRefused $e) {
                $this->lastNotice = 'Saved. The change could not be sent to AfroLandTech for the Learner ID record: '.$e->getMessage();
            }
        }
    }

    /** A message for the page after an action that partly succeeded (set by updateDetails). */
    public ?string $lastNotice = null;

    /** @param array<string, mixed> $input key => value of the school's student form fields */
    public function updateCustomFields(?Identity $actor, Student $student, array $input): void
    {
        $this->authority->require($actor, StudentAuthority::EDIT);
        StudentLifecycle::requireWritable($student);
        $values = $this->customFields->validate('student', $input);
        DB::connection('tenant')->transaction(fn () => $this->customFields->save('student', $student->id, $values));
        $this->audit->record('students.custom_fields_updated', $student, after: ['fields' => count($values)], domain: AuditDomain::School);
    }

    public function setPhoto(?Identity $actor, Student $student, string $contents, string $extension): void
    {
        $this->authority->require($actor, StudentAuthority::EDIT);
        StudentLifecycle::requireWritable($student);
        $extension = strtolower($extension);
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($contents);
        if ($contents === '' || ! isset(self::PHOTO_TYPES[$extension]) || $mime !== self::PHOTO_TYPES[$extension] || strlen($contents) > self::PHOTO_MAX_BYTES) {
            throw StudentRefused::fields(['photo' => 'Choose a JPG or PNG photo of at most 2 MB.']);
        }
        // Pixel dimensions are checked BEFORE the image is decoded (review S16-6): a small file can declare a huge
        // image and exhaust memory when decoded. Limit 4,000 × 4,000 pixels [IMPL-REC].
        $size = @getimagesizefromstring($contents);
        if ($size === false || $size[0] < 1 || $size[1] < 1 || $size[0] > self::PHOTO_MAX_SIDE || $size[1] > self::PHOTO_MAX_SIDE) {
            throw StudentRefused::fields(['photo' => 'Choose a JPG or PNG photo of at most 4,000 × 4,000 pixels.']);
        }
        // Metadata (EXIF/XMP: device, GPS) is removed before storage (data minimisation; minors). A photo the cleaner
        // cannot read is refused in plain words, never a server error.
        try {
            $contents = app(PhotoSanitizer::class)->clean($contents, $extension);
        } catch (\Throwable $e) {
            report($e);

            throw StudentRefused::fields(['photo' => 'This photo could not be read. Choose another JPG or PNG photo.']);
        }
        $file = $this->files->put($contents, new StoredFile('students', $extension, StudentAuthority::VIEW, 'school', 'student', $student->id),
            by: $actor);
        $student->forceFill(['photo_file_id' => $file->id])->save();
        $this->audit->record('students.photo_changed', $student, after: ['file' => $file->id], domain: AuditDomain::School);
    }

    /** A short-lived signed link for a holder of students.view, or null when there is no photo. */
    public function photoUrl(?Identity $actor, Student $student): ?string
    {
        $this->authority->requireView($actor);
        if (! $this->authority->canSee($actor, $student)) {
            throw new AuthorizationException('You are not permitted to do this.');
        }
        if ($student->photo_file_id === null) {
            return null;
        }
        $file = TenantFileObject::query()->find($student->photo_file_id);

        return $file === null ? null : $this->files->temporaryUrl($file, $actor, self::PHOTO_LINK_SECONDS);
    }

    /** @param array<string, string> $data school_name, school_code, student_id, class, admitted_on, departed_on, notes */
    public function addPreviousSchool(?Identity $actor, Student $student, array $data): PreviousSchoolReference
    {
        $this->authority->require($actor, StudentAuthority::EDIT);
        StudentLifecycle::requireWritable($student);
        $previous = array_filter(array_intersect_key($data, array_flip(['school_name', 'school_code', 'student_id', 'class', 'admitted_on', 'departed_on'])), fn (string $v) => trim($v) !== '');
        $input = RegistrationInput::fromArray(['first_name' => $student->first_name, 'last_name' => $student->last_name,
            'date_of_birth' => $student->date_of_birth->toDateString(), 'admitted_on' => $student->admitted_on->toDateString(), 'previous_school' => $previous + ['school_name' => '']]);
        if (trim($data['school_name'] ?? '') === '') {
            throw StudentRefused::fields(['previous_school.school_name' => 'Enter the previous school\'s name.']);
        }
        $input = $input->validated();
        $notes = trim($data['notes'] ?? '');
        if (mb_strlen($notes) > 500) {
            throw StudentRefused::fields(['previous_school.notes' => 'Keep the notes under 500 characters.']);
        }
        $reference = new PreviousSchoolReference;
        $reference->forceFill([
            'student_id' => $student->id, 'school_name' => $input->previousSchool['school_name'], 'school_code' => $input->previousSchool['school_code'] ?? null,
            'previous_student_id' => isset($input->previousSchool['student_id']) ? strtoupper($input->previousSchool['student_id']) : null,
            'previous_class' => $input->previousSchool['class'] ?? null, 'admitted_on' => $input->previousSchool['admitted_on'] ?? null,
            'departed_on' => $input->previousSchool['departed_on'] ?? null, 'notes' => $notes === '' ? null : $notes,
        ])->save();
        $this->audit->record('students.previous_school_added', $student, after: ['reference' => $reference->id], domain: AuditDomain::School);

        return $reference;
    }

    /** An external or national identifier (§10.2.2 E; EV-07: optional, recorded manually, never required). */
    public function addExternalId(?Identity $actor, Student $student, string $authority, string $number, string $method): void
    {
        $this->authority->require($actor, StudentAuthority::EDIT);
        StudentLifecycle::requireWritable($student);
        if (trim($authority) === '' || trim($number) === '' || mb_strlen(trim($authority)) > 120 || mb_strlen(trim($number)) > 64) {
            throw StudentRefused::fields(['external' => 'Enter the issuing authority (up to 120 characters) and the number (up to 64).']);
        }
        $this->identity->recordExternalId($actor, $student->learner_id, $authority, $number, $method);
        $now = CarbonImmutable::now('UTC');
        (new StudentIdentifier)->forceFill(['student_id' => $student->id, 'kind' => 'external', 'value' => trim($number), 'authority' => trim($authority),
            'verification_method' => $method, 'valid_from' => $now, 'recorded_by' => $actor->identityId(), 'created_at' => $now])->save();
        $this->audit->record('students.external_id_added', $student, after: ['method' => $method], domain: AuditDomain::School);
    }

    /**
     * Asks AfroLandTech to correct this learner's central identity, or to review a suspected duplicate (§10.2.2 G "on
     * request from a school"). The school never sees the other learner's details; it may give the other learner's
     * Learner ID if the family showed it.
     *
     * @param  array<string, string>  $after  correction: first_name, middle_name, last_name, date_of_birth, sex
     */
    public function requestIdentityChange(?Identity $actor, Student $student, string $kind, array $after, ?string $otherLearnerId, string $reason, string $evidence): string
    {
        $this->authority->require($actor, StudentAuthority::EDIT);

        return match ($kind) {
            'correction' => $this->changes->requestCorrection($actor, $student->learner_id, $after, $reason, $evidence),
            'duplicate' => $this->changes->requestDuplicateReview($actor, $student->learner_id, $otherLearnerId, $reason, $evidence),
            default => throw new LogicException('Unknown identity request.'),
        };
    }
}
