<?php

declare(strict_types=1);

namespace App\Modules\AcademicCalendar\Models;

use App\Support\Database\TenantModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A formal final examination, linked to its node (for example Semester 1). It is NOT a period and never a structure
 * node (§9.11.2, ACS-02): it has its own table, and no period list ever contains it.
 *
 * @property string $id
 * @property string $academic_structure_id
 * @property string $structure_node_id
 * @property string $label
 * @property CarbonImmutable|null $starts_on
 * @property CarbonImmutable|null $ends_on
 */
final class FinalExamination extends TenantModel
{
    protected $table = 'final_examinations';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['starts_on' => 'immutable_date', 'ends_on' => 'immutable_date'];
    }

    /** @return BelongsTo<StructureNode, $this> */
    public function node(): BelongsTo
    {
        return $this->belongsTo(StructureNode::class, 'structure_node_id');
    }

    /** @return BelongsTo<AcademicStructure, $this> */
    public function structure(): BelongsTo
    {
        return $this->belongsTo(AcademicStructure::class, 'academic_structure_id');
    }
}
