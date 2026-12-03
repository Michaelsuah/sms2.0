<?php

declare(strict_types=1);

namespace App\Modules\TenantLifecycle\Deletion;

use App\Modules\Backup\Models\ExportJob;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\TenantStatusChange;
use App\Modules\TenantLifecycle\Models\DeletionApproval;
use App\Modules\TenantLifecycle\Models\DeletionEvidencePackage;
use App\Modules\TenantLifecycle\Models\DeletionRequest;
use App\Support\Audit\AuditEvent;
use Carbon\CarbonImmutable;

/**
 * EV-01 / Q-134 (AfroLandTech, 3 December 2026): the permanent deletion evidence package.
 *
 * - precheck(): BEFORE anything is removed, every piece of evidence that must exist beforehand is checked
 *   (cancellation, requester and reason, classification snapshot, both approvals, a verified pre-deletion backup).
 *   Anything missing refuses the deletion, which then fails safely with nothing removed.
 * - record(): inside the transaction that marks the school Deleted, builds the document (cancellation history,
 *   approvals, backup reference, data classification, table-level deletion manifest, deleted and retained objects,
 *   timestamps, file and database verification, failures, final audit reference), checks it is complete, hashes its
 *   canonical JSON and stores it append-only in the central database. If it cannot be stored the transaction rolls
 *   back and the school is not marked Deleted.
 */
final class DeletionEvidence
{
    public const FORMAT_VERSION = 1;

    /** @throws EvidenceIncomplete */
    public function precheck(DeletionRequest $request, Tenant $tenant, ExportJob $backup): void
    {
        $missing = [];
        if ($tenant->cancelled_at === null || $tenant->scheduled_deletion_at === null) {
            $missing[] = 'cancellation date and scheduled deletion date';
        }
        if (! TenantStatusChange::query()->where('tenant_id', $tenant->id)->exists()) {
            $missing[] = 'lifecycle history';
        }
        if ($request->requested_by === null || trim((string) $request->request_reason) === '') {
            $missing[] = 'requester and reason';
        }
        if ($request->classification_summary === null) {
            $missing[] = 'classification snapshot';
        }
        if ($request->approvals()->where('decision', 'approved')->count() !== 2) {
            $missing[] = 'both approvals';
        }
        if ($backup->status !== 'succeeded' || $backup->checksum_sha256 === null || $backup->backup_run_id === null || $backup->storage_ref === null) {
            $missing[] = 'verified pre-deletion backup reference';
        }
        if ($missing !== []) {
            throw new EvidenceIncomplete('Deletion refused: required evidence is missing ('.implode(', ', $missing).'). Nothing was removed (EV-01).');
        }
    }

    /**
     * @param  list<array<string, mixed>>  $results  per object: object, category, academic_record, action, rows_after|files_remaining, verified
     * @param  list<array{approver_id: string, capacity: string}>  $approvals
     */
    public function record(DeletionRequest $request, Tenant $tenant, array $results, array $approvals, ExportJob $backup, AuditEvent $finalAudit, CarbonImmutable $completedAt): DeletionEvidencePackage
    {
        $inventory = (array) $request->inventory;
        $classifications = (array) config('data_classification');

        $manifest = [];
        foreach ($results as $r) {
            $object = (string) $r['object'];
            $entry = (array) ($classifications[$object] ?? []);
            $manifest[] = [
                'object' => $object,
                'category' => (int) $r['category'],
                'academic_record' => (bool) $r['academic_record'],
                'retention_verified' => (bool) ($entry['retention_verified'] ?? false),
                'action' => (string) $r['action'],
                'rows_before' => $inventory[$object]['rows'] ?? null,
                'rows_after' => $r['rows_after'] ?? null,
                'files_before' => $inventory[$object]['files'] ?? null,
                'files_after' => $r['files_remaining'] ?? null,
                'verified' => (bool) $r['verified'],
            ];
        }

        $document = [
            'format_version' => self::FORMAT_VERSION,
            'school' => ['tenant_id' => $tenant->id, 'school_code' => $tenant->school_code],
            'cancellation' => [
                'requested_at' => $tenant->cancellation_requested_at?->toIso8601String(),
                'requested_by' => $tenant->cancellation_requested_by,
                'category' => $tenant->cancellation_category,
                'reason' => $tenant->cancellation_reason,
                'cancelled_at' => $tenant->cancelled_at?->toIso8601String(),
                'grace_days' => $tenant->grace_days, 'retention_days' => $tenant->retention_days, 'final_warning_days' => $tenant->final_warning_days,
                'final_warning_sent_at' => $tenant->final_warning_sent_at?->toIso8601String(),
                'scheduled_deletion_at' => $tenant->scheduled_deletion_at?->toIso8601String(),
                'retention_agreement_id' => $tenant->retention_agreement_id,
                'history' => TenantStatusChange::query()->where('tenant_id', $tenant->id)->orderBy('changed_at')->orderBy('id')->get()
                    ->map(fn (TenantStatusChange $c) => [
                        'at' => $c->changed_at->toIso8601String(), 'from' => $c->from_status?->value, 'to' => $c->to_status->value,
                        'reason' => $c->reason, 'actor_type' => $c->actor_type, 'actor_id' => $c->actor_id,
                    ])->values()->all(),
            ],
            'request' => [
                'id' => $request->id, 'raised_at' => $request->raised_at->toIso8601String(),
                'requested_by' => $request->requested_by, 'requested_at' => $request->requested_at?->toIso8601String(), 'reason' => $request->request_reason,
            ],
            'approvals' => DeletionApproval::query()->where('deletion_request_id', $request->id)->orderBy('decided_at')->get()
                ->map(fn (DeletionApproval $a) => [
                    'approver_id' => $a->approver_id, 'capacity' => $a->capacity, 'decision' => $a->decision,
                    'reason' => $a->reason, 'decided_at' => $a->decided_at->toIso8601String(),
                ])->values()->all(),
            'backup' => [
                'export_job_id' => $backup->id, 'backup_run_id' => $backup->backup_run_id, 'storage_ref' => $backup->storage_ref,
                'checksum_sha256' => $backup->checksum_sha256, 'finished_at' => $backup->finished_at?->toIso8601String(),
                'include_files' => (bool) $backup->include_files,
            ],
            'classification' => ['snapshot_at_submission' => $request->classification_summary, 'registry_at_execution' => $classifications],
            'manifest' => $manifest,
            'deleted' => array_values(array_map(fn ($m) => $m['object'], array_filter($manifest, fn ($m) => $m['action'] === 'purged'))),
            'retained' => array_values(array_map(fn ($m) => ['object' => $m['object'], 'why' => $m['action']], array_filter($manifest, fn ($m) => $m['action'] !== 'purged'))),
            'timestamps' => [
                'started_at' => $request->started_at?->toIso8601String(),
                'purge_started_at' => $request->purge_started_at?->toIso8601String(),
                'account_locked_at' => $request->account_locked_at?->toIso8601String(),
                'completed_at' => $completedAt->toIso8601String(),
            ],
            'verification' => [
                'all_verified' => array_reduce($manifest, fn (bool $ok, array $m) => $ok && $m['verified'], true),
                'database_objects' => count(array_filter($manifest, fn ($m) => str_starts_with($m['object'], 'table:'))),
                'file_objects' => count(array_filter($manifest, fn ($m) => str_starts_with($m['object'], 'files:'))),
                'school_account_locked' => $request->account_locked_at !== null,
            ],
            'failures' => AuditEvent::query()->where('subject_id', $request->id)
                ->whereIn('action', ['tenant.deletion_interrupted', 'tenant.deletion_failed'])->orderBy('occurred_at')->get()
                ->map(fn (AuditEvent $e) => ['at' => $e->occurred_at->toIso8601String(), 'action' => $e->action, 'error' => $e->after['error'] ?? null])
                ->values()->all(),
            'final_audit_reference' => ['audit_event_id' => $finalAudit->id, 'action' => $finalAudit->action],
        ];

        $this->requireComplete($document);
        $json = (string) json_encode($document, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        $package = new DeletionEvidencePackage;
        $package->forceFill([
            'deletion_request_id' => $request->id, 'tenant_id' => $tenant->id, 'school_code' => (string) $tenant->school_code,
            'format_version' => self::FORMAT_VERSION, 'document' => $json, 'sha256' => hash('sha256', $json), 'recorded_at' => $completedAt,
        ])->save();

        return $package;
    }

    /** The hash of a stored package's document text (for later verification against the recorded sha256). */
    public static function hashOf(DeletionEvidencePackage $package): string
    {
        return hash('sha256', $package->document);
    }

    /** @param  array<string, mixed>  $document */
    private function requireComplete(array $document): void
    {
        $missing = [];
        foreach ([
            'cancellation history' => $document['cancellation']['history'] !== [],
            'cancellation date' => $document['cancellation']['cancelled_at'] !== null,
            'approvals' => count(array_filter($document['approvals'], fn ($a) => $a['decision'] === 'approved')) === 2,
            'backup reference' => $document['backup']['checksum_sha256'] !== null && $document['backup']['storage_ref'] !== null,
            'classification' => $document['classification']['snapshot_at_submission'] !== null,
            'deletion manifest' => $document['manifest'] !== [],
            'inventory before removal' => $document['timestamps']['purge_started_at'] !== null,
            'verification' => $document['verification']['all_verified'] === true,
        ] as $what => $present) {
            if (! $present) {
                $missing[] = $what;
            }
        }
        if ($missing !== []) {
            throw new EvidenceIncomplete('The deletion evidence package is incomplete ('.implode(', ', $missing).'); the school is not marked Deleted (EV-01).');
        }
    }
}
