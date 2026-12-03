<?php

declare(strict_types=1);

namespace App\Modules\Authorization\Approvals;

use App\Modules\Authorization\Access\Permissions;
use App\Modules\Authorization\Catalog\PermissionCatalog;
use App\Modules\Authorization\Models\ApprovalDecision;
use App\Modules\Authorization\Models\ApprovalRequest;
use App\Modules\Authorization\Models\CentralApprovalDecision;
use App\Modules\Authorization\Models\CentralApprovalRequest;
use App\Modules\Identity\Contracts\Identity;
use App\Support\Audit\AuditActor;
use App\Support\Audit\AuditLogger;
use App\Support\Money\Money;
use App\Support\Security\SecurityAlerts;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use InvalidArgumentException;
use LogicException;

/**
 * The reusable maker-checker framework (D-60, §18.5, AUZ-06; security plan §5.1; ADR 0010 §7).
 *
 * - The requester can NEVER approve their own request ("the preparer can never be the approver", §10.6.4). An attempt
 *   is refused, audited and raised as a security event.
 * - The approver must be in the operation's domain, not suspended, and hold the approver permission AT APPROVAL TIME.
 * - The request is bound to a SHA-256 of the exact payload: approving or executing with any other payload is refused.
 * - required_approvals distinct approvers are needed (one approver per person; tenant deletion may require two).
 * - Requests expire (alt.authorization.approval_ttl_hours, IMPL-REC); an approval is used once (consume()).
 * - "Above a threshold": requiresApproval() — when no threshold is configured, EVERY case needs two people (fail closed).
 * - Every request, decision, refusal, cancellation and execution is audited in the operation's domain.
 * Module wiring of each of the ten operations is done by its owning prompt (ApprovalOperation::owningPrompt()).
 * Approver routes add identity.recent (Q-078) when the owning prompts build them.
 */
final class ApprovalService
{
    public function __construct(
        private readonly Permissions $permissions,
        private readonly AuditLogger $audit,
        private readonly SecurityAlerts $alerts,
    ) {}

    /** §18.5 "above a threshold": two people are needed unless a configured threshold is not exceeded. */
    public static function requiresApproval(?Money $amount, ?Money $threshold): bool
    {
        if ($threshold === null || $amount === null) {
            return true;
        }

        return $amount->compareTo($threshold) > 0;
    }

    /**
     * What an approval is bound to (security review S7-1): the operation, the subject and the exact payload, so an
     * approval can never be used for another operation or record with an identical payload.
     *
     * @param  array<string, mixed>  $payload
     */
    public static function envelopeHash(ApprovalOperation $operation, string $subjectType, string $subjectId, array $payload): string
    {
        return self::payloadHash(['operation' => $operation->value, 'subject_type' => $subjectType, 'subject_id' => $subjectId, 'payload' => $payload]);
    }

    /** @param array<string, mixed> $payload */
    public static function payloadHash(array $payload): string
    {
        return hash('sha256', (string) json_encode(self::canonical($payload), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /** @param array<string, mixed> $payload */
    public function open(
        Identity $requester,
        ApprovalOperation $operation,
        string $subjectType,
        string $subjectId,
        array $payload,
        string $reason,
        ?Money $amount = null,
        ?Money $threshold = null,
        ?int $requiredApprovals = null,
        ?string $approverPermission = null,
        ?int $ttlHours = null,
    ): ApprovalRequest|CentralApprovalRequest {
        $this->requireRequesterDomain($requester, $operation);
        $this->requireReason($reason);
        $requiredApprovals ??= $operation->minimumApprovals();

        if ($requester->isSuspended()) {
            throw new AuthorizationException('A suspended account cannot request approval.');
        }
        // The approver permission must exist in the operation's own catalog (code review S5).
        if ($approverPermission !== null && PermissionCatalog::find($operation->domain(), $approverPermission) === null) {
            throw new InvalidArgumentException('Unknown approver permission for this operation.');
        }
        if ($requiredApprovals < $operation->minimumApprovals() || $requiredApprovals > 5) {
            throw new InvalidArgumentException('This operation needs between '.$operation->minimumApprovals().' and 5 approvers.');
        }
        if ($amount !== null && $threshold !== null) {
            $amount->compareTo($threshold);
        }
        // An owning module may give its requests a longer wait (Prompt 14: a location may wait for a site check, ADR 0019
        // §3). Without it the framework default applies, unchanged.
        if ($ttlHours !== null && ($ttlHours < 1 || $ttlHours > 24 * 366)) {
            throw new InvalidArgumentException('A request waits between one hour and one year.');
        }

        $request = $this->newRequest($operation);
        $request->forceFill([
            'operation' => $operation, 'subject_type' => $subjectType, 'subject_id' => $subjectId,
            'payload_hash' => self::envelopeHash($operation, $subjectType, $subjectId, $payload), 'requester_type' => $requester->authGuard()->domain(),
            'requester_id' => $requester->identityId(), 'approver_permission' => $approverPermission ?? $operation->approverPermission(),
            'required_approvals' => $requiredApprovals, 'amount' => $amount?->amount(), 'currency' => $amount?->currency->code,
            'threshold' => $threshold?->amount(), 'status' => ApprovalStatus::Pending, 'reason' => $reason,
            'expires_at' => CarbonImmutable::now('UTC')->addHours($ttlHours ?? (int) config('alt.authorization.approval_ttl_hours')),
        ])->save();

        $this->record('approval.requested', $request, $requester, $reason, ['operation' => $operation->value, 'required_approvals' => $requiredApprovals]);

        return $request;
    }

    /** @param array<string, mixed> $payload the payload as the approver sees it now */
    public function approve(Identity $approver, ApprovalRequest|CentralApprovalRequest $request, array $payload, string $reason): ApprovalRequest|CentralApprovalRequest
    {
        return $this->decide($approver, $request, 'approved', $reason, $payload);
    }

    public function reject(Identity $approver, ApprovalRequest|CentralApprovalRequest $request, string $reason): ApprovalRequest|CentralApprovalRequest
    {
        return $this->decide($approver, $request, 'rejected', $reason, null);
    }

    public function cancel(Identity $requester, ApprovalRequest|CentralApprovalRequest $request, string $reason): void
    {
        $this->requireReason($reason);

        if (! $this->isRequester($requester, $request)) {
            throw new AuthorizationException('Only the requester can cancel a request.');
        }

        $this->transaction($request, function ($locked) use ($requester, $reason) {
            if ($locked->status !== ApprovalStatus::Pending) {
                throw new LogicException('Only a pending request can be cancelled.');
            }
            $locked->forceFill(['status' => ApprovalStatus::Cancelled, 'decided_at' => CarbonImmutable::now('UTC')])->save();
            $this->record('approval.cancelled', $locked, $requester, $reason);
        });
    }

    /**
     * Marks an approved request as executed, once, for exactly the approved payload. Owning modules call this inside
     * the transaction that performs the operation; a second call, another payload or an unapproved request is refused.
     *
     * @param  array<string, mixed>  $payload
     */
    public function consume(Identity $executor, ApprovalRequest|CentralApprovalRequest $request, ApprovalOperation $operation, string $subjectType, string $subjectId, array $payload): void
    {
        $this->requireDomain($executor, $operation);

        if ($executor->isSuspended()) {
            throw new AuthorizationException('A suspended account cannot execute an approved operation.');
        }

        $this->transaction($request, function ($locked) use ($executor, $operation, $subjectType, $subjectId, $payload) {
            if ($locked->operation !== $operation || $locked->subject_type !== $subjectType || $locked->subject_id !== $subjectId) {
                throw new LogicException('This approval is for another operation or record.');
            }
            if ($locked->status !== ApprovalStatus::Approved || $locked->executed_at !== null) {
                throw new LogicException('This operation has no unused approval.');
            }
            // An approval is used soon after it is given, or not at all (code review S4).
            $window = (int) config('alt.authorization.approval_execute_within_hours');
            if ($locked->getAttribute('decided_at') === null || $locked->getAttribute('decided_at')->addHours($window)->isPast()) {
                throw new LogicException('This approval is too old to use; request it again.');
            }
            if (! hash_equals($locked->payload_hash, self::envelopeHash($operation, $subjectType, $subjectId, $payload))) {
                throw new LogicException('The operation differs from what was approved.');
            }

            $locked->forceFill(['executed_at' => CarbonImmutable::now('UTC')])->save();
            $this->record('approval.executed', $locked, $executor, null);
        });
    }

    /** @param array<string, mixed>|null $payload */
    private function decide(Identity $approver, ApprovalRequest|CentralApprovalRequest $request, string $decision, string $reason, ?array $payload): ApprovalRequest|CentralApprovalRequest
    {
        $this->requireReason($reason);

        if ($this->isRequester($approver, $request)) {
            $this->record('approval.self_approval_refused', $request, $approver, $reason);
            $this->alerts->raise('security.self_approval_attempt', ['operation' => $request->operation->value, 'domain' => $approver->authGuard()->domain()]);

            throw new AuthorizationException('You cannot approve your own request.');
        }

        $this->requireDomain($approver, $request->operation);

        if ($approver->isSuspended() || ! $this->permissions->has($approver, $request->approver_permission)) {
            throw new AuthorizationException('You are not permitted to decide this request.');
        }

        // An expired request is marked expired in its own transaction, so the refusal below does not roll it back.
        $this->transaction($request, function ($locked) use ($approver) {
            if ($locked->status === ApprovalStatus::Pending && $locked->expires_at->isPast()) {
                $locked->forceFill(['status' => ApprovalStatus::Expired])->save();
                $this->record('approval.expired', $locked, $approver, null);
            }
        });

        return $this->transaction($request, function ($locked) use ($approver, $decision, $reason, $payload) {
            if ($locked->status !== ApprovalStatus::Pending) {
                throw new LogicException('This request is no longer pending.');
            }
            if ($payload !== null && ! hash_equals($locked->payload_hash, self::envelopeHash($locked->operation, $locked->subject_type, $locked->subject_id, $payload))) {
                throw new LogicException('The request changed after it was made; it must be requested again.');
            }
            if ($locked->decisions()->where('approver_id', $approver->identityId())->exists()) {
                throw new LogicException('You have already decided this request.');
            }

            $row = $locked instanceof CentralApprovalRequest ? new CentralApprovalDecision : new ApprovalDecision;
            $row->forceFill(['approval_request_id' => $locked->id, 'approver_id' => $approver->identityId(), 'decision' => $decision,
                'reason' => $reason, 'decided_at' => CarbonImmutable::now('UTC')])->save();

            $approvals = $locked->decisions()->where('decision', 'approved')->count();
            $status = $decision === 'rejected' ? ApprovalStatus::Rejected
                : ($approvals >= $locked->required_approvals ? ApprovalStatus::Approved : ApprovalStatus::Pending);

            if ($status !== ApprovalStatus::Pending) {
                $locked->forceFill(['status' => $status, 'decided_at' => CarbonImmutable::now('UTC')])->save();
            }

            $this->record('approval.'.$decision, $locked, $approver, $reason, ['approvals' => $approvals, 'status' => $status->value]);

            return $locked;
        });
    }

    private function isRequester(Identity $user, ApprovalRequest|CentralApprovalRequest $request): bool
    {
        return $request->getAttribute('requester_type') === $user->authGuard()->domain() && hash_equals($request->requester_id, $user->identityId());
    }

    private function requireDomain(Identity $user, ApprovalOperation $operation): void
    {
        if (Permissions::domainOf($user) !== $operation->domain()) {
            throw new AuthorizationException('This operation belongs to another authorization domain.');
        }
    }

    /** The maker may come from another domain only where the operation says so (ApprovalOperation::requesterDomains). */
    private function requireRequesterDomain(Identity $user, ApprovalOperation $operation): void
    {
        if (! in_array(Permissions::domainOf($user), $operation->requesterDomains(), true)) {
            throw new AuthorizationException('This operation belongs to another authorization domain.');
        }
    }

    private function requireReason(string $reason): void
    {
        if (mb_strlen(trim($reason)) < 5) {
            throw new InvalidArgumentException('A reason is required.');
        }
    }

    private function newRequest(ApprovalOperation $operation): ApprovalRequest|CentralApprovalRequest
    {
        return $operation->domain()->isTenant() ? new ApprovalRequest : new CentralApprovalRequest;
    }

    /**
     * @template T
     *
     * @param  \Closure(ApprovalRequest|CentralApprovalRequest): T  $work
     * @return T
     */
    private function transaction(ApprovalRequest|CentralApprovalRequest $request, \Closure $work): mixed
    {
        return $request->getConnection()->transaction(function () use ($request, $work) {
            $locked = $request::query()->whereKey($request->getKey())->lockForUpdate()->firstOrFail();
            $result = $work($locked);
            $request->setRawAttributes($locked->getAttributes(), true);

            return $result;
        });
    }

    /** @param array<string, mixed> $after */
    private function record(string $action, ApprovalRequest|CentralApprovalRequest $request, Identity $actor, ?string $reason, array $after = []): void
    {
        $this->audit->record($action, $request, after: $after, reason: $reason, domain: $request->operation->domain(), actor: AuditActor::fromUser($actor));
    }

    private static function canonical(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (! array_is_list($value)) {
            ksort($value);
        }

        return array_map(self::canonical(...), $value);
    }
}
