<?php

declare(strict_types=1);

namespace App\Modules\AcademicCalendar\Models;

use App\Support\Database\TenantModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An academic year such as 2026/2027 (§9.11.1). Each year keeps its own structures (§9.11.3).
 *
 * @property string $id
 * @property string $label
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable $ends_on
 * @property AcademicYearStatus $status
 * @property CarbonImmutable|null $activated_at
 * @property string|null $activated_by
 * @property CarbonImmutable|null $closed_at
 * @property string|null $closed_by
 */
final class AcademicYear extends TenantModel
{
    protected $table = 'academic_years';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['starts_on' => 'immutable_date', 'ends_on' => 'immutable_date', 'status' => AcademicYearStatus::class,
            'activated_at' => 'immutable_datetime', 'closed_at' => 'immutable_datetime'];
    }

    /** @return HasMany<AcademicStructure, $this> */
    public function structures(): HasMany
    {
        return $this->hasMany(AcademicStructure::class, 'academic_year_id');
    }
}
