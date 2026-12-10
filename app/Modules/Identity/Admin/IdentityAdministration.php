<?php

declare(strict_types=1);

namespace App\Modules\Identity\Admin;

use App\Modules\Authorization\Access\AdministrationContinuity;
use App\Modules\Authorization\Access\Permissions;
use App\Modules\Identity\Activation\AccountActivations;
use App\Modules\Identity\Contracts\Identity;
use App\Modules\Identity\Mfa\MfaRequirement;
use App\Modules\Identity\Mfa\SafeSend;
use App\Modules\Identity\Models\SchoolUser;
use App\Modules\Identity\Sessions\SessionTracker;
use App\Support\Audit\AuditActor;
use App\Support\Audit\AuditLogger;
use App\Support\Notifications\SecurityMessage;
use App\Support\Notifications\SecurityMessenger;
use App\Support\Notifications\SmsGateway;
use App\Support\Security\SecurityAlerts;
use Illuminate\Auth\Access\AuthorizationException;
use InvalidArgumentException;

/**
 * Administrator actions on identities (§18.5, §14.6.3, AUT-02, AC2): second-factor reset, account suspension and
 * reinstatement. Never self-service; each needs a reason, is audited in the domain of the account, ends the
 * account's sessions where access changes, and tells the user.
 *
 * Who may act (Q-073, answered 27 Nov 2026): a DIFFERENT administrator of the SAME domain (and the same school for
 * school accounts) who holds the identity.administer permission of that domain's catalog (Prompt 07, ADR 0010) AND
 * whose administration level is at least the target's (D6-2 "same or a higher level"). Nobody holds the permission
 * unless granted, so the rule fails closed. Routes add MFA, recent re-authentication and authz.permission.
 */
final class IdentityAdministration
{
    public function __construct(
        private readonly Permissions $permissions,
        private readonly SessionTracker $sessions,
        private readonly AuditLogger $audit,
        private readonly SecurityMessenger $messenger,
    ) {}

    public function adminLevel(Identity $user): ?int
    {
        $level = $user->roles()->max('admin_level');

        return $level === null ? null : (int) $level;
    }

    public function mayAdminister(Identity $actor, Identity $target): bool
    {
        if ($actor->identityId() === $target->identityId() && $actor::class === $target::class) {
            return false;
        }

        if ($actor->authGuard()->domain() !== $target->authGuard()->domain()
            || $actor->authGuard()->isCentral() !== $target->authGuard()->isCentral()
            || $actor->schoolTenantId() !== $target->schoolTenantId()) {
            return false;
        }

        if ($actor->isSuspended() || ! $this->permissions->has($actor, 'identity.administer')) {
            return false;
        }

        $level = $this->adminLevel($actor);

        return $level !== null && $level >= ($this->adminLevel($target) ?? 0);
    }

    /**
     * Removes every second factor and recovery code; the user must enrol again at the next sign-in. Returns false when
     * an MFA-required account has no channel for its activation link (security review S12-7): the caller tells the
     * administrator, because that person cannot set up two-step login again until a contact is added.
     */
    public function resetSecondFactor(Identity $actor, Identity $target, string $reason): bool
    {
        $this->authorise($actor, $target, $reason);

        $reset = function () use ($actor, $target, $reason): ?bool {
            $removed = $target->mfaFactors()->pluck('type')->all();
            $target->mfaFactors()->delete();
            $target->recoveryCodes()->delete();
            $this->sessions->endAll($target, 'mfa_reset');

            $this->audit->record('identity.mfa.reset', $target->auditSubject(), before: ['factors' => $removed], after: ['factors' => []],
                reason: $reason, domain: $target->authGuard()->auditDomain(), actor: AuditActor::fromUser($actor));
            // D6-5 (Prompt 12): an MFA-required account sets up again only from a single-use activation link sent to its
            // own email or phone, so whoever knows the password alone cannot register their own authenticator.
            if (app(MfaRequirement::class)->requiredFor($target)) {
                return app(AccountActivations::class)->issue($target, AccountActivations::FACTOR_RESET, AuditActor::fromUser($actor), deferred: true);
            }

            return null;
        };

        if ($target instanceof SchoolUser) {
            // S17-5: under the same lock as role removals and suspensions. A reset administrator counts again only after
            // opening the activation link; when no link can reach them, the reset must leave another activated
            // administrator, or the school would be locked out of its own roles and accounts.
            $continuity = app(AdministrationContinuity::class);
            $issued = $continuity->guarded(function () use ($continuity, $target, $reset) {
                if ($continuity->isAdministrator($target->identityId()) && ! app(AccountActivations::class)->canReach($target)) {
                    $continuity->requireAfterSecondFactorReset($target->identityId());
                }

                return $reset();
            });
        } else {
            $issued = $reset();
        }
        if ($issued !== null) {
            return $issued;
        }

        $this->notify($target, 'mfa_reset_notice', 'An administrator reset the two-step login on your AfroLandTech SMS account. You will be asked to set it up again the next time you sign in. If you did not ask for this, contact your administrator at once.');

        return true;
    }

    public function suspend(Identity $actor, Identity $target, string $reason): void
    {
        $this->authorise($actor, $target, $reason);

        if ($target instanceof SchoolUser) {
            // Q-147 (a), P15-F10: never the school's last administrator; suspending any administrator raises an alert.
            $continuity = app(AdministrationContinuity::class);
            $wasAdministrator = $continuity->isAdministrator($target->identityId());
            $continuity->guarded(function () use ($continuity, $target) {
                $continuity->requireAfterSuspension($target->identityId());
                $target->saveIdentityAttributes(['status' => 'suspended']);
            });

            if ($wasAdministrator) {
                app(SecurityAlerts::class)->raise('identity.administrator_suspended', ['domain' => 'school', 'school' => (string) $target->schoolTenantId()]);
            }
        } else {
            $target->saveIdentityAttributes(['status' => 'suspended']);
        }

        $this->sessions->endAll($target, 'suspended');
        $this->audit->record('identity.account.suspended', $target->auditSubject(), before: ['status' => 'active'], after: ['status' => 'suspended'],
            reason: $reason, domain: $target->authGuard()->auditDomain(), actor: AuditActor::fromUser($actor));
    }

    public function reinstate(Identity $actor, Identity $target, string $reason): void
    {
        $this->authorise($actor, $target, $reason);

        $target->saveIdentityAttributes(['status' => 'active']);
        $this->audit->record('identity.account.reinstated', $target->auditSubject(), before: ['status' => 'suspended'], after: ['status' => 'active'],
            reason: $reason, domain: $target->authGuard()->auditDomain(), actor: AuditActor::fromUser($actor));
    }

    private function authorise(Identity $actor, Identity $target, string $reason): void
    {
        if (! $this->mayAdminister($actor, $target)) {
            throw new AuthorizationException('Only another authorized administrator can do this.');
        }

        if (mb_strlen(trim($reason)) < 5) {
            throw new InvalidArgumentException('A reason is required.');
        }
    }

    private function notify(Identity $user, string $purpose, string $text): void
    {
        $channel = $user->emailAddress() !== null ? 'email' : ($user->phoneNumber() !== null && app(SmsGateway::class)->canDeliver() ? 'sms' : null);

        if ($channel !== null) {
            SafeSend::after($this->messenger, new SecurityMessage($channel, (string) ($channel === 'email' ? $user->emailAddress() : $user->phoneNumber()), $purpose, $text, 'Your two-step login was reset'));
        }
    }
}
