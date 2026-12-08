<?php

declare(strict_types=1);

namespace App\Modules\AcademicCalendar\Models;

use App\Support\Database\TenantModel;

/**
 * @property string $id
 * @property string $curriculum_version_id
 * @property string $subject_ref
 * @property string $name
 * @property SubjectStatus $status
 * @property int $position
 */
final class CurriculumSubject extends TenantModel
{
    protected $table = 'curriculum_subjects';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['status' => SubjectStatus::class, 'position' => 'integer'];
    }
}
