<?php

declare(strict_types=1);

namespace App\Modules\Students\Models;

use App\Support\Audit\AppendOnly;
use App\Support\Database\TenantModel;
use Carbon\CarbonImmutable;

/**
 * One lifecycle change (§10.2.3). Append-only in the model and by database triggers.
 *
 * @property string $id
 * @property string $student_id
 * @property StudentStatus|null $from_status
 * @property StudentStatus $to_status
 * @property CarbonImmutable $effective_on
 * @property string|null $reason
 * @property string|null $academic_year_id
 * @property string|null $recorded_by
 * @property CarbonImmutable $created_at
 */
final class StudentStatusChange extends TenantModel
{
    use AppendOnly;

    protected $table = 'student_status_history';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['from_status' => StudentStatus::class, 'to_status' => StudentStatus::class, 'effective_on' => 'immutable_date', 'created_at' => 'immutable_datetime'];
    }
}
