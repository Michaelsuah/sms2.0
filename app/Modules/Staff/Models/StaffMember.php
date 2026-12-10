<?php

declare(strict_types=1);

namespace App\Modules\Staff\Models;

use App\Modules\Identity\Models\SchoolUser;
use App\Support\Database\TenantModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * A base staff record (§10.10 rows 1, 2 and 4; HR-01; ADR 0022 §1). Part of the base school record set: always
 * available for an active school (D-49, §29.B), because class and subject assignments depend on it.
 *
 * Developer note: qualifications and verification, contracts and appointment letters, employment history beyond
 * positions, leave, transfers, training, performance, disciplinary records, payroll and separation clearance are
 * coming in Prompt 25 (§27 Phase 3). They are not fields of this table yet.
 *
 * The employee number is permanent. Records are never deleted: a person who leaves gets an end date and status Left.
 *
 * @property string $id
 * @property string $employee_number
 * @property string $first_name
 * @property string|null $middle_name
 * @property string $last_name
 * @property string|null $sex
 * @property CarbonImmutable|null $date_of_birth
 * @property string|null $photo_file_id
 * @property string|null $phone
 * @property string|null $email
 * @property string|null $address
 * @property string|null $emergency_contact_name
 * @property string|null $emergency_contact_relationship
 * @property string|null $emergency_contact_phone
 * @property EmploymentType $employment_type
 * @property CarbonImmutable $start_date
 * @property CarbonImmutable|null $end_date
 * @property StaffStatus $status
 * @property string|null $user_id
 * @property-read SchoolUser|null $user
 */
final class StaffMember extends TenantModel
{
    protected $table = 'staff';

    /** @var list<string> */
    protected $guarded = ['*'];

    protected static function booted(): void
    {
        self::updating(function (self $staff) {
            if ($staff->isDirty('employee_number')) {
                throw new LogicException('An employee number is permanent (§10.10).');
            }
        });
        self::deleting(fn () => throw new LogicException('Staff records are never deleted (§10.10).'));
    }

    public function fullName(): string
    {
        return trim(implode(' ', array_filter([$this->first_name, $this->middle_name, $this->last_name])));
    }

    /** Name for lists: "Last, First". */
    public function listName(): string
    {
        return $this->last_name.', '.$this->first_name;
    }

    public function isActive(): bool
    {
        return $this->status === StaffStatus::Active;
    }

    /** @return BelongsTo<SchoolUser, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(SchoolUser::class, 'user_id');
    }

    /** @return HasMany<StaffPosition, $this> */
    public function positions(): HasMany
    {
        return $this->hasMany(StaffPosition::class, 'staff_id');
    }

    public function currentPosition(): ?StaffPosition
    {
        return $this->positions()->whereNull('ends_on')->latest('starts_on')->first();
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['employment_type' => EmploymentType::class, 'status' => StaffStatus::class, 'start_date' => 'immutable_date',
            'end_date' => 'immutable_date', 'date_of_birth' => 'immutable_date'];
    }
}
