<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Modules\Authorization\Menus\DomainMenu;
use App\Modules\Identity\Admin\DomainSwitch;
use App\Modules\Identity\Admin\IdentityAdministration;
use App\Modules\Identity\Contracts\Identity;
use App\Modules\Identity\Login\SignOut;
use App\Modules\Identity\Mfa\MfaRequirement;
use App\Modules\Identity\Models\CentralUser;
use App\Modules\Identity\Models\GovernanceIdentityLink;
use App\Modules\Identity\Models\SchoolUser;
use App\Modules\Identity\Sessions\AuthSession;
use App\Modules\Identity\Sessions\RequestSession;
use App\Modules\Identity\Sessions\SessionTracker;
use App\Modules\Identity\Support\AuthGuard;
use App\Support\Audit\AuditLogger;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Signed-in pages and actions shared by every guard (ADR 0009): a provisional home page with the domain menu (Prompt 07;
 * dashboards come with Prompts 09/12), sign-out, the session list with "sign out other sessions" (AUT-03), administrator actions on
 * other accounts (AC2) and the Principal's domain switch (§16.3). Authorization is in the routes' middleware
 * (auth, tenant, session, device, MFA, recent re-authentication) and in IdentityAdministration.
 */
final class AccountController
{
    public function home(Request $request, string $guard, MfaRequirement $mfa, DomainMenu $menu): View
    {
        $guard = AuthGuard::from($guard);
        $user = $this->user($guard);

        return view('identity::home', [
            'guard' => $guard,
            'user' => $user,
            'menu' => $menu->for($guard, $user),
            'offerMfa' => ! $mfa->hasConfirmedFactor($user),
            'switchTo' => $this->switchTarget($guard, $user),
        ]);
    }

    public function logout(Request $request, string $guard, SignOut $signOut): RedirectResponse
    {
        $guard = AuthGuard::from($guard);
        $signOut->run($request, $guard, 'logout');

        return redirect()->route($guard->loginRoute())->with('status', 'You have signed out.');
    }

    public function sessions(Request $request, string $guard, SessionTracker $sessions): View
    {
        $guard = AuthGuard::from($guard);
        $user = $this->user($guard);

        return view('identity::sessions', [
            'guard' => $guard,
            'sessions' => $sessions->open($user),
            'current' => AuthSession::for(RequestSession::of($request))->get($guard, 'session_ref'),
        ]);
    }

    public function logoutOthers(Request $request, string $guard, SessionTracker $sessions, AuditLogger $audit): RedirectResponse
    {
        $guard = AuthGuard::from($guard);
        $user = $this->user($guard);
        $current = AuthSession::for(RequestSession::of($request))->get($guard, 'session_ref');
        $ended = $sessions->endOthers($user, is_string($current) ? $current : null, 'signed_out_by_user');
        $audit->record('identity.sessions.others_signed_out', $user->auditSubject(), after: ['ended' => $ended], domain: $guard->auditDomain());

        return redirect()->route($guard->route('sessions'))->with('status', $ended === 1 ? '1 other session was signed out.' : "{$ended} other sessions were signed out.");
    }

    /** Route parameters arrive by position: {user}, {action}, then the route's guard default. */
    public function administer(Request $request, string $user, string $action, string $guard, IdentityAdministration $admin): RedirectResponse
    {
        $guard = AuthGuard::from($guard);
        $actor = $this->user($guard);
        $reason = (string) $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']])['reason'];
        $target = $guard->isCentral()
            ? CentralUser::query()->where('domain', $guard->value)->findOrFail($user)
            : SchoolUser::query()->findOrFail($user);

        match ($action) {
            'mfa-reset' => $admin->resetSecondFactor($actor, $target, $reason),
            'suspend' => $admin->suspend($actor, $target, $reason),
            'reinstate' => $admin->reinstate($actor, $target, $reason),
            default => abort(404),
        };

        return back()->with('status', 'Done. The change has been recorded in the audit log.');
    }

    public function switchDomain(Request $request, string $guard, DomainSwitch $switch): RedirectResponse
    {
        $guard = AuthGuard::from($guard);
        $user = $this->user($guard);

        $result = match (true) {
            $guard === AuthGuard::School && $user instanceof SchoolUser => $switch->toGovernance($request, $user),
            $guard === AuthGuard::Governance && $user instanceof CentralUser => $switch->toSchool($request, $user),
            default => abort(404),
        };

        if (! $result->ok) {
            return back()->with('status', (string) $result->message);
        }

        return redirect()->to((string) $result->redirectTo);
    }

    private function switchTarget(AuthGuard $guard, Identity $user): ?string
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

    private function user(AuthGuard $guard): Identity
    {
        $user = auth($guard->value)->user();

        return $user instanceof Identity ? $user : throw new AuthenticationException;
    }
}
