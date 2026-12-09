<?php

declare(strict_types=1);

namespace App\Modules\Students\Models;

use App\Support\Database\TenantModel;
use Carbon\CarbonImmutable;

/**
 * A previous school reference (§10.2.2 F): name and code if known, previous Student ID, previous class, dates, notes
 * and a supporting document. Transfer records and received academic records are added by Prompt 28.
 *
 * @property string $id
 * @property string $student_id
 * @property string $school_name
 * @property string|null $school_code
 * @property string|null $previous_student_id
 * @property string|null $previous_class
 * @property CarbonImmutable|null $admitted_on
 * @property CarbonImmutable|null $departed_on
 * @property string|null $notes
 * @property string|null $document_file_id
 */
final class PreviousSchoolReference extends TenantModel
{
    protected $table = 'previous_school_references';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['admitted_on' => 'immutable_date', 'departed_on' => 'immutable_date'];
    }
}
