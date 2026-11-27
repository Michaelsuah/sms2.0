<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Support;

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

        $this->audit->record('support.access_started', AuditSubject::of('tenant', $tenant->key), after: $after, reason: $reason, domain: AuditDomain::Platform, tenant: $tenant->tenantKey(), actor: $actor);
        $this->resolver->activate($tenant, ResolutionPurpose::Support, $session->expiresAt);
        $this->audit->record('support.access_started', AuditSubject::of('tenant', $tenant->key), after: $after, reason: $reason, domain: AuditDomain::School, actor: $actor);

        return $session;
    }

    public function endSupport(Authenticatable $staff, SupportSession $session): void
    {
        $actor = AuditActor::fromUser($staff);
        $subject = AuditSubject::of('tenant', $session->tenantKey);

        try {
            if (! $session->expiresAt->isPast()) {
                $this->audit->record('support.access_ended', $subject, reason: $session->reason, domain: AuditDomain::School, actor: $actor);
            }
        } finally {
            $this->resolver->deactivate();
            $tenant = Tenant::findByKey($session->tenantKey);
            $this->audit->record('support.access_ended', $subject, reason: $session->reason, domain: AuditDomain::Platform, tenant: $tenant?->tenantKey(), actor: $actor);
        }
    }
}
