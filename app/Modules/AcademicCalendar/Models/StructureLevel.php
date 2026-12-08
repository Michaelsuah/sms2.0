<?php

declare(strict_types=1);

namespace App\Modules\AcademicCalendar\Models;

use App\Support\Database\TenantModel;

/**
 * The school's label for one depth of a structure (§9.11.1: Semester, Period, Term, Turn, Tenue, Quarter or custom).
 *
 * @property string $id
 * @property string $academic_structure_id
 * @property int $depth
 * @property string $label
 */
final class StructureLevel extends TenantModel
{
    protected $table = 'structure_levels';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['depth' => 'integer'];
    }
}
