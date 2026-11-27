<?php

declare(strict_types=1);

namespace App\Modules\Identity\Login;

use App\Modules\Identity\Support\Keyed;
use App\Support\Security\SecurityAlerts;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Repository as Cache;

/**
 * Failed-sign-in protection (AUT-01, §18.3, §18.5 "rate limiting & enumeration protection", SEC-03).
 *
 * Per account (the typed identifier, whether or not the account exists, so the response never tells them apart)
 * and per IP address:
 *  - every attempt is RESERVED with an atomic increment before the password is checked, so parallel requests can
 *    never test more than `account_threshold` passwords (security review S-2);
 *  - after `delay_after` failures, each further attempt must wait a doubling delay (progressive delay, enforced as
 *    a refusal, never by holding a worker);
 *  - at `account_threshold` (account) or `ip_threshold` (IP) attempts, attempts are refused for `lock_minutes` and
 *    one security alert is raised (burst).
 * A successful sign-in forgets the account counter and gives back its IP reservation (a busy school computer room
 * is not locked by its own successful sign-ins). Counters live in the cache under keyed hashes only.
 */
final class LoginThrottle
{
    public function __construct(private readonly Cache $cache, private readonly SecurityAlerts $alerts) {}

    /**
     * Reserves one attempt. Returns 0 when the caller may check the password now, or the seconds to wait.
     */
    public function reserve(string $accountKey, ?string $ip, string $domain): int
    {
        $now = CarbonImmutable::now('UTC')->getTimestamp();
        $wait = 0;

        foreach ($this->scopes($accountKey, $ip) as $scope) {
            $wait = max($wait, (int) $this->cache->get($scope['key'].':lock', 0) - $now);
        }

        if ($wait > 0) {
            return $wait;
        }

        $account = $this->scopes($accountKey, null)[0]['key'];
        $failures = (int) $this->cache->get($account.':count', 0);

        if ($failures >= (int) config('alt.auth.lockout.delay_after')) {
            $wait = (int) $this->cache->get($account.':last', 0) + $this->delayFor($failures) - $now;

            if ($wait > 0) {
                return $wait;
            }
        }

        foreach ($this->scopes($accountKey, $ip) as $scope) {
            $this->cache->add($scope['key'].':count', 0, $this->windowSeconds());
            $attempts = (int) $this->cache->increment($scope['key'].':count');

            if ($attempts > $scope['threshold']) {
                $this->lock($scope, $domain, $attempts - 1);

                return 60 * (int) config('alt.auth.lockout.lock_minutes');
            }
        }

        return 0;
    }

    /** Records that the reserved attempt failed; returns true when this failure locked the account or the IP. */
    public function fail(string $accountKey, ?string $ip, string $domain): bool
    {
        $locked = false;
        $this->cache->put($this->scopes($accountKey, null)[0]['key'].':last', CarbonImmutable::now('UTC')->getTimestamp(), $this->windowSeconds());

        foreach ($this->scopes($accountKey, $ip) as $scope) {
            $attempts = (int) $this->cache->get($scope['key'].':count', 0);

            if ($attempts >= $scope['threshold']) {
                $locked = $this->lock($scope, $domain, $attempts) || $locked;
            }
        }

        return $locked;
    }

    /** The reserved attempt succeeded: forget the account's failures and give back the IP reservation. */
    public function succeed(string $accountKey, ?string $ip): void
    {
        $account = $this->scopes($accountKey, null)[0]['key'];
        $this->cache->forget($account.':count');
        $this->cache->forget($account.':last');

        if (($ipScope = $this->scopes('', $ip)[1] ?? null) !== null && (int) $this->cache->get($ipScope['key'].':count', 0) > 0) {
            $this->cache->decrement($ipScope['key'].':count');
        }
    }

    /** Administrator unlock (screens in Prompt 07): clears the account counter and lock. */
    public function unlock(string $accountKey): void
    {
        $account = $this->scopes($accountKey, null)[0]['key'];

        foreach ([':count', ':last', ':lock'] as $suffix) {
            $this->cache->forget($account.$suffix);
        }
    }

    /** @param array{key: string, threshold: int, name: string} $scope */
    private function lock(array $scope, string $domain, int $failures): bool
    {
        $until = CarbonImmutable::now('UTC')->getTimestamp() + 60 * (int) config('alt.auth.lockout.lock_minutes');

        // add() is atomic: only the request that sets the lock raises the alert.
        if ($this->cache->add($scope['key'].':lock', $until, 60 * (int) config('alt.auth.lockout.lock_minutes'))) {
            $this->cache->forget($scope['key'].':count');
            $this->alerts->raise('login_lockout', ['scope' => $scope['name'], 'domain' => $domain, 'failures' => $failures]);

            return true;
        }

        return false;
    }

    /** @return list<array{key: string, threshold: int, name: string}> */
    private function scopes(string $accountKey, ?string $ip): array
    {
        $scopes = [[
            'key' => 'auth:fail:acct:'.Keyed::hash('throttle', mb_strtolower($accountKey)),
            'threshold' => (int) config('alt.auth.lockout.account_threshold'),
            'name' => 'account',
        ]];

        if ($ip !== null && $ip !== '') {
            $scopes[] = ['key' => 'auth:fail:ip:'.Keyed::hash('throttle_ip', $ip), 'threshold' => (int) config('alt.auth.lockout.ip_threshold'), 'name' => 'ip'];
        }

        return $scopes;
    }

    private function delayFor(int $count): int
    {
        $steps = $count - (int) config('alt.auth.lockout.delay_after');

        return min((int) config('alt.auth.lockout.delay_max_seconds'), (int) config('alt.auth.lockout.delay_base_seconds') * (2 ** max(0, $steps)));
    }

    private function windowSeconds(): int
    {
        return 60 * max((int) config('alt.auth.lockout.window_minutes'), (int) config('alt.auth.lockout.lock_minutes'));
    }
}
