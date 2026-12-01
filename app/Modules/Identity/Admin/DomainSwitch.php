<?php

declare(strict_types=1);

namespace App\Modules\Identity\Admin;

use App\Modules\Authorization\Access\Permissions;
use App\Modules\Identity\Contracts\Identity;
use App\Modules\Identity\Devices\DeviceInfo;
use App\Modules\Identity\Login\LoginEvents;
use App\Modules\Identity\Login\LoginResult;
use App\Modules\Identity\Login\SignIn;
use App\Modules\Identity\Models\CentralUser;
use App\Modules\Identity\Models\Device;
use App\Modules\Identity\Models\GovernanceIdentityLink;
use App\Modules\Identity\Models\SchoolUser;
use App\Modules\Identity\Sessions\AuthSession;
use App\Modules\Identity\Sessions\RequestSession;
use App\Modules\Identity\Sessions\SessionTracker;
use App\Modules\Identity\Support\AuthGuard;
use App\Modules\Identity\Support\SchoolScope;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\Audit\AuditActor;
use App\Support\Audit\AuditDomain;
use App\Support\Audit\AuditLogger;
use App\Support\Audit\AuditSubject;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Http\Request;

/**
 * The Principal's dual role (§16.3, Q-074): a school account linked to a central governance identity by a VERIFIED
 * link record. A link is requested by one platform administrator and verified by a different one (maker-checker).
 *
 * Switching domain is explicit (the user presses "Switch to ...") and audited in both the school and the central
 * audit log. It needs a fully signed-in, recently confirmed session in the current domain, and the destination
 * identity must still pass its own second factor (D-61): the switch only replaces the password step.
 * Link management needs the platform permission governance.links_manage (Prompt 07, ADR 0010).
 */
final class DomainSwitch
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly SignIn $signIn,
        private readonly SchoolScope $schools,
        private readonly LoginEvents $events,
        private readonly SessionTracker $sessions,
        private readonly AuthFactory $auth,
        private readonly Permissions $permissions,
    ) {}

    public function requestLink(CentralUser $requester, CentralUser $governanceUser, Tenant $tenant, string $schoolUserRef): GovernanceIdentityLink
    {
        $this->requirePlatformAdmin($requester);

        if ($governanceUser->domain !== 'governance') {
            throw new \InvalidArgumentException('Only a governance identity can be linked to a school account.');
        }

        $link = GovernanceIdentityLink::query()->updateOrCreate(
            ['central_user_id' => $governanceUser->id, 'tenant_id' => $tenant->id],
            ['school_user_ref' => $schoolUserRef, 'status' => GovernanceIdentityLink::PENDING, 'requested_by' => $requester->id,
                'verified_by' => null, 'verified_at' => null, 'revoked_at' => null],
        );
        $this->audit->record('identity.governance_link.requested', $link, domain: AuditDomain::Platform, tenant: $tenant->tenantKey(), actor: AuditActor::fromUser($requester));

        return $link;
    }

    public function verifyLink(CentralUser $verifier, GovernanceIdentityLink $link, string $reason): void
    {
        $this->requirePlatformAdmin($verifier);

        if ($link->status !== GovernanceIdentityLink::PENDING) {
            throw new \LogicException('Only a pending link can be verified; a revoked link must be requested again.');
        }

        if ($verifier->id === $link->requested_by) {
            throw new AuthorizationException('The person who requested the link cannot verify it.');
        }

        $link->forceFill(['status' => GovernanceIdentityLink::VERIFIED, 'verified_by' => $verifier->id, 'verified_at' => CarbonImmutable::now('UTC'), 'reason' => $reason])->save();
        $tenant = Tenant::query()->findOrFail($link->tenant_id);
        $this->audit->record('identity.governance_link.verified', $link, reason: $reason, domain: AuditDomain::Platform, tenant: $tenant->tenantKey(), actor: AuditActor::fromUser($verifier));
    }

    /**
     * Which domain this identity may switch to now ('governance' or 'school'), or null (§16.3). Only a currently
     * verified link counts. Used to offer the switch; the switch itself checks again (toGovernance / toSchool).
     */
    public function availableTarget(AuthGuard $guard, Identity $user): ?string
    {
        return match (true) {
            $guard === AuthGuard::School && $user instanceof SchoolUser => GovernanceIdentityLink::query()
                ->where('tenant_id', $user->tenantId())->where('school_user_ref', $user->opaqueRef())
                ->where('status', GovernanceIdentityLink::VERIFIED)->exists() ? 'governance' : null,
            $guard === AuthGuard::Governance => GovernanceIdentityLink::query()
                ->where('central_user_id', $user->identityId())->where('status', GovernanceIdentityLink::VERIFIED)->exists() ? 'school' : null,
            default => null,
        };
    }

    /** School (Principal) → governance. Runs inside the Principal's school. */
    public function toGovernance(Request $request, SchoolUser $principal): LoginResult
    {
        $this->requireReady($request, AuthGuard::School);
        $link = GovernanceIdentityLink::query()
            ->where('tenant_id', $principal->tenantId())
            ->where('school_user_ref', $principal->opaqueRef())
            ->where('status', GovernanceIdentityLink::VERIFIED)
            ->first();
        $governance = $link === null ? null : CentralUser::query()->find($link->central_user_id);

        if ($link === null || $governance === null || $governance->domain !== 'governance' || $governance->isSuspended()) {
            throw new AuthorizationException('Your account is not linked to a governance account.');
        }

        $device = $this->currentDevice($request, AuthGuard::School);

        if (($refusal = $this->signIn->deviceRefusal($governance, $device)) !== null) {
            return $refusal;
        }
        $tenant = Tenant::query()->findOrFail($link->tenant_id);
        $this->audit->record('identity.domain_switch', AuditSubject::of('governance_identity_link', $link->id), after: ['to' => 'governance'],
            domain: AuditDomain::School, actor: AuditActor::fromUser($principal));
        $this->audit->record('identity.domain_switch', AuditSubject::of('governance_identity_link', $link->id), after: ['from' => 'school', 'to' => 'governance'],
            domain: AuditDomain::Governance, tenant: $tenant->tenantKey(), actor: AuditActor::fromUser($governance));
        $this->events->record(AuthGuard::School, $principal->identityId(), LoginEvents::DOMAIN_SWITCHED, $request, $device->installationId);
        $this->endSource($request, AuthGuard::School, $principal);

        return $this->signIn->start($governance, $device, $request);
    }

    /** Governance → the linked school account. */
    public function toSchool(Request $request, CentralUser $governance): LoginResult
    {
        $this->requireReady($request, AuthGuard::Governance);
        $link = GovernanceIdentityLink::query()->where('central_user_id', $governance->id)->where('status', GovernanceIdentityLink::VERIFIED)->first();
        $tenant = $link === null ? null : Tenant::query()->find($link->tenant_id);

        if ($link === null || $tenant === null) {
            throw new AuthorizationException('Your account is not linked to a school account.');
        }

        $device = $this->currentDevice($request, AuthGuard::Governance);

        $result = $this->schools->run($tenant, function () use ($request, $link, $governance, $device, $tenant) {
            $principal = SchoolUser::query()->where('opaque_ref', $link->school_user_ref)->where('user_type', 'staff')->first();

            if ($principal === null || $principal->isSuspended()) {
                return null;
            }

            if (($refusal = $this->signIn->deviceRefusal($principal, $device)) !== null) {
                return $refusal;
            }

            $this->audit->record('identity.domain_switch', AuditSubject::of('governance_identity_link', $link->id), after: ['from' => 'governance', 'to' => 'school'],
                domain: AuditDomain::Governance, tenant: $tenant->tenantKey(), actor: AuditActor::fromUser($governance));
            $this->audit->record('identity.domain_switch', AuditSubject::of('governance_identity_link', $link->id), after: ['to' => 'school'],
                domain: AuditDomain::School, actor: AuditActor::fromUser($principal));

            $this->events->record(AuthGuard::Governance, $governance->identityId(), LoginEvents::DOMAIN_SWITCHED, $request, $device->installationId);

            $this->endSource($request, AuthGuard::Governance, $governance);

            return $this->signIn->start($principal, $device, $request);
        });

        return $result ?? throw new AuthorizationException('The linked school account is not available.');
    }

    /**
     * Signs the source identity out (architecture review A-5): after a switch only the destination identity is
     * signed in, so every later move between domains is again an explicit, audited switch (§16.3).
     */
    private function endSource(Request $request, AuthGuard $from, Identity $user): void
    {
        $state = AuthSession::for(RequestSession::of($request));
        $ref = $state->get($from, 'session_ref');
        $tracked = $this->sessions->find($user, is_string($ref) ? $ref : null);

        if ($tracked !== null) {
            $this->sessions->end($tracked, 'domain_switch');
        }

        $this->auth->guard($from->value)->logout();
        $state->forget($from);
    }

    private function requireReady(Request $request, AuthGuard $from): void
    {
        $state = AuthSession::for(RequestSession::of($request));

        if (! $state->mfaVerified($from) || ! $state->recentlyConfirmed($from)) {
            throw new AuthorizationException('Confirm it is you before switching.');
        }
    }

    private function currentDevice(Request $request, AuthGuard $guard): DeviceInfo
    {
        $id = AuthSession::for(RequestSession::of($request))->get($guard, 'device_id');
        $device = is_string($id) ? Device::query()->find($id) : null;
        $info = $device === null ? null : DeviceInfo::from($device->installation_id, $device->getAttribute('mode'), $device->getAttribute('app_version'), $request->userAgent());

        return $info ?? throw new AuthorizationException('Sign in again to continue.');
    }

    private function requirePlatformAdmin(CentralUser $user): void
    {
        if ($user->domain !== 'platform' || $user->isSuspended() || ! $this->permissions->has($user, 'governance.links_manage')) {
            throw new AuthorizationException('Only an authorized platform user can manage governance links.');
        }
    }
}
