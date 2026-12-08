<?php

declare(strict_types=1);

namespace App\Modules\AcademicCalendar\Actions;

use App\Modules\AcademicCalendar\Api\StructureLock;
use App\Modules\AcademicCalendar\Models\AcademicLevel;
use App\Modules\AcademicCalendar\Models\AcademicStructure;
use App\Modules\AcademicCalendar\Models\AcademicYear;
use App\Modules\AcademicCalendar\Models\AcademicYearStatus;
use App\Modules\AcademicCalendar\Structure\StructureDefinition;
use App\Modules\AcademicCalendar\Structure\StructureWriter;
use App\Modules\Dashboard\Setup\SetupChecklist;
use App\Modules\Identity\Contracts\Identity;
use App\Support\Audit\AuditDomain;
use App\Support\Audit\AuditLogger;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Academic structures per year and level group (§9.11.1, §9.11.3, §9.11.7; ACS-01, ACS-03). Every edit first asks
 * StructureLock::assertEditable() (§9.11.4); a locked structure changes only through StructureCorrections. Copying a
 * structure into another year creates a new, independent structure: no row is shared between years (§9.11.3).
 */
final class AcademicStructures
{
    public function __construct(
        private readonly AcademicAuthority $authority,
        private readonly AuditLogger $audit,
        private readonly StructureLock $lock,
        private readonly StructureWriter $writer,
    ) {}

    /** @param list<string> $levelIds */
    public function create(?Identity $actor, AcademicYear $year, string $name, array $levelIds): AcademicStructure
    {
        $this->authority->require($actor, AcademicAuthority::MANAGE);
        $name = $this->name($name);
        if ($year->fresh()?->status === AcademicYearStatus::Closed) {
            throw new AcademicRefused('This academic year is closed.');
        }
        if (AcademicStructure::query()->where('academic_year_id', $year->id)->where('name', $name)->exists()) {
            throw new AcademicRefused('This year already has a structure called "'.$name.'".', ['name' => 'Choose another name.']);
        }

        return DB::connection('tenant')->transaction(function () use ($year, $name, $levelIds) {
            $structure = AcademicStructure::query()->create(['academic_year_id' => $year->id, 'name' => $name, 'version' => 1]);
            $this->linkLevels($structure, $levelIds);
            $this->audit->record('academic.structure_created', $structure, after: ['year' => $year->label, 'name' => $name, 'levels' => $this->levelNames($structure)], domain: AuditDomain::School);

            return $structure;
        });
    }

    /** @param list<string> $levelIds */
    public function setLevels(?Identity $actor, AcademicStructure $structure, array $levelIds): void
    {
        $this->authority->require($actor, AcademicAuthority::MANAGE);
        $this->lock->assertEditable($structure);
        DB::connection('tenant')->transaction(function () use ($structure, $levelIds) {
            // Re-check under the row lock: a first referencing record may have locked it meanwhile (review C15-6).
            AcademicStructure::query()->whereKey($structure->id)->lockForUpdate()->firstOrFail();
            $this->lock->assertEditable($structure);
            $this->relinkLevels($structure, $levelIds);
        });
    }

    /**
     * Saves the whole configuration of an editable structure (the builder's "Save"). With $levelIds the levels are
     * changed in the SAME transaction, so the builder's save is all-or-nothing (review C15-6).
     *
     * @param  list<string>|null  $levelIds
     */
    public function build(?Identity $actor, AcademicStructure $structure, StructureDefinition $definition, ?array $levelIds = null): void
    {
        $this->authority->require($actor, AcademicAuthority::MANAGE);
        $this->lock->assertEditable($structure);
        $definition->checkDates($structure->year()->firstOrFail());
        $before = StructureDefinition::fromStructure($structure)->toArray();

        DB::connection('tenant')->transaction(function () use ($structure, $definition, $before, $levelIds) {
            // Re-check under the row lock: a first referencing record may have locked it meanwhile.
            AcademicStructure::query()->whereKey($structure->id)->lockForUpdate()->firstOrFail();
            $this->lock->assertEditable($structure);
            if ($levelIds !== null && $levelIds !== $structure->levels()->pluck('academic_levels.id')->all()) {
                $this->relinkLevels($structure, $levelIds);
            }
            $this->writer->replace($structure, $definition);
            $this->audit->record('academic.structure_saved', $structure, before: $before, after: StructureDefinition::fromStructure($structure)->toArray(), domain: AuditDomain::School);
        });

        $this->tickChecklist($actor, $structure);
    }

    /** Copies a structure (any year) into $target as a new, independent structure without dates (§9.11.3). */
    public function copy(?Identity $actor, AcademicStructure $source, AcademicYear $target, ?string $name = null): AcademicStructure
    {
        $this->authority->require($actor, AcademicAuthority::MANAGE);
        if ($target->fresh()?->status === AcademicYearStatus::Closed) {
            throw new AcademicRefused('You cannot copy into a closed year.');
        }
        if ($source->academic_year_id === $target->id) {
            throw new AcademicRefused('Choose another year to copy into.');
        }
        $name = $this->name($name ?? $source->name);
        if (AcademicStructure::query()->where('academic_year_id', $target->id)->where('name', $name)->exists()) {
            throw new AcademicRefused('The year '.$target->label.' already has a structure called "'.$name.'".', ['name' => 'Choose another name.']);
        }
        $definition = StructureDefinition::fromStructure($source)->withoutIdsAndDates();
        $taken = DB::connection('tenant')->table('academic_structure_levels')->where('academic_year_id', $target->id)->pluck('academic_level_id')->all();
        $levels = array_values(array_diff($source->levels()->whereNull('retired_at')->pluck('academic_levels.id')->all(), $taken));

        $copy = DB::connection('tenant')->transaction(function () use ($source, $target, $name, $definition, $levels) {
            $copy = AcademicStructure::query()->create(['academic_year_id' => $target->id, 'name' => $name, 'version' => 1, 'copied_from_structure_id' => $source->id]);
            $this->linkLevels($copy, $levels);
            $this->writer->replace($copy, $definition);
            $this->audit->record('academic.structure_copied', $copy, after: ['from_year' => $source->year()->value('label'), 'from_structure' => $source->name,
                'to_year' => $target->label, 'levels' => $this->levelNames($copy), 'structure' => $definition->toArray()], domain: AuditDomain::School);

            return $copy;
        });
        $this->tickChecklist($actor, $copy);

        return $copy;
    }

    public function delete(?Identity $actor, AcademicStructure $structure): void
    {
        $this->authority->require($actor, AcademicAuthority::MANAGE);
        $this->lock->assertEditable($structure);
        DB::connection('tenant')->transaction(function () use ($structure) {
            AcademicStructure::query()->whereKey($structure->id)->lockForUpdate()->firstOrFail();
            $this->lock->assertEditable($structure);
            $before = ['name' => $structure->name, 'levels' => $this->levelNames($structure), 'structure' => StructureDefinition::fromStructure($structure)->toArray()];
            $this->purgeDraft($structure);
            $this->audit->record('academic.structure_deleted', $structure, before: $before, domain: AuditDomain::School);
        });
    }

    /** Removes an unlocked structure and its rows (used by delete() and by deleting a Draft year). */
    public function purgeDraft(AcademicStructure $structure): void
    {
        if ($structure->fresh()?->locked_at !== null) {
            throw new AcademicRefused('A locked structure is never deleted.');
        }
        $this->writer->replace($structure, StructureDefinition::empty());
        DB::connection('tenant')->table('structure_levels')->where('academic_structure_id', $structure->id)->delete();
        DB::connection('tenant')->table('academic_structure_levels')->where('academic_structure_id', $structure->id)->delete();
        AcademicStructure::query()->where('copied_from_structure_id', $structure->id)->update(['copied_from_structure_id' => null]);
        $structure->delete();
    }

    /** @param list<string> $levelIds */
    private function relinkLevels(AcademicStructure $structure, array $levelIds): void
    {
        $before = $this->levelNames($structure);
        $this->linkLevels($structure, $levelIds);
        $this->audit->record('academic.structure_levels_changed', $structure, before: ['levels' => $before], after: ['levels' => $this->levelNames($structure)], domain: AuditDomain::School);
    }

    /** @param list<string> $levelIds */
    private function linkLevels(AcademicStructure $structure, array $levelIds): void
    {
        $levelIds = array_values(array_unique(array_filter($levelIds, 'is_string')));
        $known = AcademicLevel::query()->whereIn('id', $levelIds)->whereNull('retired_at')->pluck('id')->all();
        if (count($known) !== count($levelIds)) {
            throw new AcademicRefused('Choose levels your school offers.', ['levels' => 'Choose levels your school offers.']);
        }
        $this->refuseActiveClash($structure, $known);
        $rows = array_map(fn (string $id) => ['academic_structure_id' => $structure->id, 'academic_level_id' => $id, 'academic_year_id' => $structure->academic_year_id,
            'created_at' => now('UTC'), 'updated_at' => now('UTC')], $known);
        DB::connection('tenant')->table('academic_structure_levels')->where('academic_structure_id', $structure->id)->delete();
        try {
            DB::connection('tenant')->table('academic_structure_levels')->insert($rows);
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), 'one_structure_per_level_per_year')) {
                throw new AcademicRefused('A level can use only one structure in a year. One of the levels you chose already has a structure this year.', ['levels' => 'One of these levels already has a structure this year.']);
            }
            throw $e;
        }
    }

    /**
     * D15-1: a level is in at most one Active year. Activation checks it; so must adding a level to a structure of a
     * year that is ALREADY Active (review C15-2). The year rows are locked in the same order as activation does, so
     * the two checks cannot pass at the same moment. Must run inside a transaction.
     *
     * @param  list<string>  $levelIds
     */
    private function refuseActiveClash(AcademicStructure $structure, array $levelIds): void
    {
        $years = AcademicYear::query()->orderBy('id')->lockForUpdate()->get();
        $own = $years->firstWhere('id', $structure->academic_year_id);
        if ($own === null || $own->status !== AcademicYearStatus::Active || $levelIds === []) {
            return;
        }
        $otherActive = $years->filter(fn (AcademicYear $y) => $y->status === AcademicYearStatus::Active && $y->id !== $own->id)->pluck('id')->all();
        $clash = $otherActive !== [] && DB::connection('tenant')->table('academic_structure_levels')
            ->whereIn('academic_year_id', $otherActive)->whereIn('academic_level_id', $levelIds)->exists();
        if ($clash) {
            throw new AcademicRefused('One of these levels is already in another year that is in use. A level can be in only one year in use at a time.',
                ['levels' => 'One of these levels is already in another year that is in use.']);
        }
    }

    /** @return list<string> */
    private function levelNames(AcademicStructure $structure): array
    {
        return $structure->levels()->pluck('name')->values()->all();
    }

    private function name(string $name): string
    {
        $name = trim(preg_replace('/\s+/', ' ', $name) ?? '');
        if ($name === '' || mb_strlen($name) > 80) {
            throw new AcademicRefused('Give the structure a name of 1 to 80 characters, for example "Main structure".', ['name' => 'Give the structure a name.']);
        }

        return $name;
    }

    /** Task 8: "Academic year & structure" is done once a structure with levels and parts exists. */
    private function tickChecklist(?Identity $actor, AcademicStructure $structure): void
    {
        if ($actor !== null && $structure->levels()->exists() && $structure->nodes()->exists()) {
            app(SetupChecklist::class)->complete('academic_structure', $actor);
        }
    }
}
