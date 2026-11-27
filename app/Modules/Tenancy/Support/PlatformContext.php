<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Support;

use App\Modules\Tenancy\Exceptions\TenantAccessDenied;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\Audit\AuditActor;
use App\Support\Audit\AuditDomain;
use App\Support\Audit\AuditLogger;
use App\Support\Audit\AuditSubject;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Contracts\Auth\Authenticatable;
use InvalidArgumentException;

/**
 * AfroLandTech support access to one school's data (AUZ-05 groundwork, §8.4, §16.1, §18.1).
 *
 * - Needs the platform ability "platform.support-access" for that school. Prompt 07 defines it from the platform
 *   permission catalog; until then no gate is defined, so the check always refuses (fail closed).
 * - Needs a written reason. Each start and end is audited in the platform log AND in the school's own log.
 * - Is time-limited: after expiresAt every school query and every school-scoped call refuses.
 */
final class PlatformContext
{
    public const ABILITY = 'platform.support-access';

    public function __construct(
        private readonly Gate $gate,
        private readonly TenantDatabaseResolver $resolver,
        private readonly AuditLogger $audit,
        private readonly TenantContext $context,
    ) {}

    public function actAsSupportForTenant(Authenticatable $staff, Tenant $tenant, string $reason, ?int $minutes = null): SupportSession
    {
        if (! $this->gate->forUser($staff)->allows(self::ABILITY, [$tenant])) {
            throw new AuthorizationException('Support access to this school is not permitted.');
        }

        $reason = trim($reason);
        $max = (int) config('alt.tenancy.support_access_max_minutes');
        $minutes ??= (int) config('alt.tenancy.support_access_default_minutes');

        if (mb_strlen($reason) < 10) {
            throw new InvalidArgumentException('Support access needs a written reason (at least 10 characters).');
        }
        if ($minutes < 1 || $minutes > $max) {
            throw new InvalidArgumentException("Support access lasts between 1 and {$max} minutes.");
        }

        $now = CarbonImmutable::now('UTC');
        $session = new SupportSession($tenant->key, (string) $staff->getAuthIdentifier(), $reason, $now, $now->addMinutes($minutes));
        $actor = AuditActor::fromUser($staff);
        $after = ['expires_at' => $session->expiresAt->toIso8601String()];

        $subject = AuditSubject::of('tenant', $tenant->key);

        // Open first, so "started" is only recorded for access that really began (security review S-5). If either
        // audit write fails, the access is closed again: there is never unaudited support access.
        $this->resolver->activate($tenant, ResolutionPurpose::Support, $session->expiresAt);

        try {
            $this->audit->record('support.access_started', $subject, after: $after, reason: $reason, domain: AuditDomain::School, actor: $actor);
            $this->audit->record('support.access_started', $subject, after: $after, reason: $reason, domain: AuditDomain::Platform, tenant: $tenant->tenantKey(), actor: $actor);
        } catch (\Throwable $e) {
            $this->resolver->deactivate();

            throw $e;
        }

        return $session;
    }

    /**
     * Ends a support session and records it in both logs. A session that already expired is recorded as
     * "support.access_expired" in the school's log too, so the school always sees when access stopped.
     */
    public function endSupport(Authenticatable $staff, SupportSession $session): void
    {
        $active = $this->context->raw();

        if ($active !== null && ($active->purpose !== ResolutionPurpose::Support || $active->key->value !== $session->tenantKey)) {
            throw new \LogicException('This support session is not the active context.');
        }

        $actor = AuditActor::fromUser($staff);
        $subject = AuditSubject::of('tenant', $session->tenantKey);
        $expired = $session->expiresAt->isPast();
        $action = $expired ? 'support.access_expired' : 'support.access_ended';
        $tenant = Tenant::findByKey($session->tenantKey);

        try {
            if (! $expired && $active !== null) {
                $this->audit->record($action, $subject, reason: $session->reason, domain: AuditDomain::School, actor: $actor);
            }
        } finally {
            $this->resolver->deactivate();
        }

        // The platform entry is written first, so it exists even if the school entry cannot be (code review C-11).
        $this->audit->record($action, $subject, reason: $session->reason, domain: AuditDomain::Platform, tenant: $tenant?->tenantKey(), actor: $actor);

        if ($expired && $tenant !== null) {
            // The expired context refuses every statement, so the school entry is written in a fresh, short context.
            // If the school's status no longer allows support access, the platform log records that instead.
            try {
                $this->resolver->run($tenant, ResolutionPurpose::Support, fn () => $this->audit->record($action, $subject, reason: $session->reason, domain: AuditDomain::School, actor: $actor));
            } catch (TenantAccessDenied) {
                $this->audit->record('support.school_log_unavailable', $subject, reason: 'School status no longer allows writing the support end entry', domain: AuditDomain::Platform, tenant: $tenant->tenantKey(), actor: $actor);
            }
        }
    }
}
