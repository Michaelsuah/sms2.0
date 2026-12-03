<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Actions;

use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\TenantStatus;
use App\Modules\Tenancy\Models\TenantStatusChange;
use App\Support\Audit\AuditActor;
use App\Support\Audit\AuditDomain;
use App\Support\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Moves a school to another status along the allowed transitions (OFF-01, §9.10.1), with a reason, an append-only
 * history row and a platform audit entry. The resolver reads the new status on the next resolution. The school
 * database is never touched here (§9.10.1). Prompt 13 adds the timed lifecycle on top.
 */
final class ChangeTenantStatus
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function __invoke(Tenant $tenant, TenantStatus $to, string $reason, ?AuditActor $actor = null): Tenant
    {
        if (trim($reason) === '') {
            throw new InvalidArgumentException('A status change needs a reason.');
        }

        return DB::connection('central')->transaction(function () use ($tenant, $to, $reason, $actor) {
            $locked = Tenant::query()->lockForUpdate()->findOrFail($tenant->id);
            $from = $locked->status;

            if (! $from->canBecome($to)) {
                throw new InvalidArgumentException("A school cannot move from {$from->value} to {$to->value}.");
            }

            $locked->forceFill(['status' => $to])->save();
            $actor ??= AuditActor::system();

            (new TenantStatusChange)->forceFill([
                'tenant_id' => $locked->id,
                'from_status' => $from,
                'to_status' => $to,
                'reason' => $reason,
                'actor_type' => $actor->type,
                'actor_id' => $actor->id,
                'changed_at' => CarbonImmutable::now('UTC'),
            ])->save();

            $this->audit->record('tenant.status_changed', $locked, before: ['status' => $from->value], after: ['status' => $to->value], reason: $reason, domain: AuditDomain::Platform, tenant: $locked->tenantKey(), actor: $actor);

            return $locked;
        });
    }

    /**
     * Records a lifecycle event that keeps the status (for example a school suspended for non-payment that is now
     * cancelled, §13.5 / §9.10.1) in the same append-only history and audit trail. Call inside the caller's transaction.
     */
    public function restate(Tenant $tenant, string $reason, ?AuditActor $actor = null): void
    {
        if (trim($reason) === '') {
            throw new InvalidArgumentException('A status change needs a reason.');
        }

        $actor ??= AuditActor::system();
        (new TenantStatusChange)->forceFill([
            'tenant_id' => $tenant->id,
            'from_status' => $tenant->status,
            'to_status' => $tenant->status,
            'reason' => $reason,
            'actor_type' => $actor->type,
            'actor_id' => $actor->id,
            'changed_at' => CarbonImmutable::now('UTC'),
        ])->save();

        $this->audit->record('tenant.status_restated', $tenant, after: ['status' => $tenant->status->value], reason: $reason, domain: AuditDomain::Platform, tenant: $tenant->tenantKey(), actor: $actor);
    }
}
