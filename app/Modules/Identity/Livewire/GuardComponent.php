<?php

declare(strict_types=1);

namespace App\Modules\Identity\Livewire;

use App\Modules\Authorization\Livewire\AuthorizesComponent;
use App\Modules\Identity\Contracts\Identity;
use App\Modules\Identity\Login\LoginEvents;
use App\Modules\Identity\Login\SignOut;
use App\Modules\Identity\Mfa\SecondFactorThrottle;
use App\Modules\Identity\Sessions\AuthSession;
use App\Modules\Identity\Sessions\RequestSession;
use App\Modules\Identity\Support\AuthGuard;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Base of the identity screens that act for a signed-in user of one guard. The guard comes from the route and is
 * locked, so a Livewire update can never point the component at another guard (ADR 0009). Every action re-reads the
 * user from the guard: the route's persistent middleware (auth, tenant, session, device) has run again before it.
 * Since Prompt 07 the component is also authorized for its guard on mount and on every later request
 * (AuthorizesComponent): a signed-in identity of that guard, nothing else.
 */
abstract class GuardComponent extends Component
{
    use AuthorizesComponent;

    #[Locked]
    public string $guard = 'platform';

    protected function authorizeComponent(): bool
    {
        $user = auth($this->guard)->user();

        return $user instanceof Identity && $user->authGuard()->value === $this->guard;
    }

    protected function authGuard(): AuthGuard
    {
        return AuthGuard::from($this->guard);
    }

    protected function user(): Identity
    {
        $user = auth($this->guard)->user();

        return $user instanceof Identity ? $user : throw new AuthenticationException;
    }

    protected function state(): AuthSession
    {
        return AuthSession::for(RequestSession::of(request()));
    }

    /**
     * Runs a second-factor (or re-authentication) check under the per-account throttle (security review S-1).
     * Returns true when $check passed. While the account's second factor is locked nothing is checked at all; the
     * failure that reaches the limit signs the user out.
     *
     * @param  Closure(): bool  $check
     */
    protected function throttledCheck(Closure $check, string $errorField, string $errorMessage): bool
    {
        $user = $this->user();
        $throttle = app(SecondFactorThrottle::class);

        // Reserve the check atomically before verifying (security re-review R-1).
        if (! $throttle->reserve($user)) {
            $this->lockOut();

            return false;
        }

        if ($check()) {
            $throttle->clear($user);

            return true;
        }

        app(LoginEvents::class)->record($this->authGuard(), $user->identityId(), LoginEvents::MFA_FAILED, request());

        if ($throttle->fail($user)) {
            $this->lockOut();

            return false;
        }

        $this->addError($errorField, $errorMessage);

        return false;
    }

    /**
     * The second factor was passed: mark it and give the session a new ID, destroying the old one (security review
     * S-11). migrate(), not regenerate(): the CSRF token of the open page must stay valid for its next Livewire call.
     */
    protected function completeSecondFactor(): void
    {
        $this->state()->markMfaVerified($this->authGuard());
        RequestSession::of(request())->migrate(true);
    }

    /**
     * Goes back to the page the user wanted, but only to a path of this guard on this site (security review S-9):
     * the stored address may come from a Referer or Host header, so its host is never used.
     */
    protected function redirectToIntendedPath(): void
    {
        $intended = RequestSession::of(request())->pull('url.intended');
        $path = is_string($intended) ? parse_url($intended, PHP_URL_PATH) : null;
        $query = is_string($intended) ? parse_url($intended, PHP_URL_QUERY) : null;
        $prefix = '/'.$this->authGuard()->prefix();

        if (is_string($path) && ($path === $prefix || str_starts_with($path, $prefix.'/')) && ! str_contains($path, '//') && ! str_contains($path, '\\')) {
            $this->redirect(url($path).(is_string($query) && $query !== '' ? '?'.$query : ''));

            return;
        }

        $this->redirectRoute($this->authGuard()->homeRoute());
    }

    private function lockOut(): void
    {
        $guard = $this->authGuard();
        app(SignOut::class)->run(request(), $guard, 'mfa_locked', LoginEvents::MFA_FAILED);
        session()->flash('status', 'Too many wrong codes. For your security, two-step login for this account is paused for '.config('alt.auth.lockout.lock_minutes').' minutes. Try again later or ask your administrator.');
        $this->redirectRoute($guard->loginRoute());
    }
}
