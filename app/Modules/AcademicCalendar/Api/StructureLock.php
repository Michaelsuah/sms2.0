<?php

declare(strict_types=1);

namespace App\Modules\AcademicCalendar\Api;

use App\Modules\AcademicCalendar\Models\AcademicStructure;
use App\Modules\AcademicCalendar\Models\AcademicYearStatus;
use App\Modules\AcademicCalendar\Models\FinalExamination;
use App\Modules\AcademicCalendar\Models\StructureNode;
use App\Support\Audit\AuditDomain;
use App\Support\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Structure locking (§9.11.4, ACS-04). A structure locks when the FIRST record that references it is made: a grade,
 * an attendance record or an examination record (the modules of Prompts 19 and 20 call recordReference(), usually
 * through ReferencesAcademicStructure). Locking happens once, in the same transaction as that record, is audited, and
 * is never undone. A locked structure, and any structure of a Closed year, rejects every edit: assertEditable() is
 * what each edit path calls first. Changes after that go only through a correction (§9.11.5).
 */
final class StructureLock
{
    public function __construct(private readonly AuditLogger $audit, private readonly StructureReferences $references) {}

    /** @throws StructureLocked */
    public function assertEditable(AcademicStructure|string $structure): void
    {
        $structure = $structure instanceof AcademicStructure ? $structure : AcademicStructure::query()->findOrFail($structure);
        // Read the stored state, never a stale in-memory copy.
        $fresh = AcademicStructure::query()->with('year')->findOrFail($structure->id);
        if ($fresh->locked_at !== null) {
            throw StructureLocked::locked();
        }
        if ($fresh->year->status === AcademicYearStatus::Closed) {
            throw StructureLocked::closedYear();
        }
    }

    public function isLocked(string $structureId): bool
    {
        return AcademicStructure::query()->whereKey($structureId)->whereNotNull('locked_at')->exists();
    }

    /**
     * Called when a module record that references a node or examination is created. Refuses targets outside an
     * Active year. Locks the structure on the first reference. Must run inside the transaction that saves the record.
     *
     * @throws StructureNotUsable
     */
    public function recordReference(?string $nodeId, ?string $examId, string $recordType, string $recordId): void
    {
        $this->references->requireRegistered($recordType);
        $structureId = $nodeId !== null
            ? StructureNode::query()->whereKey($nodeId)->value('academic_structure_id')
            : ($examId !== null ? FinalExamination::query()->whereKey($examId)->value('academic_structure_id') : null);
        if (! is_string($structureId)) {
            throw StructureNotUsable::notFound();
        }

        DB::connection('tenant')->transaction(function () use ($structureId, $nodeId, $examId, $recordType, $recordId) {
            $structure = AcademicStructure::query()->whereKey($structureId)->lockForUpdate()->firstOrFail();
            // Re-check under the structure lock (review C15-3): the builder rewrites parts under the same lock, so a
            // part that still exists here cannot disappear before this record commits. Node and examination must both
            // belong to this structure.
            $nodeOk = $nodeId === null || StructureNode::query()->whereKey($nodeId)->where('academic_structure_id', $structure->id)->exists();
            $examOk = $examId === null || FinalExamination::query()->whereKey($examId)->where('academic_structure_id', $structure->id)->exists();
            if (! $nodeOk || ! $examOk) {
                throw StructureNotUsable::notFound();
            }
            if ($structure->year()->firstOrFail()->status !== AcademicYearStatus::Active) {
                throw StructureNotUsable::yearNotActive();
            }
            if ($structure->locked_at !== null) {
                return;
            }
            $structure->forceFill(['locked_at' => CarbonImmutable::now('UTC'), 'lock_trigger_type' => $recordType, 'lock_trigger_ref' => $recordId])->save();
            $this->audit->record('academic.structure_locked', $structure, after: ['version' => $structure->version, 'trigger' => $recordType, 'record' => $recordId],
                reason: 'First '.str_replace('_', ' ', $recordType).' recorded against this structure (§9.11.4)', domain: AuditDomain::School);
        });
    }
}
