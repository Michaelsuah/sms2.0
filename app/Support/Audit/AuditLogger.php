<?php

declare(strict_types=1);

namespace App\Support\Audit;

use App\Support\Http\RequestContext;
use App\Support\Logging\Redactor;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Tenancy\TenantKey;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Writes append-only audit events (AUD-01, §18.1, §18.2, §18.5 "audit of sensitive reads", §24 auditability).
 *
 * - School-domain events go to the current school's audit table and fail closed when no school is resolved.
 * - Platform, governance and public events go to the central table. They may name a tenant they concern
 *   (for example audited support access, §18.1), which is stored as a reference only.
 * - before/after snapshots mask secrets and the encrypted §18.5 fields (config('alt.audit.redact_*')), but keep
 *   personal values so corrections show previous and new values (§18.5; ADR 0005 A7, Q-096).
 * - IP address and user agent are stored only as keyed hashes (no personal data in clear, SEC-10).
 */
final class AuditLogger
{
    /**
     * The request, current school and request ID are looked up at call time, never captured at construction, so a
     * long-running consumer (a loop over schools, a queue worker) never records a stale one.
     */
    public function __construct(
        private readonly Redactor $redactor,
        private readonly Container $container,
    ) {}

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    public function record(
        string $action,
        AuditSubject|Model|null $subject = null,
        array $before = [],
        array $after = [],
        ?string $reason = null,
        AuditDomain $domain = AuditDomain::Platform,
        ?TenantKey $tenant = null,
        ?AuditActor $actor = null,
        bool $sensitiveRead = false,
    ): AuditEvent|TenantAuditEvent {
        if (preg_match('/^[a-z0-9_]+(\.[a-z0-9_]+)+$/', $action) !== 1) {
            throw new LogicException('Audit actions are dotted lower-case names, for example "export.generated".');
        }

        $subject = $subject instanceof Model ? AuditSubject::fromModel($subject) : $subject;
        $actor ??= $this->currentActor();

        if ($domain->isTenant()) {
            $current = $this->container->make(CurrentTenant::class)->key();

            if ($current === null || ($tenant !== null && ! $tenant->equals($current))) {
                throw new LogicException('A school audit event needs the resolved school of this request.');
            }

            $tenant = $current;
            $event = new TenantAuditEvent;
        } else {
            $event = new AuditEvent;
        }

        $event->forceFill([
            'occurred_at' => Carbon::now('UTC'),
            'actor_type' => $actor->type,
            'actor_id' => $actor->id,
            'actor_display' => $actor->display,
            'domain' => $domain->value,
            'tenant_key' => $tenant?->value,
            'action' => $action,
            'subject_type' => $subject?->type,
            'subject_id' => $subject?->id,
            'before' => $before === [] ? null : $this->redactor->redact($before),
            'after' => $after === [] ? null : $this->redactor->redact($after),
            'reason' => $reason,
            'request_id' => $this->container->make(RequestContext::class)->requestId(),
            'ip_hash' => $this->keyedHash($this->request()?->ip()),
            'user_agent_hash' => $this->keyedHash($this->request()?->userAgent()),
            'sensitive_read' => $sensitiveRead,
        ])->save();

        return $event;
    }

    /**
     * A view, export or download of sensitive data (§18.5 "audit of sensitive reads", §17.4).
     */
    public function recordRead(
        string $action,
        AuditSubject|Model|null $subject = null,
        ?string $reason = null,
        AuditDomain $domain = AuditDomain::Platform,
        ?TenantKey $tenant = null,
        ?AuditActor $actor = null,
    ): AuditEvent|TenantAuditEvent {
        return $this->record($action, $subject, reason: $reason, domain: $domain, tenant: $tenant, actor: $actor, sensitiveRead: true);
    }

    private function currentActor(): AuditActor
    {
        $user = $this->container->make(AuthFactory::class)->guard()->user();

        if ($user !== null) {
            return AuditActor::fromUser($user);
        }

        // An unauthenticated HTTP request is "anonymous"; a console command, job or scheduler run is "system".
        return $this->request()?->route() !== null ? AuditActor::anonymous() : AuditActor::system();
    }

    private function request(): ?Request
    {
        return $this->container->bound('request') ? $this->container->make('request') : null;
    }

    private function keyedHash(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return hash_hmac('sha256', $value, (string) config('app.key'));
    }
}
