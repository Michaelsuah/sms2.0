<?php

declare(strict_types=1);

namespace App\Modules\AcademicCalendar\Models;

use App\Support\Database\TenantModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One academic structure of one year for one group of levels (§9.11.1, §9.11.3). Locked by the first record that
 * references it (§9.11.4); a locked structure changes only through a correction (§9.11.5), which increments $version.
 *
 * @property string $id
 * @property string $academic_year_id
 * @property string $name
 * @property int $version
 * @property string|null $copied_from_structure_id
 * @property CarbonImmutable|null $locked_at
 * @property string|null $lock_trigger_type
 * @property string|null $lock_trigger_ref
 * @property-read AcademicYear $year
 */
final class AcademicStructure extends TenantModel
{
    protected $table = 'academic_structures';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['version' => 'integer', 'locked_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<AcademicYear, $this> */
    public function year(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class, 'academic_year_id');
    }

    /** @return BelongsToMany<AcademicLevel, $this> */
    public function levels(): BelongsToMany
    {
        return $this->belongsToMany(AcademicLevel::class, 'academic_structure_levels', 'academic_structure_id', 'academic_level_id')
            ->withPivot('academic_year_id')->withTimestamps()->orderBy('position')->orderBy('name');
    }

    /** @return HasMany<StructureLevel, $this> */
    public function depthLevels(): HasMany
    {
        return $this->hasMany(StructureLevel::class, 'academic_structure_id')->orderBy('depth');
    }

    /** @return HasMany<StructureNode, $this> */
    public function nodes(): HasMany
    {
        return $this->hasMany(StructureNode::class, 'academic_structure_id');
    }

    /** @return HasMany<FinalExamination, $this> */
    public function finalExaminations(): HasMany
    {
        return $this->hasMany(FinalExamination::class, 'academic_structure_id');
    }

    public function isLocked(): bool
    {
        return $this->locked_at !== null;
    }
}
