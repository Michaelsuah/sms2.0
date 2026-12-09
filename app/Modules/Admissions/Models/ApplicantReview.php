<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Models;

use App\Support\Audit\AppendOnly;
use App\Support\Database\TenantModel;
use Carbon\CarbonImmutable;

/**
 * One step of an application's review (append-only, also by database triggers).
 *
 * @property string $id
 * @property string $applicant_id
 * @property ApplicantStatus|null $from_status
 * @property ApplicantStatus $to_status
 * @property string|null $note
 * @property string|null $recorded_by
 * @property CarbonImmutable $created_at
 */
final class ApplicantReview extends TenantModel
{
    use AppendOnly;

    protected $table = 'applicant_reviews';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['from_status' => ApplicantStatus::class, 'to_status' => ApplicantStatus::class, 'created_at' => 'immutable_datetime'];
    }
}
