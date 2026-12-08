<?php

declare(strict_types=1);

namespace App\Modules\AcademicCalendar\Models;

use App\Modules\AcademicCalendar\Catalog\AcademicLevelCatalog;
use App\Support\Database\TenantModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An academic level the school offers (§10.3.2): chosen from the platform list, named by the school, with its grading
 * model type (D-38). Structures are linked per year (academic_structure_levels); subjects come in Prompt 17; promotion
 * rules and graduation requirements in Prompt 22 (the *_ref columns stay null until then).
 *
 * @property string $id
 * @property string $catalog_key
 * @property string $name
 * @property GradingModel $grading_model
 * @property int $position
 * @property string|null $promotion_rule_set_ref
 * @property string|null $graduation_requirement_set_ref
 * @property CarbonImmutable|null $retired_at
 */
final class AcademicLevel extends TenantModel
{
    protected $table = 'academic_levels';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['grading_model' => GradingModel::class, 'position' => 'integer', 'retired_at' => 'immutable_datetime'];
    }

    public function catalogName(): string
    {
        return AcademicLevelCatalog::name($this->catalog_key);
    }

    /** @return HasMany<CurriculumVersion, $this> */
    public function curricula(): HasMany
    {
        return $this->hasMany(CurriculumVersion::class, 'academic_level_id');
    }
}
