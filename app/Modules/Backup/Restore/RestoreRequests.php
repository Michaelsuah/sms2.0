<?php

declare(strict_types=1);

namespace App\Modules\Backup\Restore;

use App\Modules\Backup\Models\RestoreDrill;
use App\Modules\Backup\Models\RestoreStatus;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\TenantDatabaseStatus;
use App\Support\Audit\AuditActor;
use App\Support\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Asks the backup agent to restore one school into a NEW isolated database (BAK-02, §19.3; Prompt 11 task 4).
 * The target is always alt_restore_<drill id>: the name is generated here, never taken from input, and the agent and
 * the MySQL restore account both refuse anything else. Restoring over a live school is not offered by any command;
 * it is the separate authorized runbook step in docs/runbooks/restore-single-school.md.
 */
final class RestoreRequests
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function request(Tenant $tenant, ?CarbonImmutable $pointInTime, string $reason, bool $verifyOthers = false, ?AuditActor $actor = null): RestoreDrill
    {
        $reason = trim($reason);

        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 500) {
            throw new InvalidArgumentException('A restore needs a reason of 5 to 500 characters.');
        }
        if ($pointInTime !== null && $pointInTime->isFuture()) {
            throw new InvalidArgumentException('The point in time cannot be in the future.');
        }
        if ($tenant->database === null || $tenant->database->status === TenantDatabaseStatus::Deleted) {
            throw new InvalidArgumentException('This school has no database registry entry to restore from.');
        }

        $id = strtolower((string) Str::ulid());
        $drill = new RestoreDrill;
        $drill->forceFill([
            'id' => $id,
            'tenant_id' => $tenant->id,
            'reason' => $reason,
            'point_in_time' => $pointInTime?->utc(),
            'target_database' => config('alt.backup.restore_prefix').$id,
            'verify_others' => $verifyOthers,
            'status' => RestoreStatus::Requested,
        ])->save();

        $this->audit->record('backup.restore_requested', $drill, after: [
            'school' => $tenant->key, 'point_in_time' => $pointInTime?->utc()->toIso8601String() ?? 'latest', 'target' => $drill->target_database,
        ], reason: $reason, actor: $actor ?? AuditActor::system('Console'));

        return $drill;
    }
}
