<?php

declare(strict_types=1);

namespace App\Modules\AcademicCalendar\Models;

use App\Support\Database\TenantModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * One instance of a structure (Semester 1, Period 4, Term 2). Nodes of the deepest depth are the academic periods.
 *
 * @property string $id
 * @property string $academic_structure_id
 * @property string $structure_level_id
 * @property string|null $parent_id
 * @property int $position
 * @property int $sequence
 * @property string $label
 * @property CarbonImmutable|null $starts_on
 * @property CarbonImmutable|null $ends_on
 * @property-read StructureLevel $depthLevel
 */
final class StructureNode extends TenantModel
{
    protected $table = 'structure_nodes';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['position' => 'integer', 'sequence' => 'integer', 'starts_on' => 'immutable_date', 'ends_on' => 'immutable_date'];
    }

    /** @return BelongsTo<StructureLevel, $this> */
    public function depthLevel(): BelongsTo
    {
        return $this->belongsTo(StructureLevel::class, 'structure_level_id');
    }

    /** @return BelongsTo<AcademicStructure, $this> */
    public function structure(): BelongsTo
    {
        return $this->belongsTo(AcademicStructure::class, 'academic_structure_id');
    }

    /** @return HasOne<FinalExamination, $this> */
    public function finalExamination(): HasOne
    {
        return $this->hasOne(FinalExamination::class, 'structure_node_id');
    }
}
