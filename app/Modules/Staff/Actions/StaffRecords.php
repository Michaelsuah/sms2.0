<?php

declare(strict_types=1);

namespace App\Modules\Staff\Actions;

use App\Modules\Authorization\Scope\ScopeEvaluator;
use App\Modules\Classes\Support\Reason;
use App\Modules\Classes\Support\RecordRefused;
use App\Modules\Classes\Support\SchoolRecordsAuthority as Authority;
use App\Modules\Dashboard\Setup\SetupChecklist;
use App\Modules\Identity\Contracts\Identity;
use App\Modules\Identity\Models\SchoolUser;
use App\Modules\Staff\Models\Department;
use App\Modules\Staff\Models\EmploymentType;
use App\Modules\Staff\Models\StaffMember;
use App\Modules\Staff\Models\StaffPosition;
use App\Modules\Staff\Models\StaffStatus;
use App\Modules\Students\Support\LiberianPhone;
use App\Support\Audit\AuditDomain;
use App\Support\Audit\AuditLogger;
use App\Support\Files\FileStore;
use App\Support\Files\PhotoSanitizer;
use App\Support\Files\StoredFile;
use App\Support\Files\TenantFileObject;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Base staff records (§10.10 rows 1, 2 and 4; HR-01; ADR 0022 §1). staff.manage writes, staff.view reads: HR and
 * administrators only ("staff personal data is restricted to HR and admin roles", Prompt 17 §10). Every change is in
 * the school audit log. Records are never deleted; a person who leaves gets an end date.
 *
 * Fields that belong to the rest of HR (qualifications, contracts, leave, payroll and so on) are coming in Prompt 25.
 */
final class StaffRecords
{
    public const PHOTO_TYPES = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png'];

    public const PHOTO_MAX_BYTES = 2 * 1024 * 1024;

    public const PHOTO_MAX_SIDE = 4000;

    public const PHOTO_LINK_SECONDS = 300;

    /** The editable profile fields. */
    public const FIELDS = ['first_name', 'middle_name', 'last_name', 'sex', 'date_of_birth', 'phone', 'email', 'address',
        'emergency_contact_name', 'emergency_contact_relationship', 'emergency_contact_phone', 'employment_type', 'start_date'];

    public function __construct(
        private readonly Authority $authority,
        private readonly EmployeeNumbers $numbers,
        private readonly AuditLogger $audit,
        private readonly FileStore $files,
    ) {}

    /** @param array<string, mixed> $data FIELDS plus optional position_title and department_id */
    public function create(?Identity $actor, array $data): StaffMember
    {
        $this->authority->require($actor, Authority::STAFF_MANAGE);
        $values = $this->validate($data);
        $title = trim((string) ($data['position_title'] ?? ''));
        $department = $this->department($data['department_id'] ?? null);
        if (mb_strlen($title) > 80) {
            throw RecordRefused::fields(['position_title' => 'Use at most 80 characters.']);
        }

        $this->numbers->prepare();

        return DB::connection('tenant')->transaction(function () use ($actor, $values, $title, $department) {
            $staff = new StaffMember;
            $staff->forceFill([...$values, 'employee_number' => $this->numbers->next(), 'status' => StaffStatus::Active,
                'created_by' => $actor->identityId()])->save();
            if ($title !== '') {
                $this->startPosition($actor, $staff, $title, $department, $staff->start_date);
            }
            $this->audit->record('staff.created', $staff, after: ['employee_number' => $staff->employee_number,
                'employment_type' => $staff->employment_type->value, 'start_date' => $staff->start_date->toDateString()], domain: AuditDomain::School);

            return $staff;
        });
    }

    /** @param array<string, mixed> $data FIELDS */
    public function update(?Identity $actor, StaffMember $staff, array $data): void
    {
        $this->authority->require($actor, Authority::STAFF_MANAGE);
        $this->requireActive($staff);
        $values = $this->validate($data);
        $before = array_intersect_key($staff->attributesToArray(), $values);
        $staff->forceFill($values)->save();
        $changed = array_keys(array_diff_assoc(array_map(fn ($v) => (string) ($v instanceof \BackedEnum ? $v->value : $v), $values),
            array_map(fn ($v) => (string) ($v instanceof \BackedEnum ? $v->value : $v), $before)));
        // Personal values are not copied into the audit log; the changed field names are (data minimisation).
        $this->audit->record('staff.updated', $staff, after: ['fields' => $changed], domain: AuditDomain::School);
    }

    public function changePosition(?Identity $actor, StaffMember $staff, string $title, ?string $departmentId, string $startsOn): void
    {
        $this->authority->require($actor, Authority::STAFF_MANAGE);
        $this->requireActive($staff);
        $title = trim($title);
        if ($title === '' || mb_strlen($title) > 80) {
            throw RecordRefused::fields(['position_title' => 'Enter the position, at most 80 characters.']);
        }
        $from = Reason::date($startsOn, 'position_from');
        $department = $this->department($departmentId);
        DB::connection('tenant')->transaction(function () use ($actor, $staff, $title, $department, $from) {
            $current = StaffPosition::query()->where('staff_id', $staff->id)->whereNull('ends_on')->lockForUpdate()->get();
            foreach ($current as $position) {
                if ($from->lte($position->starts_on)) {
                    throw RecordRefused::fields(['position_from' => 'The new position must start after the current one ('.$position->starts_on->toDateString().').']);
                }
                $position->forceFill(['ends_on' => $from->subDay()->toDateString()])->save();
            }
            $this->startPosition($actor, $staff, $title, $department, $from);
        });
    }

    /** Links the staff record to a sign-in account of this school (or unlinks it with null). */
    /**
     * Links the staff record to a sign-in account, or unlinks it (§10.10 "link to user account").
     *
     * The assignment scope of a teacher follows the staff record's account (ADR 0022 §4), so changing the link while
     * the record still teaches, sponsors or has lessons would move class and learner access to another person without
     * an assignment decision (security review S17-1, code review C17-1; D17-7). That is refused: the administrator
     * ends or hands over the assignments first. Linking needs an active record and an active staff account.
     */
    public function linkAccount(?Identity $actor, StaffMember $staff, ?string $userId, string $reason): void
    {
        $this->authority->require($actor, Authority::STAFF_MANAGE);
        $reason = Reason::require($reason);
        $user = null;
        if ($userId !== null && $userId !== '') {
            $this->requireActive($staff);
            $user = SchoolUser::query()->find($userId);
            if (! $user instanceof SchoolUser || $user->user_type !== 'staff' || $user->status !== 'active') {
                throw RecordRefused::fields(['user_id' => 'Choose an active staff sign-in account of your school.']);
            }
            if (StaffMember::query()->where('user_id', $user->id)->whereKeyNot($staff->id)->exists()) {
                throw RecordRefused::fields(['user_id' => 'This account already belongs to another staff record.']);
            }
        }
        if (($user?->id) === $staff->user_id) {
            return;
        }
        if ($staff->user_id !== null && $this->openTeachingCount($staff) > 0) {
            throw new RecordRefused('This person still teaches, sponsors a class or has lessons in the timetable. Ask the School Administrator to end or hand those over first, then change the sign-in account.');
        }
        $before = $staff->user_id;
        try {
            $staff->forceFill(['user_id' => $user?->id])->save();
        } catch (UniqueConstraintViolationException) {
            throw RecordRefused::fields(['user_id' => 'This account already belongs to another staff record.']);
        }
        ScopeEvaluator::forgetResolved();
        $this->audit->record($user === null ? 'staff.account_unlinked' : 'staff.account_linked', $staff,
            before: ['user' => $before], after: ['user' => $user?->id], reason: $reason, domain: AuditDomain::School);
        if ($user !== null) {
            // Setup step "User accounts" (§30.3): staff have their own sign-in.
            app(SetupChecklist::class)->complete('users', $actor);
        }
    }

    /** Open class-subject and sponsor assignments plus timetable lessons of this staff record. */
    private function openTeachingCount(StaffMember $staff): int
    {
        $db = DB::connection('tenant');

        return $db->table('class_subject_assignments')->where('staff_id', $staff->id)->whereNull('effective_to')->count()
            + $db->table('class_sponsor_assignments')->where('staff_id', $staff->id)->whereNull('effective_to')->count()
            + $db->table('timetable_entries')->where('staff_id', $staff->id)->count();
    }

    /**
     * The person leaves the school: end date and status Left; the record stays read-only (§10.10 "records retained").
     * Their class, subject and sponsor assignments and timetable lessons must be handed over first, so no class is
     * left pointing at someone who is gone without the school noticing.
     */
    public function recordLeaving(?Identity $actor, StaffMember $staff, string $endDate, string $reason): void
    {
        $this->authority->require($actor, Authority::STAFF_MANAGE);
        $this->requireActive($staff);
        $reason = Reason::require($reason);
        $end = Reason::date($endDate, 'end_date');
        if ($end->lt($staff->start_date)) {
            throw RecordRefused::fields(['end_date' => 'The last day cannot be before the start date.']);
        }
        if ($this->openTeachingCount($staff) > 0) {
            throw new RecordRefused('This person still teaches, sponsors a class or has lessons in the timetable. Hand those over first, then record the leaving.');
        }
        DB::connection('tenant')->transaction(function () use ($staff, $end, $reason) {
            StaffPosition::query()->where('staff_id', $staff->id)->whereNull('ends_on')->update(['ends_on' => $end->toDateString()]);
            $staff->forceFill(['end_date' => $end->toDateString(), 'status' => StaffStatus::Left])->save();
            $this->audit->record('staff.left', $staff, after: ['end_date' => $end->toDateString()], reason: $reason, domain: AuditDomain::School);
        });
    }

    public function setPhoto(?Identity $actor, StaffMember $staff, string $contents, string $extension): void
    {
        $this->authority->require($actor, Authority::STAFF_MANAGE);
        $this->requireActive($staff);
        $extension = strtolower($extension);
        $mime = $contents === '' ? '' : (new \finfo(FILEINFO_MIME_TYPE))->buffer($contents);
        if ($contents === '' || ! isset(self::PHOTO_TYPES[$extension]) || $mime !== self::PHOTO_TYPES[$extension] || strlen($contents) > self::PHOTO_MAX_BYTES) {
            throw RecordRefused::fields(['photo' => 'Choose a JPG or PNG photo of at most 2 MB.']);
        }
        // Dimensions are checked before the image is decoded (a small file can declare a huge image).
        $size = @getimagesizefromstring($contents);
        if ($size === false || $size[0] < 1 || $size[1] < 1 || $size[0] > self::PHOTO_MAX_SIDE || $size[1] > self::PHOTO_MAX_SIDE) {
            throw RecordRefused::fields(['photo' => 'Choose a JPG or PNG photo of at most 4,000 × 4,000 pixels.']);
        }
        try {
            // EXIF/XMP metadata (device, GPS) is removed before storage (data minimisation; P15-F9 shared sanitizer).
            $contents = app(PhotoSanitizer::class)->clean($contents, $extension);
        } catch (\Throwable) {
            throw RecordRefused::fields(['photo' => 'This photo could not be read. Choose another JPG or PNG photo.']);
        }
        $file = $this->files->put($contents, new StoredFile('staff', $extension, Authority::STAFF_VIEW, 'school', 'staff', $staff->id), by: $actor);
        $staff->forceFill(['photo_file_id' => $file->id])->save();
        $this->audit->record('staff.photo_changed', $staff, after: ['file' => $file->id], domain: AuditDomain::School);
    }

    /** A short-lived signed link for a holder of staff.view, or null when there is no photo. */
    public function photoUrl(?Identity $actor, StaffMember $staff): ?string
    {
        if (! $this->authority->allows($actor, Authority::STAFF_VIEW)) {
            throw new AuthorizationException('You are not permitted to do this.');
        }
        $file = $staff->photo_file_id === null ? null : TenantFileObject::query()->find($staff->photo_file_id);

        return $file === null ? null : $this->files->temporaryUrl($file, $actor, self::PHOTO_LINK_SECONDS);
    }

    public function addDepartment(?Identity $actor, string $code, string $name): Department
    {
        $this->authority->require($actor, Authority::STAFF_MANAGE);
        $code = strtoupper(trim($code));
        $name = trim(preg_replace('/\s+/', ' ', $name) ?? '');
        $errors = [];
        if (preg_match('/^[A-Z0-9][A-Z0-9\-]{0,15}$/', $code) !== 1) {
            $errors['department_code'] = 'Use 1 to 16 letters, digits or "-".';
        } elseif (Department::query()->where('code', $code)->exists()) {
            $errors['department_code'] = 'This code is already used. Codes are permanent.';
        }
        if ($name === '' || mb_strlen($name) > 80) {
            $errors['department_name'] = 'Enter the department name, at most 80 characters.';
        } elseif (Department::query()->where('name', $name)->exists()) {
            $errors['department_name'] = 'A department with this name exists.';
        }
        if ($errors !== []) {
            throw RecordRefused::fields($errors);
        }
        $department = new Department;
        $department->forceFill(['code' => $code, 'name' => $name])->save();
        $this->audit->record('staff.department_added', $department, after: ['code' => $code, 'name' => $name], domain: AuditDomain::School);

        return $department;
    }

    public function retireDepartment(?Identity $actor, Department $department): void
    {
        $this->authority->require($actor, Authority::STAFF_MANAGE);
        if (StaffPosition::query()->where('department_id', $department->id)->whereNull('ends_on')->exists()) {
            throw new RecordRefused('Staff currently hold positions in this department. Move them first.');
        }
        $department->forceFill(['retired_at' => CarbonImmutable::now('UTC')])->save();
        $this->audit->record('staff.department_retired', $department, domain: AuditDomain::School);
    }

    private function startPosition(Identity $actor, StaffMember $staff, string $title, ?Department $department, CarbonImmutable $from): void
    {
        $position = new StaffPosition;
        $position->forceFill(['staff_id' => $staff->id, 'title' => $title, 'department_id' => $department?->id,
            'starts_on' => $from->toDateString(), 'recorded_by' => $actor->identityId()])->save();
        $this->audit->record('staff.position_started', $staff, after: ['title' => $title, 'department' => $department?->code,
            'from' => $from->toDateString()], domain: AuditDomain::School);
    }

    private function department(mixed $id): ?Department
    {
        if ($id === null || $id === '') {
            return null;
        }
        $department = Department::query()->whereNull('retired_at')->find((string) $id);
        if ($department === null) {
            throw RecordRefused::fields(['department_id' => 'Choose a department of your school.']);
        }

        return $department;
    }

    private function requireActive(StaffMember $staff): void
    {
        if (! $staff->isActive()) {
            throw new RecordRefused('This person has left the school. The record is kept read-only.');
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function validate(array $data): array
    {
        $text = fn (string $key, int $max) => ($v = trim(preg_replace('/\s+/', ' ', (string) ($data[$key] ?? '')) ?? '')) === '' ? null : mb_substr($v, 0, $max + 1);
        $errors = [];
        $values = [
            'first_name' => $text('first_name', 80), 'middle_name' => $text('middle_name', 80), 'last_name' => $text('last_name', 80),
            'sex' => $text('sex', 8), 'address' => $text('address', 255), 'emergency_contact_name' => $text('emergency_contact_name', 120),
            'emergency_contact_relationship' => $text('emergency_contact_relationship', 40),
        ];
        foreach (['first_name' => 80, 'middle_name' => 80, 'last_name' => 80, 'address' => 255, 'emergency_contact_name' => 120, 'emergency_contact_relationship' => 40] as $field => $max) {
            if ($values[$field] !== null && mb_strlen($values[$field]) > $max) {
                $errors[$field] = "Use at most {$max} characters.";
            }
        }
        if ($values['first_name'] === null) {
            $errors['first_name'] = 'Enter the first name.';
        }
        if ($values['last_name'] === null) {
            $errors['last_name'] = 'Enter the last name.';
        }
        if ($values['sex'] !== null && ! in_array($values['sex'], ['female', 'male'], true)) {
            $errors['sex'] = 'Choose female or male, or leave it empty.';
        }
        foreach (['phone', 'emergency_contact_phone'] as $field) {
            $raw = trim((string) ($data[$field] ?? ''));
            $values[$field] = $raw === '' ? null : LiberianPhone::normalize($raw);
            if ($raw !== '' && $values[$field] === null) {
                $errors[$field] = LiberianPhone::message();
            }
        }
        $email = mb_strtolower(trim((string) ($data['email'] ?? '')));
        $values['email'] = $email === '' ? null : $email;
        if ($email !== '' && (filter_var($email, FILTER_VALIDATE_EMAIL) === false || mb_strlen($email) > 191)) {
            $errors['email'] = 'Enter a valid email address, or leave it empty.';
        }
        $type = EmploymentType::tryFrom((string) ($data['employment_type'] ?? ''));
        if ($type === null) {
            $errors['employment_type'] = 'Choose the employment type.';
        }
        $values['employment_type'] = $type;
        $values['start_date'] = null;
        try {
            $values['start_date'] = Reason::date((string) ($data['start_date'] ?? ''), 'start_date')->toDateString();
        } catch (RecordRefused) {
            $errors['start_date'] = 'Enter the date the person started at the school.';
        }
        $values['date_of_birth'] = null;
        if (trim((string) ($data['date_of_birth'] ?? '')) !== '') {
            try {
                $dob = Reason::date((string) $data['date_of_birth'], 'date_of_birth');
                if ($dob->isFuture()) {
                    throw RecordRefused::fields([]);
                }
                $values['date_of_birth'] = $dob->toDateString();
            } catch (RecordRefused) {
                $errors['date_of_birth'] = 'Enter a valid date of birth, or leave it empty.';
            }
        }
        if ($errors !== []) {
            throw RecordRefused::fields($errors);
        }

        return $values;
    }
}
