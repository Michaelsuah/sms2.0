<?php

declare(strict_types=1);

namespace App\Modules\TenantLifecycle\Actions;

use App\Modules\Identity\Models\CentralUser;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\TenantLifecycle\Models\RetentionAgreement;
use App\Modules\TenantLifecycle\Timeline\LifecycleTimings;
use App\Support\Audit\AuditActor;
use App\Support\Audit\AuditLogger;
use App\Support\Security\SecurityAlerts;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * D-25 (§9.10.6, §9.10.7, OFF-08): a school gets non-default grace or retention periods only by a written agreement,
 * approved by a Platform Super Administrator, recorded in the tenant registry. A platform user holding
 * tenant.lifecycle records the agreement; a DIFFERENT person who is a Super Administrator approves it. An agreement
 * applies when Cancelled takes effect; a timeline already running is never changed retroactively.
 */
final class RetentionAgreements
{
    public function __construct(private readonly LifecycleAuthority $authority, private readonly AuditLogger $audit) {}

    public function record(CentralUser $by, Tenant $tenant, string $reference, CarbonImmutable $signedOn, int $graceDays, int $retentionDays): RetentionAgreement
    {
        $this->authority->require($by, LifecycleAuthority::LIFECYCLE);
        if (mb_strlen(trim($reference)) < 3) {
            throw new LifecycleRefused('Enter the reference of the signed written agreement.');
        }
        if ($signedOn->isAfter(CarbonImmutable::now('UTC')->endOfDay())) {
            throw new LifecycleRefused('The agreement must already be signed.');
        }
        try {
            new LifecycleTimings($graceDays, $retentionDays, (int) config('alt.lifecycle.final_warning_days'));
        } catch (InvalidArgumentException $e) {
            throw new LifecycleRefused($e->getMessage().' The final warning lasts '.config('alt.lifecycle.final_warning_days').' days.');
        }
        if ($graceDays > 3650 || $retentionDays > 3650) {
            throw new LifecycleRefused('Periods longer than ten years are not accepted.');
        }

        return DB::connection('central')->transaction(function () use ($by, $tenant, $reference, $signedOn, $graceDays, $retentionDays) {
            $t = Tenant::query()->lockForUpdate()->findOrFail($tenant->id);
            if ($t->cancelled_at !== null) {
                throw new LifecycleRefused('This school\'s lifecycle timeline is already running; an agreement cannot change it.');
            }
            if (RetentionAgreement::query()->where('tenant_id', $t->id)->where('status', 'pending')->exists()) {
                throw new LifecycleRefused('An agreement for this school is already waiting for approval.');
            }

            $agreement = new RetentionAgreement;
            $agreement->forceFill([
                'tenant_id' => $t->id, 'agreement_reference' => trim($reference), 'signed_on' => $signedOn->startOfDay(),
                'grace_days' => $graceDays, 'retention_days' => $retentionDays, 'status' => 'pending',
                'requested_by' => $by->id, 'requested_at' => CarbonImmutable::now('UTC'),
            ])->save();
            $this->audit->record('tenant.retention_agreement_recorded', $agreement, after: ['grace_days' => $graceDays, 'retention_days' => $retentionDays], tenant: $t->tenantKey(), actor: AuditActor::fromUser($by));

            return $agreement;
        });
    }

    public function decide(CentralUser $by, RetentionAgreement $agreement, bool $approve, string $reason): RetentionAgreement
    {
        $this->authority->requireSuperAdministrator($by);
        if (mb_strlen(trim($reason)) < 5) {
            throw new LifecycleRefused('Give a reason (at least five characters).');
        }

        // Refused before any transaction, so the refusal stays in the audit log (D-25 maker-checker).
        if ($agreement->requested_by === $by->id) {
            $this->audit->record('tenant.retention_agreement_self_approval_refused', $agreement, reason: $reason, actor: AuditActor::fromUser($by));
            app(SecurityAlerts::class)->raise('security.self_approval_attempt', ['operation' => 'retention_agreement', 'domain' => 'platform']);

            throw new LifecycleRefused('You cannot approve an agreement you recorded.');
        }

        return DB::connection('central')->transaction(function () use ($by, $agreement, $approve, $reason) {
            $t = Tenant::query()->lockForUpdate()->findOrFail($agreement->tenant_id);
            $locked = RetentionAgreement::query()->lockForUpdate()->findOrFail($agreement->id);
            $actor = AuditActor::fromUser($by);
            if ($locked->status !== 'pending') {
                throw new LifecycleRefused('This agreement is no longer waiting for a decision.');
            }
            if ($approve && $t->cancelled_at !== null) {
                throw new LifecycleRefused('This school\'s lifecycle timeline is already running; an agreement cannot change it.');
            }

            if ($approve) {
                RetentionAgreement::query()->where('tenant_id', $t->id)->where('status', 'approved')->update(['status' => 'superseded', 'updated_at' => CarbonImmutable::now('UTC')]);
            }
            $locked->forceFill(['status' => $approve ? 'approved' : 'rejected', 'decided_by' => $by->id, 'decided_at' => CarbonImmutable::now('UTC'), 'decision_reason' => $reason])->save();
            $this->audit->record($approve ? 'tenant.retention_agreement_approved' : 'tenant.retention_agreement_rejected', $locked, reason: $reason, tenant: $t->tenantKey(), actor: $actor);

            return $locked;
        });
    }
}
