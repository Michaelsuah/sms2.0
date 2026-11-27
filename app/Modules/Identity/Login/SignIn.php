<?php

declare(strict_types=1);

namespace App\Modules\Identity\Login;

use App\Modules\Identity\Contracts\Identity;
use App\Modules\Identity\Devices\DeviceInfo;
use App\Modules\Identity\Devices\DeviceRegistry;
use App\Modules\Identity\Mfa\MfaRequirement;
use App\Modules\Identity\Models\DeviceStatus;
use App\Modules\Identity\Sessions\AuthSession;
use App\Modules\Identity\Sessions\RequestSession;
use App\Modules\Identity\Sessions\SessionTracker;
use App\Modules\Tenancy\Http\Middleware\ResolveTenant;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Http\Request;

/**
 * Establishes a signed-in session for an identity whose password (or verified domain link) has been accepted
 * (ADR 0009). Runs inside the user's school for school identities.
 *
 *  1. Refuses a Blocked or Revoked installation of this user (§14.6.3), after the password check only.
 *  2. Registers or touches the device (§14.6.1).
 *  3. Starts the session-list row and the per-guard session state; binds a school session to its school (TEN-03).
 *  4. Returns where to go next: the second-factor challenge, MFA enrolment (D-61), or the home page.
 */
final class SignIn
{
    public function __construct(
        private readonly AuthFactory $auth,
        private readonly DeviceRegistry $devices,
        private readonly SessionTracker $sessions,
        private readonly MfaRequirement $mfa,
        private readonly LoginEvents $events,
    ) {}

    public function deviceRefusal(Identity $user, DeviceInfo $device): ?LoginResult
    {
        $status = $this->devices->find($user, $device->installationId)?->status;

        return match ($status) {
            DeviceStatus::Blocked => LoginResult::failure('This device has been blocked from signing in to your account. Contact your administrator.'),
            DeviceStatus::Revoked => LoginResult::failure('This device was removed from your account. Refresh the page to set it up again, then sign in.', resetDevice: true),
            default => null,
        };
    }

    public function start(Identity $user, DeviceInfo $device, Request $request): LoginResult
    {
        $guard = $user->authGuard();
        $registered = $this->devices->register($user, $device);
        $privileged = $this->mfa->requiredFor($user);
        $absolute = (int) config($privileged ? 'alt.auth.session.privileged_absolute_minutes' : 'alt.auth.session.absolute_minutes');
        $tracked = $this->sessions->start($user, $request, $registered->id, CarbonImmutable::now('UTC')->addMinutes($absolute));

        $session = RequestSession::of($request);
        $bound = $session->get(ResolveTenant::SESSION_KEY);

        // A browser that holds a session of another school starts over: nothing of school A (other guards, MFA
        // state, school binding) survives into a session for school B (TEN-03, AC5).
        if ($user->schoolTenantId() !== null && $bound !== null && $bound !== $user->schoolTenantId()) {
            $session->invalidate();
        } else {
            $session->regenerate();
        }

        if ($user->schoolTenantId() !== null) {
            $session->put(ResolveTenant::SESSION_KEY, $user->schoolTenantId());
        }

        $this->auth->guard($guard->value)->login($user);
        AuthSession::for($session)->begin($guard, [
            'privileged' => $privileged,
            'session_ref' => (string) $tracked->getKey(),
            'device_id' => $registered->id,
        ]);

        if ($this->mfa->hasConfirmedFactor($user)) {
            $this->events->record($guard, $user->identityId(), LoginEvents::PASSWORD_ACCEPTED, $request, $device->installationId);

            return LoginResult::success(route($guard->route('mfa.challenge')));
        }

        if ($privileged) {
            $this->events->record($guard, $user->identityId(), LoginEvents::PASSWORD_ACCEPTED, $request, $device->installationId);

            return LoginResult::success(route($guard->route('mfa.enrol')));
        }

        $this->events->record($guard, $user->identityId(), LoginEvents::SUCCEEDED, $request, $device->installationId);

        return LoginResult::success(route($guard->homeRoute()));
    }
}
