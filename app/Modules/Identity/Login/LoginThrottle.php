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
 *  - after `delay_after` failures, each further attempt must wait a doubling delay (progressive delay, enforced as
 *    a refusal, never by holding a worker);
 *  - at `account_threshold` (account) or `ip_threshold` (IP) failures, attempts are refused for `lock_minutes`
 *    and a security alert is raised (burst).
 * Counters live in the cache under keyed hashes only, and forget failures after `window_minutes`.
 */
final class LoginThrottle
{
    public function __construct(private readonly Cache $cache, private readonly SecurityAlerts $alerts) {}

    /** Seconds the caller must still wait, or 0 when an attempt may be made. */
    public function retryAfter(string $accountKey, ?string $ip): int
    {
        $now = CarbonImmutable::now('UTC')->getTimestamp();
        $wait = 0;

        foreach ([[$this->accountKey($accountKey), true], [$this->ipKey($ip), false]] as [$key, $progressive]) {
            if ($key === null) {
                continue;
            }

            $state = $this->state($key);

            if ($state['locked_until'] > $now) {
                $wait = max($wait, $state['locked_until'] - $now);

                continue;
            }

            if ($progressive && $state['count'] >= (int) config('alt.auth.lockout.delay_after')) {
                $wait = max($wait, $state['last'] + $this->delayFor($state['count']) - $now);
            }
        }

        return max(0, $wait);
    }

    /** Records a failure; returns true when this failure locked the account or the IP address. */
    public function fail(string $accountKey, ?string $ip, string $domain): bool
    {
        $locked = false;

        foreach ([[$this->accountKey($accountKey), (int) config('alt.auth.lockout.account_threshold'), 'account'],
            [$this->ipKey($ip), (int) config('alt.auth.lockout.ip_threshold'), 'ip']] as [$key, $threshold, $scope]) {
            if ($key === null) {
                continue;
            }

            $now = CarbonImmutable::now('UTC')->getTimestamp();
            $state = $this->state($key);
            $state['count']++;
            $state['last'] = $now;

            if ($state['count'] >= $threshold && $state['locked_until'] <= $now) {
                $state['locked_until'] = $now + 60 * (int) config('alt.auth.lockout.lock_minutes');
                $locked = true;
                $this->alerts->raise('login_lockout', ['scope' => $scope, 'domain' => $domain, 'failures' => $state['count']]);
            }

            $this->cache->put($key, $state, 60 * max((int) config('alt.auth.lockout.window_minutes'), (int) config('alt.auth.lockout.lock_minutes')));
        }

        return $locked;
    }

    public function clear(string $accountKey): void
    {
        $this->cache->forget($this->accountKey($accountKey));
    }

    /** Administrator unlock (Prompt 07 screens): clears the account counter. */
    public function unlock(string $accountKey): void
    {
        $this->clear($accountKey);
    }

    private function delayFor(int $count): int
    {
        $steps = $count - (int) config('alt.auth.lockout.delay_after');

        return min((int) config('alt.auth.lockout.delay_max_seconds'), (int) config('alt.auth.lockout.delay_base_seconds') * (2 ** max(0, $steps)));
    }

    /** @return array{count: int, last: int, locked_until: int} */
    private function state(string $key): array
    {
        $state = $this->cache->get($key);

        return is_array($state) ? ['count' => (int) ($state['count'] ?? 0), 'last' => (int) ($state['last'] ?? 0), 'locked_until' => (int) ($state['locked_until'] ?? 0)]
            : ['count' => 0, 'last' => 0, 'locked_until' => 0];
    }

    private function accountKey(string $accountKey): string
    {
        return 'auth:fail:acct:'.Keyed::hash('throttle', mb_strtolower($accountKey));
    }

    private function ipKey(?string $ip): ?string
    {
        return $ip === null || $ip === '' ? null : 'auth:fail:ip:'.Keyed::hash('throttle_ip', $ip);
    }
}
