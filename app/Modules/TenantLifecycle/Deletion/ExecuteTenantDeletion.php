<?php

declare(strict_types=1);

namespace App\Modules\TenantLifecycle\Deletion;

use App\Modules\Backup\Models\ExportJob;
use App\Modules\Tenancy\Actions\ChangeTenantStatus;
use App\Modules\Tenancy\Actions\TenantProvisioner;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\TenantDatabase;
use App\Modules\Tenancy\Models\TenantDatabaseStatus;
use App\Modules\Tenancy\Models\TenantStatus;
use App\Modules\Tenancy\Support\ResolutionPurpose;
use App\Modules\Tenancy\Support\TenantDatabaseResolver;
use App\Modules\TenantLifecycle\Classification\DataClassifications;
use App\Modules\TenantLifecycle\Models\DeletionApproval;
use App\Modules\TenantLifecycle\Models\DeletionAuditEntry;
use App\Modules\TenantLifecycle\Models\DeletionRequest;
use App\Modules\TenantLifecycle\Notifications\LifecycleNotices;
use App\Support\Audit\AuditActor;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use LogicException;
use Throwable;

/**
 * Executes an APPROVED permanent deletion of exactly one school (§9.10.8, §9.10.9, OFF-04, OFF-06; D13-4):
 *
 * 1. checks again: Pending Deletion, both D-21 approvals by two people who are not the requester, and a SUCCESSFUL
 *    pre-deletion backup with a checksum taken shortly before (§9.10.5 "immediately before": older than
 *    alt.lifecycle.pre_deletion_backup_max_age_hours → a new one is taken and the deletion waits). Queued or running
 *    → wait; failed → stop.
 * 2. opens ONLY this school's database through the resolver (purpose Deletion) and refuses to run when the database
 *    holds a table the classification registry does not know (OFF-04 "deletion job refuses unclassified data").
 * 3. BEFORE anything is removed, stores the inventory (rows and files per object) on the request and in the audit
 *    log, and sets purge_started_at (architecture review A-1, code review C13-1).
 * 4. purges every Category 1 table (rows deleted, schema kept) and the school's Category 1 file storage; keeps
 *    Category 2 (the restricted archive) and, while EV-01 is open, academic records.
 * 5. verifies that every purged table is empty and the purged files are gone, stores that verification, locks the
 *    school's MySQL account (recorded as account_locked_at; a run resumed after it only completes the record), then
 *    in one central transaction writes the immutable deletion audit (counts from the inventory), marks the database
 *    Archived (restricted archive) and the school Deleted.
 *
 * Failure handling: a refusal BEFORE the purge starts marks the request failed (nothing was removed). Once the purge
 * has started the request is never failed: it stays executing with the error, is reported as critical, and the
 * lifecycle scheduler runs it again; every step is idempotent and the inventory and backup reference never change.
 * One execution per request at a time (cache lock, code review C13-2).
 *
 * Runs only on the queue worker or the CLI (D5-2): it uses the provisioning account to lock the school account.
 */
final class ExecuteTenantDeletion
{
    public const WAITING = 'waiting_for_backup';

    public const INTERRUPTED = 'interrupted';

    public const BUSY = 'busy';

    /** Longer than the job timeout (3600 s), so a second worker can never start while the first still runs. */
    public const LOCK_SECONDS = 7200;

    public function __construct(
        private readonly TenantDatabaseResolver $resolver,
        private readonly DataClassifications $classifications,
        private readonly ChangeTenantStatus $status,
        private readonly LifecycleNotices $notices,
        private readonly AuditLogger $audit,
        private readonly TenantProvisioner $provisioner,
        private readonly DeletionWorkflow $workflow,
        private readonly DeletionEvidence $evidence,
    ) {}

    /** @return string completed | waiting_for_backup | interrupted | failed | busy | nothing */
    public function __invoke(string $deletionRequestId): string
    {
        if (! app()->runningInConsole()) {
            throw new LogicException('Permanent deletion runs only on the queue worker or the CLI (decision D5-2).');
        }

        $lock = Cache::lock(self::lockKey($deletionRequestId), self::LOCK_SECONDS);
        if (! $lock->get()) {
            return self::BUSY;
        }

        try {
            return $this->execute($deletionRequestId);
        } finally {
            $lock->release();
        }
    }

    public static function lockKey(string $deletionRequestId): string
    {
        return 'tenant-deletion:'.$deletionRequestId;
    }

    private function execute(string $deletionRequestId): string
    {
        $request = DeletionRequest::query()->find($deletionRequestId);
        if ($request === null || ! in_array($request->status, ['approved', 'executing'], true)) {
            return 'nothing';
        }

        $tenant = Tenant::query()->findOrFail($request->tenant_id);
        $approvals = $this->validApprovals($request);
        if ($approvals === null || $tenant->status !== TenantStatus::PendingDeletion) {
            return $this->stop($request, 'The approvals or the school status no longer allow this deletion.');
        }

        $backup = $request->pre_deletion_export_id === null ? null : ExportJob::query()->find($request->pre_deletion_export_id);
        if ($request->purge_started_at === null) {
            if ($backup === null || in_array($backup->status, ['failed', 'expired', 'rejected'], true)) {
                return $this->stop($request, 'The pre-deletion backup failed or is missing: submit a new deletion request (§9.10.5).');
            }
            if ($backup->status !== 'succeeded' || $backup->checksum_sha256 === null || $backup->backup_run_id === null) {
                return self::WAITING;
            }
            $maxAge = (int) config('alt.lifecycle.pre_deletion_backup_max_age_hours');
            if ($backup->finished_at === null || $backup->finished_at->lt(CarbonImmutable::now('UTC')->subHours($maxAge))) {
                $this->workflow->refreshBackup($request);

                return self::WAITING;
            }
            try {
                // EV-01: every piece of evidence that must exist beforehand is checked before anything is removed.
                $this->evidence->precheck($request, $tenant, $backup);
            } catch (EvidenceIncomplete $e) {
                return $this->stop($request, $e->getMessage());
            }
        } elseif ($backup === null) {
            return $this->stop($request, 'The pre-deletion backup record is missing.');
        }

        $request->forceFill(['status' => 'executing', 'started_at' => $request->started_at ?? CarbonImmutable::now('UTC'), 'error' => null])->save();

        if ($request->account_locked_at !== null) {
            // Resumed after the verified purge and the account lock: the school database can no longer be opened, so
            // only the record is completed, from the verification stored before the lock.
            $results = (array) $request->verification;
        } else {
            try {
                $results = $this->resolver->run($tenant, ResolutionPurpose::Deletion, fn () => $this->purgeDatabase($request, $tenant));
                $results = [...$results, ...$this->purgeFiles($tenant)];
            } catch (UnclassifiedData $e) {
                return $this->stop($request, $e->getMessage());
            } catch (Throwable $e) {
                report($e);

                return $this->stop($request, 'Deletion stopped: '.class_basename($e).'. Check the logs; the scheduler runs it again.');
            }

            $verified = array_reduce($results, fn (bool $ok, array $r) => $ok && $r['verified'], true);
            if (! $verified) {
                return $this->stop($request, 'Post-deletion verification found data that should have been removed.', $results);
            }

            try {
                $request->forceFill(['verification' => $results])->save();
                $this->lockAccount($tenant);
                $request->forceFill(['account_locked_at' => CarbonImmutable::now('UTC')])->save();
            } catch (Throwable $e) {
                report($e);

                return $this->stop($request, 'The school account could not be locked: '.class_basename($e).'. Check the logs; the scheduler runs it again.', $results);
            }
        }

        try {
            $this->complete($request, $tenant, $results, $approvals, $backup);
        } catch (Throwable $e) {
            report($e);

            return $this->stop($request, 'Deletion could not be completed: '.class_basename($e).'. Check the logs; the scheduler runs it again.', $results);
        }

        return 'completed';
    }

    /**
     * @param  list<array<string, mixed>>  $results
     * @param  list<array{approver_id: string, capacity: string}>  $approvals
     */
    private function complete(DeletionRequest $request, Tenant $tenant, array $results, array $approvals, ExportJob $backup): void
    {
        DB::connection('central')->transaction(function () use ($request, $tenant, $results, $approvals, $backup) {
            $now = CarbonImmutable::now('UTC');
            $inventory = (array) $request->refresh()->inventory;
            foreach ($results as $r) {
                (new DeletionAuditEntry)->forceFill([
                    'deletion_request_id' => $request->id, 'tenant_id' => $tenant->id, 'object' => $r['object'], 'category' => $r['category'],
                    'academic_record' => $r['academic_record'], 'action' => $r['action'],
                    'rows_before' => $inventory[$r['object']]['rows'] ?? null, 'rows_after' => $r['rows_after'] ?? null,
                    'files_removed' => isset($r['files_remaining']) ? (int) ($inventory[$r['object']]['files'] ?? 0) - (int) $r['files_remaining'] : null,
                    'verified' => $r['verified'], 'approvals' => $approvals, 'recorded_at' => $now,
                ])->save();
            }

            $locked = Tenant::query()->lockForUpdate()->findOrFail($tenant->id);
            $actor = AuditActor::system('Tenant deletion');
            $locked = ($this->status)($locked, TenantStatus::Deleted, 'Permanent deletion executed after two-person approval (D-21)', $actor);
            $locked->forceFill(['archive_status' => 'retained_archive', 'deletion_completed_at' => $now])->save();
            TenantDatabase::query()->where('tenant_id', $tenant->id)->update(['status' => TenantDatabaseStatus::Archived->value, 'updated_at' => $now]);

            $request->forceFill(['status' => 'completed', 'completed_at' => $now, 'verified' => true, 'error' => null,
                'verification' => array_map(fn ($r) => ['object' => $r['object'], 'action' => $r['action'], 'verified' => $r['verified']], $results)])->save();

            $final = $this->audit->record('tenant.deleted', $request, after: [
                'purged' => count(array_filter($results, fn ($r) => $r['action'] === 'purged')),
                'retained' => count(array_filter($results, fn ($r) => $r['action'] !== 'purged')),
                'pre_deletion_backup' => $backup->storage_ref, 'backup_checksum' => $backup->checksum_sha256,
            ], tenant: $locked->tenantKey(), actor: $actor);
            if (! $final instanceof AuditEvent) {
                throw new EvidenceIncomplete('The final audit entry was not written to the central audit log (EV-01).');
            }
            // EV-01 / Q-134: no evidence package, no deletion (this transaction rolls back and the run is resumed).
            $this->evidence->record($request->refresh(), $locked, $results, $approvals, $backup, $final, $now);
            $this->notices->record($locked, 'deleted');
        });
    }

    /** @return list<array{approver_id: string, capacity: string}>|null */
    private function validApprovals(DeletionRequest $request): ?array
    {
        $approved = $request->approvals()->where('decision', 'approved')->get();
        $people = $approved->pluck('approver_id')->unique();
        $capacities = $approved->pluck('capacity')->unique()->sort()->values()->all();

        if ($approved->count() !== 2 || $people->count() !== 2 || $people->contains($request->requested_by)
            || $capacities !== [DeletionApproval::DELETION_APPROVER, DeletionApproval::SUPER_ADMINISTRATOR]
            || $request->approvals()->where('decision', 'rejected')->exists()) {
            return null;
        }

        return $approved->map(fn (DeletionApproval $a) => ['approver_id' => $a->approver_id, 'capacity' => $a->capacity])->values()->all();
    }

    /**
     * Inside the resolved school only (the tenant connection points at this one database). The inventory is stored
     * before the first row is removed; a resumed run keeps the first inventory.
     *
     * @return list<array<string, mixed>>
     */
    private function purgeDatabase(DeletionRequest $request, Tenant $tenant): array
    {
        $db = DB::connection('tenant');
        $tables = array_map(fn ($row) => (string) $row->name, $db->select("SELECT TABLE_NAME AS name FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE' ORDER BY TABLE_NAME"));

        $unknown = array_values(array_filter($tables, fn (string $t) => $this->classifications->forTable($t) === null));
        if ($unknown !== []) {
            throw new UnclassifiedData('Deletion refused: the school database holds unclassified tables ('.implode(', ', $unknown).'). Classify them first (§9.10.4).');
        }
        foreach ($tables as $table) {
            if (preg_match('/^[a-z0-9_]{1,64}$/', $table) !== 1) {
                throw new UnclassifiedData('Unexpected table name in the school database.');
            }
        }
        $fileDirs = $this->fileDirectories($tenant);

        if ($request->purge_started_at === null) {
            $inventory = [];
            foreach ($tables as $table) {
                $inventory['table:'.$table] = ['rows' => (int) $db->table($table)->count()];
            }
            $disk = Storage::disk((string) config('alt.files.disk'));
            foreach ($fileDirs as $object => $dir) {
                $inventory[$object] = ['files' => count($disk->allFiles($dir))];
            }
            $request->forceFill(['purge_started_at' => CarbonImmutable::now('UTC'), 'inventory' => $inventory])->save();
            $this->audit->record('tenant.deletion_purge_started', $request, after: ['inventory' => $inventory],
                tenant: $tenant->tenantKey(), actor: AuditActor::system('Tenant deletion'));
        }
        $inventory = (array) $request->inventory;

        $results = [];
        $db->statement('SET FOREIGN_KEY_CHECKS = 0');
        try {
            foreach ($tables as $table) {
                $entry = (array) $this->classifications->forTable($table);
                $action = $this->classifications->treatment('table:'.$table);
                if ($action === 'purged') {
                    $db->table($table)->delete();
                }
                $after = (int) $db->table($table)->count();
                $before = (int) ($inventory['table:'.$table]['rows'] ?? $after);
                $results[] = [
                    'object' => 'table:'.$table, 'category' => (int) $entry['category'], 'academic_record' => (bool) ($entry['academic_record'] ?? false),
                    'action' => $action, 'rows_after' => $after,
                    'verified' => $action === 'purged' ? $after === 0 : $after === $before,
                ];
            }
        } finally {
            $db->statement('SET FOREIGN_KEY_CHECKS = 1');
        }

        return $results;
    }

    /**
     * The storage folder of each file class ("path" below the school's root). A purged folder that contains a
     * retained class's folder is refused, so a later class (issued documents, Prompt 27) is never swept away with its
     * parent (architecture review A-5).
     *
     * @return array<string, string>
     */
    private function fileDirectories(Tenant $tenant): array
    {
        $root = $tenant->tenantKey()->value;
        $dirs = [];
        foreach ($this->classifications->fileClasses() as $object => $entry) {
            $path = trim((string) ($entry['path'] ?? ''), '/');
            if ($path !== '' && preg_match('#^[a-z0-9_\-]+(/[a-z0-9_\-]+)*$#', $path) !== 1) {
                throw new UnclassifiedData('Unexpected storage path for '.$object.'.');
            }
            $dirs[$object] = $path === '' ? $root : $root.'/'.$path;
        }
        foreach ($dirs as $purgedObject => $purgedDir) {
            if ($this->classifications->treatment($purgedObject) !== 'purged') {
                continue;
            }
            foreach ($dirs as $object => $dir) {
                if ($object !== $purgedObject && $this->classifications->treatment($object) !== 'purged'
                    && ($dir === $purgedDir || str_starts_with($dir.'/', $purgedDir.'/'))) {
                    throw new UnclassifiedData('Deletion refused: '.$object.' is kept but lies inside '.$purgedObject.', which would be removed (§9.10.4).');
                }
            }
        }

        return $dirs;
    }

    /** @return list<array<string, mixed>> */
    private function purgeFiles(Tenant $tenant): array
    {
        $results = [];
        $disk = Storage::disk((string) config('alt.files.disk'));
        $classes = $this->classifications->fileClasses();
        foreach ($this->fileDirectories($tenant) as $object => $dir) {
            $entry = $classes[$object];
            $action = $this->classifications->treatment($object);
            $count = count($disk->allFiles($dir));
            if ($action === 'purged') {
                $disk->deleteDirectory($dir);
            }
            $remaining = count($disk->allFiles($dir));
            $results[] = [
                'object' => $object, 'category' => (int) $entry['category'], 'academic_record' => (bool) ($entry['academic_record'] ?? false),
                'action' => $action, 'files_remaining' => $remaining,
                'verified' => $action === 'purged' ? $remaining === 0 : $remaining === $count,
            ];
        }

        return $results;
    }

    /** The restricted archive is never opened by the school again: its MySQL account is locked (§9.10.4). */
    private function lockAccount(Tenant $tenant): void
    {
        $database = $tenant->database()->first();
        if ($database !== null) {
            $this->provisioner->lockAccount($database);
        }
    }

    /**
     * Before the purge started: the request fails (nothing was removed; a new request can be raised). After: it stays
     * executing with the error and is run again by the scheduler; it is never reported as failed or deleted.
     *
     * @param  list<array<string, mixed>>  $results
     */
    private function stop(DeletionRequest $request, string $message, array $results = []): string
    {
        $interrupted = $request->purge_started_at !== null;
        $request->forceFill(['status' => $interrupted ? 'executing' : 'failed', 'error' => mb_substr($message, 0, 500),
            'verified' => $results === [] ? null : false, 'verification' => $results === [] ? null : $results])->save();
        Log::critical($interrupted ? 'tenant.deletion_interrupted' : 'tenant.deletion_failed', ['request' => $request->id]);
        $this->audit->record($interrupted ? 'tenant.deletion_interrupted' : 'tenant.deletion_failed', $request,
            after: ['error' => mb_substr($message, 0, 200)], actor: AuditActor::system('Tenant deletion'));

        return $interrupted ? self::INTERRUPTED : 'failed';
    }
}
