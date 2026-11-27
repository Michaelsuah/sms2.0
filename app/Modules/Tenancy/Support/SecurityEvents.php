<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Support;

use App\Support\Audit\AuditDomain;
use App\Support\Audit\AuditLogger;
use App\Support\Audit\AuditSubject;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Records security events about tenancy (SEC-04: "cross-tenant access attempts"). Every event goes to the log as a
 * warning and to the central (platform) audit log. Alerting on these events is wired in Prompts 38/39.
 */
final class SecurityEvents
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @param array<string, scalar|null> $context  Never credentials or personal data. */
    public function crossTenantDenied(string $what, array $context = []): void
    {
        Log::warning('security.cross_tenant_denied', ['what' => $what, ...$context]);

        try {
            $this->audit->record('security.cross_tenant_denied', AuditSubject::of('tenancy'), after: ['what' => $what, ...$context], domain: AuditDomain::Platform);
        } catch (Throwable $e) {
            // The refusal itself must never depend on the audit write; the log line above is the fallback.
            Log::error('security.audit_write_failed', ['action' => 'security.cross_tenant_denied', 'error' => $e::class]);
        }
    }
}
