<?php

declare(strict_types=1);

namespace App\Modules\Classes\Models;

use App\Modules\AcademicCalendar\Api\AcademicCalendar;
use App\Modules\AcademicCalendar\Api\LevelRef;
use App\Support\Database\TenantModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A class (grade) level such as Grade 10 or K-II, mapped to one academic level of Prompt 15 (§10.3, §10.3.2; CLS-01).
 * is_graduating marks the graduating classes that Prompt 22 uses (§10.4.10).
 *
 * @property string $id
 * @property string $academic_level_id
 * @property string $name
 * @property int $position
 * @property bool $is_graduating
 * @property CarbonImmutable|null $retired_at
 */
final class ClassLevel extends TenantModel
{
    protected $table = 'class_levels';

    /** @var list<string> */
    protected $guarded = ['*'];

    /** The academic level of Prompt 15, read through the AcademicCalendar API (§9.11.6). */
    public function academicLevel(): ?LevelRef
    {
        return app(AcademicCalendar::class)->level($this->academic_level_id);
    }

    /** @return HasMany<ClassSection, $this> */
    public function sections(): HasMany
    {
        return $this->hasMany(ClassSection::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_graduating' => 'boolean', 'position' => 'integer', 'retired_at' => 'immutable_datetime'];
    }
}
