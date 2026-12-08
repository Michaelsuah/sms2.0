<?php

declare(strict_types=1);

namespace App\Modules\AcademicCalendar\Actions;

use App\Modules\AcademicCalendar\Models\AcademicLevel;
use App\Modules\AcademicCalendar\Models\AcademicStructure;
use App\Modules\AcademicCalendar\Models\AcademicYear;
use App\Modules\AcademicCalendar\Models\AcademicYearStatus;
use App\Modules\AcademicCalendar\Models\CurriculumSubject;
use App\Modules\AcademicCalendar\Models\CurriculumVersion;
use App\Modules\AcademicCalendar\Models\SubjectStatus;
use App\Modules\Identity\Contracts\Identity;
use App\Support\Audit\AuditDomain;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Curriculum versions per level (§10.3.2, ACS-07): name, effective academic year, subjects and their core/optional
 * status. A version applies from its effective year until a later version takes over.
 *
 * "Changing curriculum versions applies only to future academic years and never re-labels past results" (ADR 0020 §7,
 * IMPL-REC on how "future" is decided): a version can be created, changed or removed only when EVERY year it would
 * apply to is still open for that level: a year being prepared, or a year in use whose structure for the level is not
 * locked yet (no grade, attendance or examination record exists, so no result can carry the old curriculum). Closed
 * years are never open. Nothing here is a national curriculum: the school types its own subjects (no starter templates
 * exist yet, and none is ever applied automatically).
 */
final class Curricula
{
    public const MAX_SUBJECTS = 100;

    public function __construct(private readonly AcademicAuthority $authority, private readonly AuditLogger $audit) {}

    /** @param array<int, array{subject_ref?: mixed, name?: mixed, status?: mixed}> $subjects */
    public function create(?Identity $actor, AcademicLevel $level, AcademicYear $effective, string $name, ?string $notes, array $subjects): CurriculumVersion
    {
        $this->authority->require($actor, AcademicAuthority::MANAGE);
        $name = $this->name($name);
        $subjects = $this->subjects($subjects);
        if (CurriculumVersion::query()->where('academic_level_id', $level->id)->where('effective_academic_year_id', $effective->id)->exists()) {
            throw new AcademicRefused('"'.$level->name.'" already has a curriculum starting in '.$effective->label.'. Change that one instead.');
        }

        return DB::connection('tenant')->transaction(function () use ($actor, $level, $effective, $name, $notes, $subjects) {
            $this->requireOpen($level, $this->yearsAffectedByNew($level, $effective));
            $version = CurriculumVersion::query()->create(['academic_level_id' => $level->id, 'effective_academic_year_id' => $effective->id,
                'name' => $name, 'notes' => $this->notes($notes), 'created_by' => $actor->identityId()]);
            $this->writeSubjects($version, $subjects);
            $this->audit->record('academic.curriculum_created', $version, after: ['level' => $level->name, 'effective_year' => $effective->label, 'name' => $name, 'subjects' => $subjects], domain: AuditDomain::School);

            return $version;
        });
    }

    /** @param array<int, array{subject_ref?: mixed, name?: mixed, status?: mixed}> $subjects */
    public function update(?Identity $actor, CurriculumVersion $version, string $name, ?string $notes, array $subjects): void
    {
        $this->authority->require($actor, AcademicAuthority::MANAGE);
        $name = $this->name($name);
        $subjects = $this->subjects($subjects);
        $level = $version->level()->firstOrFail();

        DB::connection('tenant')->transaction(function () use ($version, $level, $name, $notes, $subjects) {
            $this->requireOpen($level, $this->yearsUsing($version));
            $before = $this->snapshot($version);
            $version->forceFill(['name' => $name, 'notes' => $this->notes($notes)])->save();
            $version->subjects()->delete();
            $this->writeSubjects($version, $subjects);
            $this->audit->record('academic.curriculum_updated', $version, before: $before, after: $this->snapshot($version), domain: AuditDomain::School);
        });
    }

    public function delete(?Identity $actor, CurriculumVersion $version): void
    {
        $this->authority->require($actor, AcademicAuthority::MANAGE);
        $level = $version->level()->firstOrFail();
        DB::connection('tenant')->transaction(function () use ($version, $level) {
            // Removing a version hands its years back to the previous version: those years change too.
            $this->requireOpen($level, $this->yearsUsing($version));
            $before = $this->snapshot($version);
            $version->subjects()->delete();
            $this->audit->record('academic.curriculum_deleted', $version, before: $before, domain: AuditDomain::School);
            $version->delete();
        });
    }

    /** The version in effect for a level in a year: the latest one whose effective year starts on or before it. */
    public function inEffect(AcademicLevel|string $level, AcademicYear $year): ?CurriculumVersion
    {
        $levelId = $level instanceof AcademicLevel ? $level->id : $level;

        return CurriculumVersion::query()->select('curriculum_versions.*')
            ->join('academic_years as y', 'y.id', '=', 'curriculum_versions.effective_academic_year_id')
            ->where('curriculum_versions.academic_level_id', $levelId)->where('y.starts_on', '<=', $year->starts_on->toDateString())
            ->orderByDesc('y.starts_on')->first();
    }

    /** May the curriculum of $level in $year still change? */
    public function isOpen(AcademicLevel $level, AcademicYear $year): bool
    {
        return match ($year->status) {
            AcademicYearStatus::Closed => false,
            AcademicYearStatus::Draft => true,
            AcademicYearStatus::Active => ! DB::connection('tenant')->table('academic_structure_levels as l')
                ->join('academic_structures as s', 's.id', '=', 'l.academic_structure_id')
                ->where('l.academic_year_id', $year->id)->where('l.academic_level_id', $level->id)->whereNotNull('s.locked_at')->exists(),
        };
    }

    /** @return Collection<int, AcademicYear> years whose curriculum a NEW version starting in $effective would set */
    private function yearsAffectedByNew(AcademicLevel $level, AcademicYear $effective): Collection
    {
        $next = $this->nextVersionStart($level, $effective);

        return AcademicYear::query()->where('starts_on', '>=', $effective->starts_on->toDateString())
            ->when($next !== null, fn ($q) => $q->where('starts_on', '<', $next))->get();
    }

    /** @return Collection<int, AcademicYear> years for which $version is the one in effect */
    private function yearsUsing(CurriculumVersion $version): Collection
    {
        $effective = $version->effectiveYear()->firstOrFail();

        return $this->yearsAffectedByNew($version->level()->firstOrFail(), $effective);
    }

    private function nextVersionStart(AcademicLevel $level, AcademicYear $effective): ?string
    {
        $value = DB::connection('tenant')->table('curriculum_versions as c')->join('academic_years as y', 'y.id', '=', 'c.effective_academic_year_id')
            ->where('c.academic_level_id', $level->id)->where('y.starts_on', '>', $effective->starts_on->toDateString())->min('y.starts_on');

        return is_string($value) ? substr($value, 0, 10) : null;
    }

    /** @param Collection<int, AcademicYear> $years */
    private function requireOpen(AcademicLevel $level, Collection $years): void
    {
        // Runs inside the write transaction. The structures of these years for this level are locked first: the first
        // referencing record locks the same row, so "no records yet" cannot change before this commits (review C15-10).
        AcademicStructure::query()->whereIn('id', DB::connection('tenant')->table('academic_structure_levels')
            ->whereIn('academic_year_id', $years->pluck('id'))->where('academic_level_id', $level->id)->select('academic_structure_id'))
            ->orderBy('id')->lockForUpdate()->get();
        $closed = $years->reject(fn (AcademicYear $y) => $this->isOpen($level, $y));
        if ($closed->isNotEmpty()) {
            throw new AcademicRefused('This would change the curriculum of '.$closed->pluck('label')->implode(', ').', which already has records or is closed. A curriculum change applies only to future years: start the new version in a year that is still being prepared.');
        }
    }

    /**
     * @param  array<int, array{subject_ref?: mixed, name?: mixed, status?: mixed}>  $subjects
     * @return list<array{subject_ref: string, name: string, status: string}>
     */
    private function subjects(array $subjects): array
    {
        // A protection limit, not a product rule (IMPL-REC, review S15-6): no curriculum version comes near it.
        if (count($subjects) > self::MAX_SUBJECTS) {
            throw new AcademicRefused('A curriculum version can list at most '.self::MAX_SUBJECTS.' subjects.');
        }
        $clean = [];
        $errors = [];
        foreach (array_values($subjects) as $i => $s) {
            $ref = strtoupper(trim((string) ($s['subject_ref'] ?? '')));
            $name = trim((string) ($s['name'] ?? ''));
            $status = SubjectStatus::tryFrom((string) ($s['status'] ?? ''));
            if ($ref === '' && $name === '') {
                continue;
            }
            if (preg_match('/^[A-Z0-9][A-Z0-9_-]{0,31}$/', $ref) !== 1) {
                $errors["subjects.{$i}.subject_ref"] = 'Use a short code of letters and digits, for example MATH.';
            } elseif (isset($clean[$ref])) {
                $errors["subjects.{$i}.subject_ref"] = 'This code is used twice.';
            }
            if ($name === '' || mb_strlen($name) > 80) {
                $errors["subjects.{$i}.name"] = 'Give the subject a name.';
            }
            if ($status === null) {
                $errors["subjects.{$i}.status"] = 'Choose core or optional.';
            }
            $clean[$ref] = ['subject_ref' => $ref, 'name' => $name, 'status' => $status->value ?? ''];
        }
        if ($errors !== []) {
            throw new AcademicRefused('Please check the subjects.', $errors);
        }

        return array_values($clean);
    }

    /** @param list<array{subject_ref: string, name: string, status: string}> $subjects */
    private function writeSubjects(CurriculumVersion $version, array $subjects): void
    {
        foreach ($subjects as $i => $s) {
            CurriculumSubject::query()->create(['curriculum_version_id' => $version->id, ...$s, 'position' => $i + 1]);
        }
    }

    /** @return array<string, mixed> */
    private function snapshot(CurriculumVersion $version): array
    {
        return ['name' => $version->name, 'notes' => $version->notes,
            'subjects' => $version->subjects()->get()->map(fn (CurriculumSubject $s) => ['subject_ref' => $s->subject_ref, 'name' => $s->name, 'status' => $s->status->value])->all()];
    }

    private function name(string $name): string
    {
        $name = trim(preg_replace('/\s+/', ' ', $name) ?? '');
        if ($name === '' || mb_strlen($name) > 80) {
            throw new AcademicRefused('Give the curriculum version a name of 1 to 80 characters.', ['name' => 'Give it a name.']);
        }

        return $name;
    }

    private function notes(?string $notes): ?string
    {
        $notes = $notes === null ? null : trim($notes);

        return $notes === '' ? null : mb_substr((string) $notes, 0, 2000);
    }
}
