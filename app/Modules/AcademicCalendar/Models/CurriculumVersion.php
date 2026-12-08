<?php

declare(strict_types=1);

namespace App\Modules\AcademicCalendar\Models;

use App\Support\Database\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A curriculum version of one level, effective from an academic year until a later version takes over (§10.3.2).
 *
 * @property string $id
 * @property string $academic_level_id
 * @property string $effective_academic_year_id
 * @property string $name
 * @property string|null $notes
 * @property string|null $created_by
 * @property-read AcademicYear $effectiveYear
 * @property-read AcademicLevel $level
 */
final class CurriculumVersion extends TenantModel
{
    protected $table = 'curriculum_versions';

    protected $guarded = ['id'];

    /** @return BelongsTo<AcademicYear, $this> */
    public function effectiveYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class, 'effective_academic_year_id');
    }

    /** @return BelongsTo<AcademicLevel, $this> */
    public function level(): BelongsTo
    {
        return $this->belongsTo(AcademicLevel::class, 'academic_level_id');
    }

    /** @return HasMany<CurriculumSubject, $this> */
    public function subjects(): HasMany
    {
        return $this->hasMany(CurriculumSubject::class, 'curriculum_version_id')->orderBy('position')->orderBy('name');
    }
}
