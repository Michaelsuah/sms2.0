<?php

declare(strict_types=1);

namespace App\Modules\AcademicCalendar\Actions;

use App\Modules\AcademicCalendar\Api\CalendarReferences;
use App\Modules\AcademicCalendar\Catalog\AcademicLevelCatalog;
use App\Modules\AcademicCalendar\Models\AcademicLevel;
use App\Modules\AcademicCalendar\Models\AcademicYearStatus;
use App\Modules\AcademicCalendar\Models\GradingModel;
use App\Modules\Identity\Contracts\Identity;
use App\Support\Audit\AuditDomain;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * The academic levels a school offers (§10.3.2, §22.1; ACS-07). Chosen from the platform list, named by the school,
 * each with its grading model type (numeric or descriptive, D-38; levels of both types coexist). The grading model
 * cannot change once the level is in a structure that is locked or in a closed year: results were already made under
 * it (§10.3.2 "never re-labels past results"). A level is retired, never deleted, once any structure has used it.
 */
final class AcademicLevels
{
    public function __construct(private readonly AcademicAuthority $authority, private readonly AuditLogger $audit) {}

    public function add(?Identity $actor, string $catalogKey, string $name, string $gradingModel): AcademicLevel
    {
        $this->authority->require($actor, AcademicAuthority::MANAGE);
        if (! AcademicLevelCatalog::has($catalogKey)) {
            throw new AcademicRefused('Choose a level from the list.', ['catalog_key' => 'Choose a level from the list.']);
        }
        $name = $this->name($name, null);
        $model = GradingModel::tryFrom($gradingModel) ?? throw new AcademicRefused('Choose how this level is graded.', ['grading_model' => 'Choose numeric or descriptive.']);

        $level = AcademicLevel::query()->create(['catalog_key' => $catalogKey, 'name' => $name, 'grading_model' => $model,
            'position' => (int) AcademicLevel::query()->max('position') + 1]);
        $this->audit->record('academic.level_added', $level, after: ['catalog_key' => $catalogKey, 'name' => $name, 'grading_model' => $model->value], domain: AuditDomain::School);

        return $level;
    }

    public function update(?Identity $actor, AcademicLevel $level, string $name, string $gradingModel): void
    {
        $this->authority->require($actor, AcademicAuthority::MANAGE);
        $name = $this->name($name, $level->id);
        $model = GradingModel::tryFrom($gradingModel) ?? throw new AcademicRefused('Choose how this level is graded.', ['grading_model' => 'Choose numeric or descriptive.']);
        if ($model !== $level->grading_model && $this->hasHistory($level)) {
            throw new AcademicRefused('The grading model of "'.$level->name.'" cannot change: it is already used in a locked structure or a closed year. Add a new level for future years instead.', ['grading_model' => 'Already used; cannot change.']);
        }
        $before = ['name' => $level->name, 'grading_model' => $level->grading_model->value];
        $level->forceFill(['name' => $name, 'grading_model' => $model])->save();
        $this->audit->record('academic.level_updated', $level, before: $before, after: ['name' => $name, 'grading_model' => $model->value], domain: AuditDomain::School);
    }

    public function retire(?Identity $actor, AcademicLevel $level): void
    {
        $this->authority->require($actor, AcademicAuthority::MANAGE);
        $used = DB::connection('tenant')->table('academic_structure_levels')->where('academic_level_id', $level->id)->exists()
            || $level->curricula()->exists()
            || app(CalendarReferences::class)->levelUsedBy($level->id) !== [];
        if (! $used) {
            $this->audit->record('academic.level_removed', $level, before: ['name' => $level->name], domain: AuditDomain::School);
            $level->delete();

            return;
        }
        $level->forceFill(['retired_at' => now('UTC')])->save();
        $this->audit->record('academic.level_retired', $level, after: ['name' => $level->name], domain: AuditDomain::School);
    }

    public function restore(?Identity $actor, AcademicLevel $level): void
    {
        $this->authority->require($actor, AcademicAuthority::MANAGE);
        $level->forceFill(['retired_at' => null])->save();
        $this->audit->record('academic.level_restored', $level, after: ['name' => $level->name], domain: AuditDomain::School);
    }

    /** Used in a locked structure or in a closed year. */
    public function hasHistory(AcademicLevel $level): bool
    {
        return DB::connection('tenant')->table('academic_structure_levels as l')
            ->join('academic_structures as s', 's.id', '=', 'l.academic_structure_id')
            ->join('academic_years as y', 'y.id', '=', 'l.academic_year_id')
            ->where('l.academic_level_id', $level->id)
            ->where(fn ($q) => $q->whereNotNull('s.locked_at')->orWhere('y.status', AcademicYearStatus::Closed->value))
            ->exists();
    }

    private function name(string $name, ?string $ignoreId): string
    {
        $name = trim(preg_replace('/\s+/', ' ', $name) ?? '');
        if ($name === '' || mb_strlen($name) > 80) {
            throw new AcademicRefused('Give the level a name of 1 to 80 characters.', ['name' => 'Give the level a name.']);
        }
        if (AcademicLevel::query()->where('name', $name)->when($ignoreId !== null, fn ($q) => $q->whereKeyNot($ignoreId))->exists()) {
            throw new AcademicRefused('Your school already has a level called "'.$name.'".', ['name' => 'This name is already used.']);
        }

        return $name;
    }
}
