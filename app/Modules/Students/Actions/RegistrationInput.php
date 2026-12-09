<?php

declare(strict_types=1);

namespace App\Modules\Students\Actions;

use App\Modules\Guardians\Actions\GuardianInput;
use App\Modules\Guardians\Actions\Guardians;
use App\Modules\LearnerIdentity\Ids\LearnerIdAllocator;
use App\Modules\LearnerIdentity\Matching\MatchFields;
use App\Modules\Students\Support\LiberianPhone;
use Carbon\CarbonImmutable;

/**
 * What the registrar enters to register a learner (§10.2.2 C, §10.2.1, §10.2.2 E–F). validated() checks the core
 * fields on the server and returns a normalized copy; matchFields() gives the Learner Identity Service the matching
 * fields ONLY. No age limit is applied (§10.2.3: over-age learners are never blocked).
 */
final readonly class RegistrationInput
{
    /**
     * @param  list<string>  $variations
     * @param  list<GuardianInput>  $guardians
     * @param  list<array{authority: string, number: string}>  $externalIds
     * @param  array{school_name?: string, school_code?: string, student_id?: string, class?: string, admitted_on?: string, departed_on?: string}  $previousSchool
     * @param  array<string, mixed>  $custom
     */
    public function __construct(
        public string $firstName,
        public ?string $middleName,
        public string $lastName,
        public ?string $preferredName,
        public string $dateOfBirth,
        public ?string $sex,
        public string $admittedOn,
        public array $variations = [],
        public array $guardians = [],
        public ?string $presentedLearnerId = null,
        public array $externalIds = [],
        public array $previousSchool = [],
        public array $custom = [],
        public ?string $applicantId = null,
    ) {}

    /** @param array<string, mixed> $data form data */
    public static function fromArray(array $data): self
    {
        $s = fn (string $k) => is_string($data[$k] ?? null) ? trim($data[$k]) : '';
        $n = fn (string $k) => is_string($data[$k] ?? null) && trim($data[$k]) !== '' ? trim($data[$k]) : null;
        $variations = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n|;/', $s('variations')) ?: []), fn (string $v) => $v !== ''));
        $guardians = [];
        foreach (is_array($data['guardians'] ?? null) ? $data['guardians'] : [] as $guardian) {
            if (is_array($guardian) && trim(implode('', array_map(fn ($v) => is_string($v) ? $v : '', $guardian))) !== '') {
                $guardians[] = GuardianInput::fromArray($guardian);
            }
        }
        $externals = [];
        foreach (is_array($data['external_ids'] ?? null) ? $data['external_ids'] : [] as $external) {
            if (is_array($external) && trim((string) ($external['authority'] ?? '')) !== '' && trim((string) ($external['number'] ?? '')) !== '') {
                $externals[] = ['authority' => trim((string) $external['authority']), 'number' => trim((string) $external['number'])];
            }
        }
        $previous = [];
        foreach (is_array($data['previous_school'] ?? null) ? $data['previous_school'] : [] as $key => $value) {
            if (in_array($key, ['school_name', 'school_code', 'student_id', 'class', 'admitted_on', 'departed_on'], true) && is_string($value) && trim($value) !== '') {
                $previous[$key] = trim($value);
            }
        }

        return new self($s('first_name'), $n('middle_name'), $s('last_name'), $n('preferred_name'), $s('date_of_birth'), $n('sex'),
            $s('admitted_on') === '' ? CarbonImmutable::now('UTC')->toDateString() : $s('admitted_on'), $variations, $guardians,
            $n('learner_id'), $externals, $previous, is_array($data['custom'] ?? null) ? $data['custom'] : [], $n('applicant_id'));
    }

    /** Checks the core fields; throws StudentRefused with field errors. */
    public function validated(): self
    {
        $errors = [];
        foreach (['first_name' => $this->firstName, 'last_name' => $this->lastName] as $field => $value) {
            if ($value === '' || mb_strlen($value) > 80) {
                $errors[$field] = $field === 'first_name' ? 'Enter the learner\'s first name.' : 'Enter the learner\'s family name.';
            }
        }
        foreach (['middle_name' => $this->middleName, 'preferred_name' => $this->preferredName] as $field => $value) {
            if ($value !== null && mb_strlen($value) > 80) {
                $errors[$field] = 'Keep this under 80 characters.';
            }
        }
        $dob = self::date($this->dateOfBirth);
        if ($dob === null || $dob->isFuture() || $dob->year < 1900) {
            $errors['date_of_birth'] = 'Enter the learner\'s date of birth.';
        }
        $admitted = self::date($this->admittedOn);
        if ($admitted === null || $admitted->isAfter(CarbonImmutable::now('UTC')->addYear()) || $admitted->year < 2000) {
            $errors['admitted_on'] = 'Enter the admission date at your school.';
        } elseif ($dob !== null && $admitted->isBefore($dob)) {
            $errors['admitted_on'] = 'The admission date cannot be before the date of birth.';
        }
        if ($this->sex !== null && ! in_array($this->sex, ['female', 'male'], true)) {
            $errors['sex'] = 'Choose female, male, or leave it empty.';
        }
        if ($this->presentedLearnerId !== null && LearnerIdAllocator::normalize($this->presentedLearnerId) === null) {
            $errors['learner_id'] = 'A Learner ID looks like ALT-2026-00000001. Check it, or leave it empty.';
        }
        if (count($this->variations) > 5) {
            $errors['variations'] = 'List at most five other names.';
        }
        foreach ($this->variations as $variation) {
            if (mb_strlen($variation) > 160) {
                $errors['variations'] = 'Each other name can be at most 160 characters.';
            }
        }
        if (count($this->externalIds) > 5) {
            $errors['external_ids'] = 'Record at most five external identifiers.';
        }
        foreach ($this->externalIds as $external) {
            if (mb_strlen($external['authority']) > 120 || mb_strlen($external['number']) > 64) {
                $errors['external_ids'] = 'Keep the issuing authority under 120 characters and the number under 64.';
            }
        }
        if (isset($this->previousSchool['school_code']) && preg_match('/^\d{8}$/', $this->previousSchool['school_code']) !== 1) {
            $errors['previous_school.school_code'] = 'A school code has 8 digits. Leave it empty if you do not know it.';
        }
        if ($this->previousSchool !== [] && ! isset($this->previousSchool['school_name'])) {
            $errors['previous_school.school_name'] = 'Enter the previous school\'s name.';
        }
        foreach (['school_name' => 160, 'student_id' => 24, 'class' => 60] as $key => $max) {
            if (isset($this->previousSchool[$key]) && mb_strlen($this->previousSchool[$key]) > $max) {
                $errors['previous_school.'.$key] = "Keep this under {$max} characters.";
            }
        }
        foreach (['admitted_on', 'departed_on'] as $key) {
            if (isset($this->previousSchool[$key]) && self::date($this->previousSchool[$key]) === null) {
                $errors['previous_school.'.$key] = 'Enter a date, or leave it empty.';
            }
        }
        if (count($this->guardians) > 4) {
            $errors['guardians'] = 'Add at most four guardians here; more can be linked on the learner\'s page.';
        }
        $guardians = [];
        foreach ($this->guardians as $i => $guardian) {
            try {
                $guardians[] = Guardians::validate($guardian, "guardians.{$i}.");
            } catch (StudentRefused $e) {
                $errors += $e->errors;
            }
        }
        if ($errors !== []) {
            throw StudentRefused::fields($errors);
        }

        return new self(self::clean($this->firstName), $this->middleName === null ? null : self::clean($this->middleName), self::clean($this->lastName),
            $this->preferredName === null ? null : self::clean($this->preferredName), (string) $dob?->toDateString(), $this->sex,
            (string) $admitted?->toDateString(), $this->variations, $guardians, $this->presentedLearnerId === null ? null : LearnerIdAllocator::normalize($this->presentedLearnerId),
            $this->externalIds, $this->previousSchool, $this->custom, $this->applicantId);
    }

    /** The matching fields only (§10.2.2 C). Call on a validated input. */
    public function matchFields(): MatchFields
    {
        $primary = $this->guardians[0] ?? null;
        foreach ($this->guardians as $guardian) {
            if ($guardian->primary) {
                $primary = $guardian;
            }
        }

        return new MatchFields(
            $this->firstName, $this->middleName, $this->lastName, CarbonImmutable::parse($this->dateOfBirth, 'UTC'), $this->sex, $this->variations,
            $this->previousSchool['school_code'] ?? null, $this->previousSchool['student_id'] ?? null,
            $primary === null ? null : trim($primary->firstName.' '.$primary->lastName),
            $primary === null ? null : LiberianPhone::normalize($primary->phone), $this->presentedLearnerId, $this->externalIds,
        );
    }

    public function admissionDate(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->admittedOn, 'UTC')->startOfDay();
    }

    /** A strict Y-m-d date, or null. */
    public static function date(string $value): ?CarbonImmutable
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) !== 1 || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return null;
        }

        return CarbonImmutable::create((int) $m[1], (int) $m[2], (int) $m[3], 0, 0, 0, 'UTC');
    }

    private static function clean(string $value): string
    {
        return trim((string) preg_replace('/\s+/', ' ', $value));
    }
}
