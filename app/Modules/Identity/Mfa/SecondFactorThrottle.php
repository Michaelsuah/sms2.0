<?php

declare(strict_types=1);

namespace App\Modules\Identity\Mfa;

use App\Modules\Identity\Contracts\Identity;
use App\Modules\Identity\Support\Keyed;
use App\Support\Security\SecurityAlerts;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Repository as Cache;

/**
 * Wrong second-factor codes per ACCOUNT (security review S-1). The count is kept in the cache, not in the session,
 * so signing in again does not reset it, and it is incremented atomically, so parallel requests cannot race it.
 * At `alt.auth.mfa.max_attempts` wrong codes (TOTP, SMS, recovery or re-authentication) within the window, the
 * account's second factor is locked for `alt.auth.lockout.lock_minutes`: every code, even a correct one, is refused,
 * a pending SMS code is discarded and one `security.mfa_lockout` alert is raised.
 */
final class SecondFactorThrottle
{
    public function __construct(private readonly Cache $cache, private readonly SecurityAlerts $alerts) {}

    /** Seconds the account's second factor stays locked, or 0. */
    public function lockedFor(Identity $user): int
    {
        return max(0, (int) $this->cache->get($this->key($user).':lock', 0) - CarbonImmutable::now('UTC')->getTimestamp());
    }

    /**
     * Reserves one code check, atomically, BEFORE the code is verified (security re-review R-1): parallel requests
     * can never check more than `max_attempts` codes per lock period. Returns false when the factor is locked.
     */
    public function reserve(Identity $user): bool
    {
        if ($this->lockedFor($user) > 0) {
            return false;
        }

        $key = $this->key($user);
        $this->cache->add($key.':count', 0, max(60 * (int) config('alt.auth.lockout.lock_minutes'), 60 * (int) config('alt.auth.lockout.window_minutes')));

        if ((int) $this->cache->increment($key.':count') > (int) config('alt.auth.mfa.max_attempts')) {
            $this->lock($user);

            return false;
        }

        return true;
    }

    /** The reserved check failed; returns true when the second factor is (now) locked. */
    public function fail(Identity $user): bool
    {
        if ((int) $this->cache->get($this->key($user).':count', 0) < (int) config('alt.auth.mfa.max_attempts')) {
            return false;
        }

        $this->lock($user);

        return true;
    }

    private function lock(Identity $user): void
    {
        $key = $this->key($user);
        $lockSeconds = 60 * (int) config('alt.auth.lockout.lock_minutes');

        // add() is atomic: only the request that sets the lock clears the SMS code and raises the alert.
        if ($this->cache->add($key.':lock', CarbonImmutable::now('UTC')->getTimestamp() + $lockSeconds, $lockSeconds)) {
            $failures = (int) $this->cache->get($key.':count', 0);
            $this->cache->forget($key.':count');
            $user->mfaFactors()->where('type', 'sms')->update(['pending_code_hash' => null, 'pending_code_expires_at' => null]);
            $this->alerts->raise('mfa_lockout', ['domain' => $user->authGuard()->domain(), 'failures' => $failures]);
        }
    }

    public function clear(Identity $user): void
    {
        $this->cache->forget($this->key($user).':count');
    }

    private function key(Identity $user): string
    {
        return 'auth:mfa:'.Keyed::hash('mfa_throttle', $user->authGuard()->domain().'|'.($user->schoolTenantId() ?? 'central').'|'.$user->identityId());
    }
}
