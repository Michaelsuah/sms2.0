<?php

declare(strict_types=1);

namespace App\Modules\TenantLifecycle\Actions;

use App\Modules\Tenancy\Actions\ChangeTenantStatus;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\TenantStatus;
use App\Modules\TenantLifecycle\Deletion\DeletionWorkflow;
use App\Modules\TenantLifecycle\Deletion\ExecuteTenantDeletionJob;
use App\Modules\TenantLifecycle\Models\DeletionRequest;
use App\Modules\TenantLifecycle\Models\ReactivationRequest;
use App\Modules\TenantLifecycle\Models\SchoolReactivationRequest;
use App\Modules\TenantLifecycle\Notifications\LifecycleNotices;
use App\Support\Audit\AuditActor;
use App\Support\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The lifecycle timers (§9.10.1, §9.10.2, OFF-02; D-20), run by `lifecycle:tick` (scheduled). Each step is idempotent
 * and works on one school at a time in its own transaction:
 *
 * 1. requested cancellations whose date has come take effect (Cancelled, D-22 deactivation, D-20 clock starts)
 * 2. grace ended → Archived (retention period)
 * 3. final warning due (scheduled deletion − 14 days by default) → warning notice with the export offer; the date never moves
 * 4. scheduled deletion date reached AND the final warning sent → Pending Deletion and a deletion request is RAISED;
 *    nothing is ever deleted here
 * 5. housekeeping: expired late-reactivation requests; approved deletions waiting for their backup, and interrupted
 *    ones, are dispatched again (the execution holds a per-request lock, so a second copy returns at once)
 */
final class LifecycleScheduler
{
    public function __construct(
        private readonly TenantLifecycle $lifecycle,
        private readonly ChangeTenantStatus $status,
        private readonly LifecycleNotices $notices,
        private readonly DeletionWorkflow $deletions,
        private readonly AuditLogger $audit,
    ) {}

    /** @return array<string, int> counts per step */
    public function tick(?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now('UTC');
        $actor = AuditActor::system('Lifecycle scheduler');
        $counts = ['cancelled' => 0, 'archived' => 0, 'warned' => 0, 'pending_deletion' => 0, 'reactivation_expired' => 0, 'deletions_dispatched' => 0];

        $ids = fn (callable $scope) => $scope(Tenant::query())->orderBy('id')->pluck('id')->all();

        foreach ($ids(fn ($q) => $q->whereNotNull('cancellation_effective_at')->whereNull('cancelled_at')->where('cancellation_effective_at', '<=', $now)
            ->whereIn('status', [TenantStatus::CancellationRequested->value, TenantStatus::Suspended->value])) as $id) {
            $counts['cancelled'] += $this->safely($id, fn (Tenant $t) => $this->lifecycle->cancelNow($t, $actor, 'The requested cancellation date was reached'));
        }

        foreach ($ids(fn ($q) => $q->where('status', TenantStatus::Suspended->value)->whereNotNull('cancelled_at')->where('grace_ends_at', '<=', $now)) as $id) {
            $counts['archived'] += $this->safely($id, function (Tenant $t) use ($actor, $now) {
                $t = ($this->status)($t, TenantStatus::Archived, 'Grace period ended: retention (archive) period starts', $actor);
                $t->forceFill(['archive_status' => 'archived', 'archived_at' => $now])->save();
                $this->notices->record($t, 'archived', $this->lifecycle->dates($t));
            }, fn (Tenant $t) => $t->status === TenantStatus::Suspended && $t->cancelled_at !== null && ! $t->grace_ends_at?->isAfter($now));
        }

        foreach ($ids(fn ($q) => $q->whereIn('status', [TenantStatus::Suspended->value, TenantStatus::Archived->value])->whereNotNull('cancelled_at')
            ->whereNull('final_warning_sent_at')->where('final_warning_at', '<=', $now)) as $id) {
            $counts['warned'] += $this->safely($id, function (Tenant $t) use ($now) {
                // The warning NEVER moves the scheduled date (D-20); it only records that it was sent and to whom.
                $t->forceFill(['final_warning_sent_at' => $now])->save();
                $this->notices->record($t, 'final_warning', $this->lifecycle->dates($t));
                $this->audit->record('tenant.final_warning_sent', $t, after: $this->lifecycle->dates($t), tenant: $t->tenantKey(), actor: AuditActor::system('Lifecycle scheduler'));
            }, fn (Tenant $t) => $t->final_warning_sent_at === null && $t->cancelled_at !== null);
        }

        // Never before the final warning was sent (code review C13-3): when the warning step failed, the school stays
        // Archived (with its export offer) and the failure is reported; the warning step above runs first in each tick.
        foreach ($ids(fn ($q) => $q->where('status', TenantStatus::Archived->value)->whereNotNull('cancelled_at')->whereNotNull('final_warning_sent_at')
            ->where('scheduled_deletion_at', '<=', $now)) as $id) {
            $counts['pending_deletion'] += $this->safely($id, function (Tenant $t) use ($actor) {
                $t = ($this->status)($t, TenantStatus::PendingDeletion, 'Scheduled deletion date reached: deletion approval requested (never automatic, §9.10.8)', $actor);
                $this->deletions->raise($t);
                $this->notices->record($t, 'pending_deletion', $this->lifecycle->dates($t));
            }, fn (Tenant $t) => $t->status === TenantStatus::Archived && $t->final_warning_sent_at !== null && ! $t->scheduled_deletion_at?->isAfter($now));
        }

        $counts['reactivation_expired'] = ReactivationRequest::query()->where('status', 'pending')->where('valid_until', '<=', $now)
            ->update(['status' => 'expired', 'updated_at' => $now]);
        // Q-131: a school's own request expires once its school can no longer be reactivated (D-23).
        $counts['reactivation_expired'] += SchoolReactivationRequest::query()->where('status', 'pending')
            ->whereIn('tenant_id', Tenant::query()->whereIn('status', [TenantStatus::PendingDeletion->value, TenantStatus::Deleted->value])->select('id'))
            ->update(['status' => 'expired', 'updated_at' => $now]);

        foreach (DeletionRequest::query()->whereIn('status', ['approved', 'executing'])->pluck('id') as $requestId) {
            ExecuteTenantDeletionJob::dispatch((string) $requestId);
            $counts['deletions_dispatched']++;
        }

        return $counts;
    }

    /**
     * One school, one transaction; a failure is reported and never stops the other schools.
     *
     * @param  callable(Tenant): mixed  $work
     * @param  (callable(Tenant): bool)|null  $stillDue  re-checked on the locked row
     */
    private function safely(string $tenantId, callable $work, ?callable $stillDue = null): int
    {
        try {
            return DB::connection('central')->transaction(function () use ($tenantId, $work, $stillDue) {
                $tenant = Tenant::query()->lockForUpdate()->findOrFail($tenantId);
                if ($stillDue !== null && ! $stillDue($tenant)) {
                    return 0;
                }
                $work($tenant);

                return 1;
            });
        } catch (Throwable $e) {
            report($e);

            return 0;
        }
    }
}
