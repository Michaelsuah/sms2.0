<?php

declare(strict_types=1);

namespace App\Modules\Classes\Actions;

use App\Modules\AcademicCalendar\Api\AcademicCalendar;
use App\Modules\Classes\Models\ClassLevel;
use App\Modules\Classes\Models\ClassSection;
use App\Modules\Classes\Support\OpenYear;
use App\Modules\Classes\Support\RecordRefused;
use App\Modules\Classes\Support\SchoolRecordsAuthority as Authority;
use App\Modules\Identity\Contracts\Identity;
use App\Support\Audit\AuditDomain;
use App\Support\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Class Management (§10.3; CLS-01): class levels mapped to academic levels (§10.3.2), with the graduating flag for
 * Prompt 22 (§10.4.10), and class sections per academic year with an optional capacity. classes.manage, audited.
 */
final class ClassRecords
{
    public function __construct(private readonly Authority $authority, private readonly AuditLogger $audit) {}

    public function addLevel(?Identity $actor, string $academicLevelId, string $name, bool $graduating): ClassLevel
    {
        $this->authority->require($actor, Authority::CLASSES);
        $name = $this->name($name, 'level_name');
        $academic = app(AcademicCalendar::class)->level($academicLevelId);
        if ($academic === null || $academic->retired) {
            throw RecordRefused::fields(['academic_level_id' => 'Choose one of the academic levels your school offers.']);
        }
        if (ClassLevel::query()->where('name', $name)->exists()) {
            throw RecordRefused::fields(['level_name' => 'A class level with this name exists.']);
        }
        $level = new ClassLevel;
        $level->forceFill(['academic_level_id' => $academic->id, 'name' => $name, 'is_graduating' => $graduating,
            'position' => (int) ClassLevel::query()->max('position') + 1])->save();
        $this->audit->record('classes.level_added', $level, after: ['name' => $name, 'academic_level' => $academic->name, 'graduating' => $graduating], domain: AuditDomain::School);

        return $level;
    }

    public function updateLevel(?Identity $actor, ClassLevel $level, string $name, bool $graduating, int $position): void
    {
        $this->authority->require($actor, Authority::CLASSES);
        $name = $this->name($name, 'level_name');
        if (ClassLevel::query()->where('name', $name)->whereKeyNot($level->id)->exists()) {
            throw RecordRefused::fields(['level_name' => 'A class level with this name exists.']);
        }
        $before = ['name' => $level->name, 'graduating' => $level->is_graduating, 'position' => $level->position];
        $level->forceFill(['name' => $name, 'is_graduating' => $graduating, 'position' => max(0, min(999, $position))])->save();
        $this->audit->record('classes.level_updated', $level, before: $before, after: ['name' => $name, 'graduating' => $graduating, 'position' => $level->position], domain: AuditDomain::School);
    }

    public function retireLevel(?Identity $actor, ClassLevel $level, bool $retired): void
    {
        $this->authority->require($actor, Authority::CLASSES);
        $level->forceFill(['retired_at' => $retired ? CarbonImmutable::now('UTC') : null])->save();
        $this->audit->record($retired ? 'classes.level_retired' : 'classes.level_restored', $level, domain: AuditDomain::School);
    }

    public function addSection(?Identity $actor, string $yearId, ClassLevel $level, string $name, ?int $capacity): ClassSection
    {
        $this->authority->require($actor, Authority::CLASSES);
        OpenYear::require($yearId);
        $name = $this->name($name, 'section_name');
        if ($level->retired_at !== null) {
            throw RecordRefused::fields(['class_level_id' => 'This class level is no longer offered.']);
        }
        $this->capacity($capacity);

        // The year row is locked through the AcademicCalendar API: a Draft year cannot be deleted under the new class
        // (AcademicYears::delete asks CalendarReferences under the same lock), and a year closed meanwhile is refused.
        return DB::connection('tenant')->transaction(function () use ($yearId, $level, $name, $capacity) {
            $year = OpenYear::lock($yearId);
            OpenYear::require($year);
            if (ClassSection::query()->where('academic_year_id', $year->id)->where('name', $name)->exists()) {
                throw RecordRefused::fields(['section_name' => "A class named {$name} exists in {$year->label}."]);
            }
            $section = new ClassSection;
            $section->forceFill(['academic_year_id' => $year->id, 'class_level_id' => $level->id, 'name' => $name, 'capacity' => $capacity])->save();
            $this->audit->record('classes.section_added', $section, after: ['year' => $year->label, 'level' => $level->name, 'name' => $name, 'capacity' => $capacity], domain: AuditDomain::School);

            return $section;
        });
    }

    public function updateSection(?Identity $actor, ClassSection $section, string $name, ?int $capacity): void
    {
        $this->authority->require($actor, Authority::CLASSES);
        OpenYear::require($section->academic_year_id);
        $name = $this->name($name, 'section_name');
        $this->capacity($capacity);
        if (ClassSection::query()->where('academic_year_id', $section->academic_year_id)->where('name', $name)->whereKeyNot($section->id)->exists()) {
            throw RecordRefused::fields(['section_name' => 'Another class of this year has this name.']);
        }
        $before = ['name' => $section->name, 'capacity' => $section->capacity];
        $section->forceFill(['name' => $name, 'capacity' => $capacity])->save();
        $this->audit->record('classes.section_updated', $section, before: $before, after: ['name' => $name, 'capacity' => $capacity], domain: AuditDomain::School);
    }

    /** A section nobody uses yet can be removed; once used it stays (history). */
    public function removeSection(?Identity $actor, ClassSection $section): void
    {
        $this->authority->require($actor, Authority::CLASSES);
        $db = DB::connection('tenant');
        $used = false;
        foreach (['enrollments', 'class_subject_assignments', 'class_sponsor_assignments', 'timetable_entries'] as $table) {
            $used = $used || $db->table($table)->where('class_section_id', $section->id)->exists();
        }
        if ($used) {
            throw new RecordRefused('This class already has students, teachers, a sponsor or lessons. It is kept for history.');
        }
        $this->audit->record('classes.section_removed', $section, before: ['name' => $section->name], domain: AuditDomain::School);
        $section->delete();
    }

    /**
     * Sections of the year that are still active with their open-enrolment counts. @return array<string, int>
     */
    public static function enrolmentCounts(string $yearId): array
    {
        return DB::connection('tenant')->table('enrollments')->where('academic_year_id', $yearId)->whereNull('effective_to')
            ->selectRaw('class_section_id, COUNT(*) AS n')->groupBy('class_section_id')->pluck('n', 'class_section_id')
            ->map(fn ($n) => (int) $n)->all();
    }

    private function name(string $name, string $field): string
    {
        $name = trim(preg_replace('/\s+/', ' ', $name) ?? '');
        if ($name === '' || mb_strlen($name) > 40) {
            throw RecordRefused::fields([$field => 'Enter a name of at most 40 characters.']);
        }

        return $name;
    }

    private function capacity(?int $capacity): void
    {
        if ($capacity !== null && ($capacity < 1 || $capacity > 999)) {
            throw RecordRefused::fields(['capacity' => 'Enter a capacity from 1 to 999, or leave it empty for no limit.']);
        }
    }
}
