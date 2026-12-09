<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Models;

use App\Support\Database\TenantModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An application to the school (§10.2 Applicant & Admissions Management; STU-04). School database only; applicant
 * data is restricted to admissions.manage (§29.A.3 "Applicant data restricted"). Never deleted.
 *
 * @property string $id
 * @property string $first_name
 * @property string|null $middle_name
 * @property string $last_name
 * @property string $name_key
 * @property CarbonImmutable $date_of_birth
 * @property string|null $sex
 * @property string|null $guardian_name
 * @property string|null $guardian_phone
 * @property string|null $academic_level_id
 * @property string|null $academic_year_id
 * @property ApplicantStatus $status
 * @property string|null $offer_note
 * @property CarbonImmutable|null $decided_at
 * @property string|null $registered_student_id
 * @property CarbonImmutable $created_at
 */
final class Applicant extends TenantModel
{
    protected $table = 'applicants';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['date_of_birth' => 'immutable_date', 'status' => ApplicantStatus::class, 'decided_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }

    protected static function booted(): void
    {
        self::deleting(fn () => throw new \LogicException('Applications are never deleted; they are rejected or registered.'));
    }

    public function fullName(): string
    {
        return trim($this->first_name.' '.($this->middle_name !== null && $this->middle_name !== '' ? $this->middle_name.' ' : '').$this->last_name);
    }

    /** @return HasMany<ApplicantReview, $this> */
    public function reviews(): HasMany
    {
        return $this->hasMany(ApplicantReview::class, 'applicant_id');
    }
}
