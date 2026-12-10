<?php

declare(strict_types=1);

namespace App\Modules\AcademicCalendar\Actions;

use App\Modules\AcademicCalendar\Api\CalendarReferences;
use App\Modules\AcademicCalendar\Models\AcademicStructure;
use App\Modules\AcademicCalendar\Models\AcademicYear;
use App\Modules\AcademicCalendar\Models\AcademicYearStatus;
use App\Modules\AcademicCalendar\Models\CurriculumVersion;
use App\Modules\AcademicCalendar\Structure\StructureDefinition;
use App\Modules\Identity\Contracts\Identity;
use App\Modules\SchoolConfig\Settings\SchoolSettings;
use App\Support\Audit\AuditDomain;
use App\Support\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;

/**
 * Academic years (§9.11.1, ACS-01; Prompt 15 task 2). Draft → Active → Closed.
 *
 * The Active-year rule (ADR 0020 §6, IMPL-REC; Prompt 15 "only one Active year per level group unless the school
 * configures otherwise"): by default one Active year in the school. A school whose levels run on different calendars
 * (for example TVET) can allow several Active years in its settings; a level is then still in at most one Active year.
 * A year becomes Active only when each of its structures has levels and parts. Closing makes the year read-only.
 */
final class AcademicYears
{
    public function __construct(
        private readonly AcademicAuthority $authority,
        private readonly AuditLogger $audit,
        private readonly SchoolSettings $settings,
    ) {}

    public function create(?Identity $actor, string $label, string $startsOn, string $endsOn): AcademicYear
    {
        $this->authority->require($actor, AcademicAuthority::MANAGE);
        [$label, $start, $end] = $this->validated($label, $startsOn, $endsOn, null);

        $year = AcademicYear::query()->create(['label' => $label, 'starts_on' => $start, 'ends_on' => $end, 'status' => AcademicYearStatus::Draft]);
        $this->audit->record('academic.year_created', $year, after: ['label' => $label, 'starts_on' => $start->toDateString(), 'ends_on' => $end->toDateString()], domain: AuditDomain::School);

        return $year;
    }

    public function update(?Identity $actor, AcademicYear $year, string $label, string $startsOn, string $endsOn): void
    {
        $this->authority->require($actor, AcademicAuthority::MANAGE);
        if ($year->status !== AcademicYearStatus::Draft) {
            throw new AcademicRefused('Only a year that is still being prepared can be renamed or have its dates changed.');
        }
        [$label, $start, $end] = $this->validated($label, $startsOn, $endsOn, $year->id);
        $before = ['label' => $year->label, 'starts_on' => $year->starts_on->toDateString(), 'ends_on' => $year->ends_on->toDateString()];

        DB::connection('tenant')->transaction(function () use ($year, $label, $start, $end, $before) {
            $year->forceFill(['label' => $label, 'starts_on' => $start, 'ends_on' => $end])->save();
            // Every structure of the year must still fit the new dates.
            foreach ($year->structures()->get() as $structure) {
                StructureDefinition::fromStructure($structure)->checkDates($year);
            }
            $this->audit->record('academic.year_updated', $year, before: $before,
                after: ['label' => $label, 'starts_on' => $start->toDateString(), 'ends_on' => $end->toDateString()], domain: AuditDomain::School);
        });
    }

    public function activate(?Identity $actor, AcademicYear $year): void
    {
        $this->authority->require($actor, AcademicAuthority::MANAGE);

        DB::connection('tenant')->transaction(function () use ($year, $actor) {
            // Serialise activations: two people starting two years at once must not both succeed. Every year row is
            // locked in primary-key order; the year being started always exists, so a second activation WAITS for the
            // first instead of both taking gap locks on "no active year" and deadlocking (review C15-4).
            $all = AcademicYear::query()->orderBy('id')->lockForUpdate()->get();
            $active = $all->filter(fn (AcademicYear $y) => $y->status === AcademicYearStatus::Active)->values();
            $locked = $all->firstWhere('id', $year->id) ?? throw (new ModelNotFoundException)->setModel(AcademicYear::class, [$year->id]);
            if ($locked->status !== AcademicYearStatus::Draft) {
                throw new AcademicRefused('Only a year that is being prepared can be started.');
            }

            $structures = $locked->structures()->with('levels')->get();
            if ($structures->isEmpty()) {
                throw new AcademicRefused('Set up at least one structure for this year before starting it.');
            }
            foreach ($structures as $s) {
                if ($s->levels->isEmpty() || ! $s->nodes()->exists()) {
                    throw new AcademicRefused('The structure "'.$s->name.'" needs its levels and its parts before the year can start.');
                }
            }

            if ($active->isNotEmpty()) {
                if (! $this->settings->allowsConcurrentActiveYears()) {
                    throw new AcademicRefused('Close '.$active->pluck('label')->implode(', ').' first. Your school uses one academic year at a time; this can be changed in Academic settings.');
                }
                $levels = $structures->flatMap(fn (AcademicStructure $s) => $s->levels->pluck('id'))->all();
                $clash = DB::connection('tenant')->table('academic_structure_levels')->whereIn('academic_year_id', $active->pluck('id'))
                    ->whereIn('academic_level_id', $levels)->exists();
                if ($clash) {
                    throw new AcademicRefused('A level of this year is already in a year that is in use. A level can be in only one year in use at a time.');
                }
            }

            $locked->forceFill(['status' => AcademicYearStatus::Active, 'activated_at' => CarbonImmutable::now('UTC'), 'activated_by' => $actor->identityId()])->save();
            $this->audit->record('academic.year_activated', $locked, before: ['status' => 'draft'], after: ['status' => 'active'], domain: AuditDomain::School);
            $year->setRawAttributes($locked->getAttributes(), true);
        });
    }

    public function close(?Identity $actor, AcademicYear $year, string $reason): void
    {
        $this->authority->require($actor, AcademicAuthority::MANAGE);
        if (mb_strlen(trim($reason)) < 5) {
            throw new AcademicRefused('Say why the year is being closed (at least 5 characters).', ['reason' => 'Give a reason.']);
        }

        DB::connection('tenant')->transaction(function () use ($year, $actor, $reason) {
            $locked = AcademicYear::query()->whereKey($year->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== AcademicYearStatus::Active) {
                throw new AcademicRefused('Only a year that is in use can be closed.');
            }
            $locked->forceFill(['status' => AcademicYearStatus::Closed, 'closed_at' => CarbonImmutable::now('UTC'), 'closed_by' => $actor->identityId()])->save();
            $this->audit->record('academic.year_closed', $locked, before: ['status' => 'active'], after: ['status' => 'closed'], reason: $reason, domain: AuditDomain::School);
            $year->setRawAttributes($locked->getAttributes(), true);
        });
    }

    /** Only a year being prepared, with no curriculum starting in it. Its structures go with it (nothing uses them). */
    public function delete(?Identity $actor, AcademicYear $year): void
    {
        $this->authority->require($actor, AcademicAuthority::MANAGE);

        DB::connection('tenant')->transaction(function () use ($year) {
            $locked = AcademicYear::query()->whereKey($year->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== AcademicYearStatus::Draft) {
                throw new AcademicRefused('Only a year that is still being prepared can be deleted. Years in use or closed are kept.');
            }
            if (CurriculumVersion::query()->where('effective_academic_year_id', $locked->id)->exists()) {
                throw new AcademicRefused('A curriculum version starts in this year. Remove it first.');
            }
            if (app(CalendarReferences::class)->yearUsedBy($locked->id) !== []) {
                throw new AcademicRefused('Classes, timetable periods or other school records already use this year, so it is kept. Set its dates or close it instead.');
            }
            foreach ($locked->structures()->get() as $structure) {
                app(AcademicStructures::class)->purgeDraft($structure);
            }
            $this->audit->record('academic.year_deleted', $locked, before: ['label' => $locked->label, 'status' => 'draft'], domain: AuditDomain::School);
            $locked->delete();
        });
    }

    public function setConcurrentActiveYears(?Identity $actor, bool $allowed): void
    {
        $this->authority->require($actor, AcademicAuthority::MANAGE);
        $before = $this->settings->allowsConcurrentActiveYears();
        if ($before === $allowed) {
            return;
        }
        $this->settings->put(SchoolSettings::ACADEMIC, [...$this->settings->get(SchoolSettings::ACADEMIC), 'concurrent_active_years' => $allowed]);
        $this->audit->record('academic.settings_changed', null, before: ['concurrent_active_years' => $before], after: ['concurrent_active_years' => $allowed], domain: AuditDomain::School);
    }

    /** @return array{0: string, 1: CarbonImmutable, 2: CarbonImmutable} */
    private function validated(string $label, string $startsOn, string $endsOn, ?string $ignoreId): array
    {
        $label = trim(preg_replace('/\s+/', ' ', $label) ?? '');
        $errors = [];
        if (preg_match('#^[0-9A-Za-z][0-9A-Za-z /\-]{2,31}$#', $label) !== 1) {
            $errors['label'] = 'Give the year a name of 3 to 32 letters, digits, spaces, "/" or "-", for example 2026/2027.';
        } elseif (AcademicYear::query()->where('label', $label)->when($ignoreId !== null, fn ($q) => $q->whereKeyNot($ignoreId))->exists()) {
            $errors['label'] = 'There is already a year called '.$label.'.';
        }
        $start = $this->date($startsOn);
        $end = $this->date($endsOn);
        if ($start === null) {
            $errors['starts_on'] = 'Enter the first day of the year.';
        }
        if ($end === null) {
            $errors['ends_on'] = 'Enter the last day of the year.';
        }
        if ($start !== null && $end !== null && ($end->lte($start) || $end->gt($start->addMonths(24)))) {
            $errors['ends_on'] = 'The last day must be after the first day, and a year lasts at most 24 months.';
        }
        if ($errors !== []) {
            throw new AcademicRefused(reset($errors), $errors);
        }

        return [$label, $start, $end];
    }

    private function date(string $value): ?CarbonImmutable
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1 || ! checkdate((int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) substr($value, 0, 4))) {
            return null;
        }

        return CarbonImmutable::parse($value, 'UTC')->startOfDay();
    }
}
