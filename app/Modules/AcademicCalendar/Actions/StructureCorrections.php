<?php

declare(strict_types=1);

namespace App\Modules\AcademicCalendar\Actions;

use App\Modules\AcademicCalendar\Models\AcademicStructure;
use App\Modules\AcademicCalendar\Models\AcademicYearStatus;
use App\Modules\AcademicCalendar\Models\CorrectionStatus;
use App\Modules\AcademicCalendar\Models\StructureCorrectionRequest;
use App\Modules\AcademicCalendar\Structure\StructureDefinition;
use App\Modules\AcademicCalendar\Structure\StructureWriter;
use App\Modules\Authorization\Approvals\ApprovalOperation;
use App\Modules\Authorization\Approvals\ApprovalService;
use App\Modules\Authorization\Approvals\ApprovalStatus;
use App\Modules\Authorization\Models\ApprovalRequest;
use App\Modules\Identity\Contracts\Identity;
use App\Support\Audit\AuditDomain;
use App\Support\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Controlled correction of a locked structure (§9.11.5, §18.5, ACS-05; D-60 row 10 "changes to locked academic
 * structures"): Correction Request → Authorization → Controlled Change → Audit Log.
 *
 *  - request(): a holder of academic.structure_manage proposes the full new configuration with a reason. The request
 *    is checked at once (StructureWriter::plan) and opened in the maker-checker framework, bound to the exact
 *    configuration and the structure version it was prepared against.
 *  - approve(): a DIFFERENT person holding academic.structure_correction_approve approves (the framework refuses the
 *    requester, audits the attempt and raises a security alert). The change is then applied in one transaction: the
 *    structure keeps its node ids, its version goes up by one, the approval is consumed once.
 *  - Preserved: previous configuration, new configuration, requester, approver, times, reasons (§9.11.5), in the
 *    correction row and in the school audit log. Nothing is ever silently rewritten.
 */
final class StructureCorrections
{
    public const SUBJECT = 'academic_structure';

    public function __construct(
        private readonly AcademicAuthority $authority,
        private readonly ApprovalService $approvals,
        private readonly StructureWriter $writer,
        private readonly AuditLogger $audit,
    ) {}

    /** Corrections are for locked structures and closed years; anything else is simply edited. */
    public function needsCorrection(AcademicStructure $structure): bool
    {
        $fresh = AcademicStructure::query()->with('year')->findOrFail($structure->id);

        return $fresh->locked_at !== null || $fresh->year->status === AcademicYearStatus::Closed;
    }

    public function request(?Identity $actor, AcademicStructure $structure, StructureDefinition $after, string $reason): StructureCorrectionRequest
    {
        $this->authority->require($actor, AcademicAuthority::MANAGE);
        $reason = trim($reason);
        if (mb_strlen($reason) < 10) {
            throw new AcademicRefused('Explain the mistake being corrected (at least 10 characters).', ['reason' => 'Explain the mistake (at least 10 characters).']);
        }
        if (! $this->needsCorrection($structure)) {
            throw new AcademicRefused('This structure is not locked: change it directly in the builder.');
        }
        $this->syncAll($structure);
        if (StructureCorrectionRequest::query()->where('academic_structure_id', $structure->id)->where('status', CorrectionStatus::Pending)->exists()) {
            throw new AcademicRefused('A correction of this structure is already waiting for approval. Wait for the decision or withdraw it first.');
        }
        $structure->refresh();
        $after->checkDates($structure->year()->firstOrFail());
        $before = StructureDefinition::fromStructure($structure);
        if ($before->toArray() === $after->toArray()) {
            throw new AcademicRefused('The correction changes nothing.');
        }
        $this->writer->plan($structure, $after);

        $payload = $this->payload($structure->version, $after);
        $approval = $this->approvals->open($actor, ApprovalOperation::LockedStructureChange, self::SUBJECT, $structure->id, $payload, $reason);

        return DB::connection('tenant')->transaction(function () use ($actor, $structure, $before, $after, $reason, $approval) {
            $correction = StructureCorrectionRequest::query()->create([
                'reference' => $this->nextReference(), 'academic_structure_id' => $structure->id, 'approval_request_id' => $approval->id,
                'base_version' => $structure->version, 'before_config' => $before->toArray(), 'after_config' => $after->toArray(), 'reason' => $reason,
                'requested_by' => $actor->identityId(), 'requested_by_name' => $actor->displayName(), 'requested_at' => CarbonImmutable::now('UTC'),
                'status' => CorrectionStatus::Pending,
            ]);
            $this->audit->record('academic.structure_correction_requested', $structure, before: $before->toArray(), after: $after->toArray(), reason: $reason, domain: AuditDomain::School);

            return $correction;
        });
    }

    /** Approves and applies. A refusal of the requester is audited by the framework, outside any transaction here. */
    public function approve(?Identity $approver, StructureCorrectionRequest $correction, string $reason): void
    {
        $this->authority->require($approver, AcademicAuthority::APPROVE);
        $this->requireDecisionReason($reason);
        $this->sync($correction);
        if ($correction->status !== CorrectionStatus::Pending) {
            throw new AcademicRefused('This correction is no longer waiting for approval ('.$correction->status->label().').');
        }
        $structure = $correction->structure()->firstOrFail();
        $after = StructureDefinition::fromArray($correction->after_config);
        // Refuse before approving when the structure changed after the request (stale before/after).
        if ($structure->version !== $correction->base_version) {
            throw new AcademicRefused('The structure changed after this correction was requested. Reject it and request it again.');
        }
        $this->writer->plan($structure, $after);

        $approval = $correction->approval()->firstOrFail();
        $this->approvals->approve($approver, $approval, $this->payload($correction->base_version, $after), $reason);
        $approval->refresh();
        if ($approval->status !== ApprovalStatus::Approved) {
            return;
        }

        DB::connection('tenant')->transaction(function () use ($approver, $correction, $approval, $after, $reason) {
            $structure = AcademicStructure::query()->whereKey($correction->academic_structure_id)->lockForUpdate()->firstOrFail();
            if ($structure->version !== $correction->base_version) {
                throw new AcademicRefused('The structure changed after this correction was requested. Request it again.');
            }
            $this->approvals->consume($approver, $approval, ApprovalOperation::LockedStructureChange, self::SUBJECT, $structure->id, $this->payload($correction->base_version, $after));
            $this->writer->correct($structure, $after);
            $structure->forceFill(['version' => $structure->version + 1])->save();
            $now = CarbonImmutable::now('UTC');
            $correction->forceFill(['status' => CorrectionStatus::Applied, 'decided_by' => $approver->identityId(), 'decided_by_name' => $approver->displayName(),
                'decided_at' => $now, 'decision_reason' => $reason, 'applied_at' => $now, 'applied_version' => $structure->version])->save();
            $this->audit->record('academic.structure_corrected', $structure, before: $correction->before_config, after: StructureDefinition::fromStructure($structure)->toArray(),
                reason: $correction->reason, domain: AuditDomain::School);
            $this->audit->record('academic.structure_correction_applied', $correction, after: [
                'reference' => $correction->reference, 'requested_by' => $correction->requested_by_name, 'approved_by' => $approver->displayName(),
                'version' => $structure->version, 'approval_reason' => $reason], reason: $correction->reason, domain: AuditDomain::School);
        });
    }

    public function reject(?Identity $approver, StructureCorrectionRequest $correction, string $reason): void
    {
        $this->authority->require($approver, AcademicAuthority::APPROVE);
        $this->requireDecisionReason($reason);
        $this->sync($correction);
        if ($correction->status !== CorrectionStatus::Pending) {
            throw new AcademicRefused('This correction is no longer waiting for approval.');
        }
        $this->approvals->reject($approver, $correction->approval()->firstOrFail(), $reason);
        $correction->forceFill(['status' => CorrectionStatus::Rejected, 'decided_by' => $approver->identityId(), 'decided_by_name' => $approver->displayName(),
            'decided_at' => CarbonImmutable::now('UTC'), 'decision_reason' => $reason])->save();
        $this->audit->record('academic.structure_correction_rejected', $correction, after: ['reference' => $correction->reference], reason: $reason, domain: AuditDomain::School);
    }

    public function cancel(?Identity $requester, StructureCorrectionRequest $correction, string $reason): void
    {
        $this->authority->require($requester, AcademicAuthority::MANAGE);
        $this->sync($correction);
        if ($correction->status !== CorrectionStatus::Pending) {
            throw new AcademicRefused('This correction is no longer waiting for approval.');
        }
        $this->approvals->cancel($requester, $correction->approval()->firstOrFail(), $reason);
        $correction->forceFill(['status' => CorrectionStatus::Cancelled, 'decided_at' => CarbonImmutable::now('UTC'), 'decision_reason' => $reason])->save();
        $this->audit->record('academic.structure_correction_cancelled', $correction, after: ['reference' => $correction->reference], reason: $reason, domain: AuditDomain::School);
    }

    /** Marks a pending correction expired when its approval request has expired (the framework's TTL). */
    public function sync(StructureCorrectionRequest $correction): void
    {
        $correction->refresh();
        if ($correction->status !== CorrectionStatus::Pending) {
            return;
        }
        $approval = $correction->approval()->first();
        $expired = $approval instanceof ApprovalRequest && ($approval->status === ApprovalStatus::Expired
            || ($approval->status === ApprovalStatus::Pending && $approval->expires_at->isPast()));
        if ($expired) {
            $correction->forceFill(['status' => CorrectionStatus::Expired])->save();
        }
    }

    private function requireDecisionReason(string $reason): void
    {
        if (mb_strlen(trim($reason)) < 5) {
            throw new AcademicRefused('Give a reason for your decision (at least 5 characters).', ['decision_reason' => 'Give a reason (at least 5 characters).']);
        }
    }

    private function syncAll(AcademicStructure $structure): void
    {
        foreach (StructureCorrectionRequest::query()->where('academic_structure_id', $structure->id)->where('status', CorrectionStatus::Pending)->get() as $c) {
            $this->sync($c);
        }
    }

    /** @return array<string, mixed> what the approval is bound to */
    private function payload(int $baseVersion, StructureDefinition $after): array
    {
        return ['base_version' => $baseVersion, 'after' => $after->toArray()];
    }

    private function nextReference(): string
    {
        $prefix = 'SC-'.CarbonImmutable::now('UTC')->format('Y').'-';
        $last = StructureCorrectionRequest::query()->where('reference', 'like', $prefix.'%')->lockForUpdate()->orderByDesc('reference')->value('reference');
        $n = is_string($last) ? (int) substr($last, strlen($prefix)) + 1 : 1;

        return $prefix.str_pad((string) $n, 4, '0', STR_PAD_LEFT);
    }
}
