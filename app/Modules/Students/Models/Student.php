<?php

declare(strict_types=1);

namespace App\Modules\Students\Models;

use App\Modules\Guardians\Models\Guardian;
use App\Support\Database\TenantModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * A student of this school (§10.2, STU-01). School database only. The Learner ID is a read-only reference to the
 * central registry (D-08); the Student ID is permanent and never reused (D-52). Students are never deleted.
 *
 * @property string $id
 * @property string $learner_id
 * @property string $student_id
 * @property int $admission_year
 * @property CarbonImmutable $admitted_on
 * @property string $first_name
 * @property string|null $middle_name
 * @property string $last_name
 * @property string|null $preferred_name
 * @property string $name_key
 * @property CarbonImmutable $date_of_birth
 * @property string|null $sex
 * @property string|null $photo_file_id
 * @property StudentStatus $status
 * @property CarbonImmutable $status_changed_at
 * @property string|null $applicant_id
 * @property string $registration_key
 * @property CarbonImmutable $created_at
 */
final class Student extends TenantModel
{
    protected $table = 'students';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['date_of_birth' => 'immutable_date', 'admitted_on' => 'immutable_date', 'status' => StudentStatus::class,
            'status_changed_at' => 'immutable_datetime', 'admission_year' => 'integer', 'created_at' => 'immutable_datetime'];
    }

    protected static function booted(): void
    {
        self::updating(function (self $student) {
            foreach (['student_id', 'admission_year', 'registration_key'] as $field) {
                if ($student->isDirty($field)) {
                    throw new LogicException('A Student ID is permanent (D-52).');
                }
            }
        });
        self::deleting(fn () => throw new LogicException('Student records are never deleted (§10.2.3).'));
    }

    public function fullName(): string
    {
        return trim($this->first_name.' '.($this->middle_name !== null && $this->middle_name !== '' ? $this->middle_name.' ' : '').$this->last_name);
    }

    /** Age in whole years on a date. A reporting attribute only: over-age never blocks anything (§10.2.3). */
    public function ageOn(CarbonImmutable $date): int
    {
        return (int) $this->date_of_birth->diffInYears($date);
    }

    /** @return HasMany<StudentStatusChange, $this> */
    public function statusHistory(): HasMany
    {
        return $this->hasMany(StudentStatusChange::class, 'student_id');
    }

    /** @return HasMany<StudentIdentifier, $this> */
    public function identifiers(): HasMany
    {
        return $this->hasMany(StudentIdentifier::class, 'student_id');
    }

    /** @return HasMany<PreviousSchoolReference, $this> */
    public function previousSchools(): HasMany
    {
        return $this->hasMany(PreviousSchoolReference::class, 'student_id');
    }

    /** @return BelongsToMany<Guardian, $this> */
    public function guardians(): BelongsToMany
    {
        return $this->belongsToMany(Guardian::class, 'student_guardians', 'student_id', 'guardian_id')
            ->withPivot(['id', 'relationship', 'is_primary'])->withTimestamps();
    }
}
