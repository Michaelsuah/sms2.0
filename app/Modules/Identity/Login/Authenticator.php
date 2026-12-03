<?php

declare(strict_types=1);

namespace App\Modules\Identity\Login;

use App\Modules\Identity\Auth\SchoolIdentifier;
use App\Modules\Identity\Contracts\Identity;
use App\Modules\Identity\Devices\DeviceInfo;
use App\Modules\Identity\Models\CentralUser;
use App\Modules\Identity\Support\AuthGuard;
use App\Modules\Identity\Support\SchoolScope;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Http\Request;

/**
 * Password sign-in for the three login pages (AUT-01, §18.3, §18.5, Q-074, ADR 0009).
 *
 * - Platform and governance: email + password against central_users of that domain only.
 * - School: school code + username/email (or parent phone, when enabled) + password, looked up only inside the
 *   school named by the code. A user of school A therefore never authenticates with school B's code (AC5).
 * - One generic message for unknown school code, unknown account and wrong password, with a hash check on every
 *   path so timing does not differ (no enumeration). Suspension and device status are told only after the
 *   password is proven.
 * - Throttled per typed account and per IP (LoginThrottle); every outcome is a login event.
 */
final class Authenticator
{
    public const GENERIC_FAILURE = 'The details you entered do not match our records. Check them and try again.';

    private ?string $dummyHash = null;

    public function __construct(
        private readonly Hasher $hasher,
        private readonly LoginThrottle $throttle,
        private readonly LoginEvents $events,
        private readonly SchoolScope $schools,
        private readonly SignIn $signIn,
    ) {}

    /** @param AuthGuard $side Platform, Governance or School (the school page serves staff, students and parents). */
    public function attempt(AuthGuard $side, ?string $schoolCode, string $identifier, #[\SensitiveParameter] string $password, ?DeviceInfo $device, Request $request): LoginResult
    {
        $accountKey = $side->value.'|'.strtoupper(trim((string) $schoolCode)).'|'.trim($identifier);

        if ($device === null) {
            return LoginResult::failure('Your browser did not send its device details. Refresh the page and try again.');
        }

        // Reserve the attempt atomically BEFORE the password is checked (security review S-2).
        $wait = $this->throttle->reserve($accountKey, $request->ip(), $side->domain());

        if ($wait > 0) {
            $this->events->record($side, null, LoginEvents::THROTTLED, $request, $device->installationId);

            return LoginResult::failure($this->waitMessage($wait));
        }

        if ($side->isCentral()) {
            $user = CentralUser::query()->where('domain', $side->value)->where('email', mb_strtolower(trim($identifier)))->first();

            return $this->complete($side, $user, $password, $accountKey, $device, $request);
        }

        $tenant = $this->schools->tenantForCode((string) $schoolCode, $side);

        if ($tenant === null) {
            return $this->complete($side, null, $password, $accountKey, $device, $request);
        }

        return $this->schools->run($tenant, fn () => $this->complete($side, SchoolIdentifier::find(null, $identifier), $password, $accountKey, $device, $request))
            ?? $this->complete($side, null, $password, $accountKey, $device, $request);
    }

    private function complete(AuthGuard $side, ?Identity $user, #[\SensitiveParameter] string $password, string $accountKey, DeviceInfo $device, Request $request): LoginResult
    {
        $valid = $this->hasher->check($password, $user?->getAuthPassword() ?? $this->dummyHash());

        if ($user === null || ! $valid) {
            $locked = $this->throttle->fail($accountKey, $request->ip(), $side->domain());
            $this->events->record($user?->authGuard() ?? $side, $user?->identityId(), $locked ? LoginEvents::LOCKED : LoginEvents::FAILED, $request, $device->installationId);

            return LoginResult::failure(self::GENERIC_FAILURE);
        }

        $guard = $user->authGuard();
        // The password is proven: release the reservation, whatever is refused below.
        $this->throttle->succeed($accountKey, $request->ip());

        if ($user->isSuspended()) {
            $this->events->record($guard, $user->identityId(), LoginEvents::SUSPENDED, $request, $device->installationId);

            return LoginResult::failure('Your account is suspended. Contact your administrator.');
        }

        if (($refusal = $this->signIn->deviceRefusal($user, $device)) !== null) {
            $this->events->record($guard, $user->identityId(), LoginEvents::DEVICE_REFUSED, $request, $device->installationId);

            return $refusal;
        }

        return $this->signIn->start($user, $device, $request);
    }

    private function waitMessage(int $seconds): string
    {
        return $seconds >= 60
            ? 'Too many unsuccessful attempts. For your security, wait '.(int) ceil($seconds / 60).' minutes before trying again.'
            : "Please wait {$seconds} seconds before trying again.";
    }

    private function dummyHash(): string
    {
        return $this->dummyHash ??= $this->hasher->make('alt-identity-timing-equaliser');
    }
}
