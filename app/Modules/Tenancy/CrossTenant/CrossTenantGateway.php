<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\CrossTenant;

use App\Modules\Tenancy\Exceptions\CrossTenantAccessDenied;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Support\SecurityEvents;
use App\Modules\Tenancy\Support\TenantDatabaseResolver;
use App\Support\Audit\AuditActor;
use App\Support\Audit\AuditDomain;
use App\Support\Audit\AuditLogger;
use App\Support\Audit\AuditSubject;
use Closure;

/**
 * The only way to read a school database other than the current one (TEN-11, §9.2.1, §18.1).
 *
 * Each call names an allow-listed service and one target school, opens that school through the resolver with
 * the school's own credentials, and writes an audit entry in the platform log and in the school's log. Public-facing
 * callers (transfer status, Prompt 28) add their own rate limits; this gateway has no public route.
 */
final class CrossTenantGateway
{
    public function __construct(
        private readonly TenantDatabaseResolver $resolver,
        private readonly AuditLogger $audit,
        private readonly SecurityEvents $security,
    ) {}

    /** Looks a service up by name. Any name outside the allow-list is refused and logged (SEC-04). */
    public function service(string $name): CrossTenantService
    {
        $service = CrossTenantService::tryFrom($name);

        if ($service === null) {
            $this->security->crossTenantDenied('unlisted_service', ['service' => mb_substr($name, 0, 64)]);

            throw new CrossTenantAccessDenied('Only the four allow-listed services may read across schools.');
        }

        return $service;
    }

    /**
     * @template T
     *
     * @param  Closure(CrossTenantReader): T  $work
     * @return T
     */
    public function read(CrossTenantService $service, Tenant $target, string $reason, Closure $work, ?AuditActor $actor = null): mixed
    {
        $subject = AuditSubject::of('cross_tenant_service', $service->value);

        $this->audit->record('cross_tenant.read', $subject, after: ['service' => $service->value], reason: $reason, domain: AuditDomain::Platform, tenant: $target->tenantKey(), actor: $actor);

        return $this->resolver->runForCrossTenantService($service, $target, function () use ($service, $target, $reason, $work, $subject, $actor) {
            $this->audit->record('cross_tenant.read', $subject, after: ['service' => $service->value], reason: $reason, domain: AuditDomain::School, actor: $actor);

            $reader = new CrossTenantReader($service, $target->key, $this->security);

            try {
                return $work($reader);
            } finally {
                $reader->close();
            }
        });
    }
}
