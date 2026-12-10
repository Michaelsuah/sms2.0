<?php

declare(strict_types=1);

namespace App\Modules\Subjects\Actions;

use App\Modules\AcademicCalendar\Api\AcademicCalendar;
use App\Modules\AcademicCalendar\Api\LevelRef;
use App\Modules\Classes\Models\ClassSection;
use App\Modules\Classes\Support\RecordRefused;
use App\Modules\Classes\Support\SchoolRecordsAuthority as Authority;
use App\Modules\Identity\Contracts\Identity;
use App\Modules\Subjects\Models\Subject;
use App\Support\Audit\AuditDomain;
use App\Support\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Subject Management (§10.3; CLS-01): the school's subject catalog with permanent codes and the academic levels each
 * subject can be taught at. Core/optional is NOT set here: it is the curriculum version's (Prompt 15) and the promotion
 * rules' (Prompt 22). No national curriculum is built in (§10.3.2): the school types its own subjects.
 *
 * Curriculum link (P15-F4, ADR 0022 §4): a curriculum subject's subject_ref is a catalog code. The subjects OFFERED in
 * a class section are the catalog subjects applicable to the section's academic level; when a curriculum version is in
 * effect for that level and year, only those of its subjects.
 */
final class Subjects
{
    public function __construct(
        private readonly Authority $authority,
        private readonly AuditLogger $audit,
        private readonly AcademicCalendar $calendar,
    ) {}

    /** @param list<string> $levelIds */
    public function add(?Identity $actor, string $code, string $name, array $levelIds): Subject
    {
        $this->authority->require($actor, Authority::SUBJECTS);
        $code = strtoupper(trim($code));
        $name = trim(preg_replace('/\s+/', ' ', $name) ?? '');
        $errors = [];
        if (preg_match('/^[A-Z0-9][A-Z0-9\-]{0,31}$/', $code) !== 1) {
            $errors['code'] = 'Use 1 to 32 letters, digits or "-", for example MATH.';
        } elseif (Subject::query()->where('code', $code)->exists()) {
            $errors['code'] = 'This code is already used. Subject codes are permanent.';
        }
        if ($name === '' || mb_strlen($name) > 80) {
            $errors['name'] = 'Enter the subject name, at most 80 characters.';
        }
        $levels = $this->levels($levelIds, $errors);
        if ($errors !== []) {
            throw RecordRefused::fields($errors);
        }

        return DB::connection('tenant')->transaction(function () use ($code, $name, $levels) {
            $subject = new Subject;
            $subject->forceFill(['code' => $code, 'name' => $name])->save();
            $subject->syncLevels(array_keys($levels));
            $this->audit->record('subjects.added', $subject, after: ['code' => $code, 'name' => $name, 'levels' => array_values($levels)], domain: AuditDomain::School);

            return $subject;
        });
    }

    /** @param list<string> $levelIds */
    public function update(?Identity $actor, Subject $subject, string $name, array $levelIds): void
    {
        $this->authority->require($actor, Authority::SUBJECTS);
        $name = trim(preg_replace('/\s+/', ' ', $name) ?? '');
        $errors = [];
        if ($name === '' || mb_strlen($name) > 80) {
            $errors['name'] = 'Enter the subject name, at most 80 characters.';
        }
        $levels = $this->levels($levelIds, $errors);
        if ($errors !== []) {
            throw RecordRefused::fields($errors);
        }
        DB::connection('tenant')->transaction(function () use ($subject, $name, $levels) {
            $before = ['name' => $subject->name, 'levels' => $subject->levelNames()];
            $subject->forceFill(['name' => $name])->save();
            $subject->syncLevels(array_keys($levels));
            $this->audit->record('subjects.updated', $subject, before: $before, after: ['name' => $name, 'levels' => array_values($levels)], domain: AuditDomain::School);
        });
    }

    public function retire(?Identity $actor, Subject $subject, bool $retired): void
    {
        $this->authority->require($actor, Authority::SUBJECTS);
        if ($retired && DB::connection('tenant')->table('class_subject_assignments')->where('subject_id', $subject->id)->whereNull('effective_to')->exists()) {
            throw new RecordRefused('Teachers are still assigned to this subject. End those assignments first.');
        }
        $subject->forceFill(['retired_at' => $retired ? CarbonImmutable::now('UTC') : null])->save();
        $this->audit->record($retired ? 'subjects.retired' : 'subjects.restored', $subject, domain: AuditDomain::School);
    }

    /** @return Collection<int, Subject> the subjects that can be assigned in this section (curriculum link, P15-F4) */
    public function offeredIn(ClassSection $section): Collection
    {
        $levelId = $section->level->academic_level_id;
        $subjects = Subject::query()->whereNull('retired_at')
            ->whereIn('id', DB::connection('tenant')->table('subject_academic_levels')->where('academic_level_id', $levelId)->select('subject_id'))
            ->orderBy('name')->get();
        $curriculum = $this->calendar->curriculumSubjects($section->academic_year_id, $levelId);
        if ($curriculum === []) {
            return $subjects;
        }
        $codes = array_column($curriculum, 'subject_ref');

        return $subjects->filter(fn (Subject $s) => in_array($s->code, $codes, true))->values();
    }

    /**
     * Curriculum subjects whose code is not in the catalog yet (the curriculum was typed before the catalog existed).
     *
     * @return list<array{level: string, code: string, name: string}>
     */
    public function curriculumGaps(string $yearId): array
    {
        $known = Subject::query()->pluck('code')->all();
        $gaps = [];
        foreach ($this->calendar->levels() as $level) {
            foreach ($this->calendar->curriculumSubjects($yearId, $level->id) as $s) {
                if (! in_array($s['subject_ref'], $known, true)) {
                    $gaps[] = ['level' => $level->name, 'code' => $s['subject_ref'], 'name' => $s['name']];
                }
            }
        }

        return $gaps;
    }

    /**
     * The chosen academic levels, read through the AcademicCalendar API (§9.11.6).
     *
     * @param  list<string>  $levelIds
     * @param  array<string, string>  $errors
     * @return array<string, string> level id => name
     */
    private function levels(array $levelIds, array &$errors): array
    {
        $levelIds = array_values(array_unique(array_filter($levelIds, 'is_string')));
        $levels = [];
        foreach ($levelIds as $id) {
            $level = $this->calendar->level($id);
            if ($level instanceof LevelRef) {
                $levels[$level->id] = $level->name;
            }
        }
        if ($levelIds === [] || count($levels) !== count($levelIds)) {
            $errors['levels'] = 'Choose at least one level where this subject is taught.';
        }

        return $levels;
    }
}
