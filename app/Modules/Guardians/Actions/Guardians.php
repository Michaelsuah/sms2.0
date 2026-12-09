<?php

declare(strict_types=1);

namespace App\Modules\Guardians\Actions;

use App\Modules\Guardians\Models\Guardian;
use App\Modules\Guardians\Models\StudentGuardian;
use App\Modules\Identity\Contracts\Identity;
use App\Modules\Students\Actions\StudentAuthority;
use App\Modules\Students\Actions\StudentRefused;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Support\LiberianPhone;
use App\Support\Audit\AuditDomain;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Guardian records and their links to students (§10.2; STU-01). A guardian with the same phone and family name is
 * reused rather than duplicated. Exactly one primary contact per student when any guardian is linked. A student who
 * has left (Withdrawn, Transferred Out …) is read-only (§10.2.3).
 */
final class Guardians
{
    public function __construct(
        private readonly StudentAuthority $authority,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Validates and normalizes. Throws StudentRefused with field errors (keys prefixed with $prefix).
     */
    public static function validate(GuardianInput $input, string $prefix = ''): GuardianInput
    {
        $errors = [];
        if ($input->firstName === '' || mb_strlen($input->firstName) > 80) {
            $errors[$prefix.'first_name'] = 'Enter the guardian\'s first name.';
        }
        if ($input->lastName === '' || mb_strlen($input->lastName) > 80) {
            $errors[$prefix.'last_name'] = 'Enter the guardian\'s family name.';
        }
        $phone = LiberianPhone::normalize($input->phone);
        if ($phone === null) {
            $errors[$prefix.'phone'] = LiberianPhone::message();
        }
        $alt = $input->altPhone === null ? null : LiberianPhone::normalize($input->altPhone);
        if ($input->altPhone !== null && $alt === null) {
            $errors[$prefix.'alt_phone'] = LiberianPhone::message();
        }
        if ($input->email !== null && (filter_var($input->email, FILTER_VALIDATE_EMAIL) === false || mb_strlen($input->email) > 191)) {
            $errors[$prefix.'email'] = 'Enter a valid email address, or leave it empty.';
        }
        if (! array_key_exists($input->relationship, StudentGuardian::RELATIONSHIPS)) {
            $errors[$prefix.'relationship'] = 'Choose how this person is related to the learner.';
        }
        if ($input->address !== null && mb_strlen($input->address) > 191) {
            $errors[$prefix.'address'] = 'Keep the address under 191 characters.';
        }
        if ($errors !== []) {
            throw StudentRefused::fields($errors);
        }

        return new GuardianInput($input->firstName, $input->lastName, (string) $phone, $input->relationship, $input->primary, $alt,
            $input->email === null ? null : mb_strtolower($input->email), $input->address);
    }

    /** Links a guardian to a student inside the caller's transaction (used by registration and by add()). */
    public function attach(Student $student, GuardianInput $input): Guardian
    {
        $input = self::validate($input);
        $guardian = Guardian::query()->where('phone', $input->phone)->where('last_name', $input->lastName)->where('first_name', $input->firstName)->first()
            ?? Guardian::query()->create(['first_name' => $input->firstName, 'last_name' => $input->lastName, 'phone' => $input->phone,
                'alt_phone' => $input->altPhone, 'email' => $input->email, 'address' => $input->address]);

        $hasPrimary = StudentGuardian::query()->where('student_id', $student->id)->where('is_primary', true)->exists();
        $primary = $input->primary || ! $hasPrimary;
        if ($primary && $hasPrimary) {
            StudentGuardian::query()->where('student_id', $student->id)->update(['is_primary' => false]);
        }
        $link = StudentGuardian::query()->firstOrNew(['student_id' => $student->id, 'guardian_id' => $guardian->id]);
        $link->forceFill(['relationship' => $input->relationship, 'is_primary' => $primary])->save();

        return $guardian;
    }

    public function add(?Identity $actor, Student $student, GuardianInput $input): Guardian
    {
        $this->authority->requireGuardians($actor);
        self::writable($student);

        return DB::connection('tenant')->transaction(function () use ($student, $input) {
            $guardian = $this->attach($student, $input);
            $this->audit->record('guardians.linked', $student, after: ['guardian' => $guardian->id, 'relationship' => $input->relationship], domain: AuditDomain::School);

            return $guardian;
        });
    }

    public function update(?Identity $actor, Guardian $guardian, GuardianInput $input): void
    {
        $this->authority->requireGuardians($actor);
        $input = self::validate($input);
        $before = $guardian->only(['first_name', 'last_name', 'phone', 'alt_phone', 'email', 'address']);
        $guardian->forceFill(['first_name' => $input->firstName, 'last_name' => $input->lastName, 'phone' => $input->phone,
            'alt_phone' => $input->altPhone, 'email' => $input->email, 'address' => $input->address])->save();
        // Field names only: the values are personal data and stay out of the audit log (§18.2 minimisation).
        $changed = array_keys(array_diff_assoc(array_map('strval', $before), array_map('strval', $guardian->only(array_keys($before)))));
        $this->audit->record('guardians.updated', $guardian, after: ['fields' => $changed], domain: AuditDomain::School);
    }

    public function makePrimary(?Identity $actor, Student $student, Guardian $guardian): void
    {
        $this->authority->requireGuardians($actor);
        self::writable($student);
        DB::connection('tenant')->transaction(function () use ($student, $guardian) {
            $link = StudentGuardian::query()->where('student_id', $student->id)->where('guardian_id', $guardian->id)->lockForUpdate()->first()
                ?? throw new StudentRefused('This person is not linked to the learner.');
            StudentGuardian::query()->where('student_id', $student->id)->update(['is_primary' => false]);
            $link->forceFill(['is_primary' => true])->save();
            $this->audit->record('guardians.primary_changed', $student, after: ['guardian' => $guardian->id], domain: AuditDomain::School);
        });
    }

    public function unlink(?Identity $actor, Student $student, Guardian $guardian, string $reason): void
    {
        $this->authority->requireGuardians($actor);
        self::writable($student);
        if (mb_strlen(trim($reason)) < 5) {
            throw StudentRefused::fields(['unlink_reason' => 'Say why this person is no longer linked (at least 5 characters).']);
        }
        DB::connection('tenant')->transaction(function () use ($student, $guardian, $reason) {
            $link = StudentGuardian::query()->where('student_id', $student->id)->where('guardian_id', $guardian->id)->lockForUpdate()->first()
                ?? throw new StudentRefused('This person is not linked to the learner.');
            $wasPrimary = $link->is_primary;
            StudentGuardian::query()->whereKey($link->id)->delete();
            if ($wasPrimary) {
                $next = StudentGuardian::query()->where('student_id', $student->id)->orderBy('created_at')->first();
                $next?->forceFill(['is_primary' => true])->save();
            }
            $this->audit->record('guardians.unlinked', $student, after: ['guardian' => $guardian->id], reason: trim($reason), domain: AuditDomain::School);
        });
    }

    private static function writable(Student $student): void
    {
        if ($student->status->hasLeft()) {
            throw new StudentRefused('This learner has left the school. The record is read-only until the learner is re-enrolled.');
        }
    }
}
