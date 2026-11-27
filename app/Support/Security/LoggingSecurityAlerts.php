<?php

declare(strict_types=1);

namespace App\Support\Security;

use App\Support\Audit\AuditDomain;
use App\Support\Audit\AuditLogger;
use App\Support\Audit\AuditSubject;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Interim SecurityAlerts until Prompt 38: a warning log line plus a central (platform) audit event that the
 * monitoring of Prompts 38/39 alerts on. Raising an alert never fails the request that raised it.
 */
final class LoggingSecurityAlerts implements SecurityAlerts
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function raise(string $type, array $context = []): void
    {
        Log::warning('security.alert', ['type' => $type, ...$context]);

        try {
            $this->audit->record('security.'.$type, AuditSubject::of('security'), after: $context, domain: AuditDomain::Platform);
        } catch (Throwable $e) {
            Log::error('security.audit_write_failed', ['action' => 'security.'.$type, 'error' => $e::class]);
        }
    }
}
