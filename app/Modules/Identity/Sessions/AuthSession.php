<?php

declare(strict_types=1);

namespace App\Modules\Identity\Sessions;

use App\Modules\Identity\Support\AuthGuard;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Session\Session;

/**
 * Per-guard sign-in state kept in the (server-side, encrypted) session (AUT-02, AUT-03, ADR 0009):
 *
 *   started_at      when the password was accepted (absolute timeout)
 *   last_seen_at    last request (idle timeout)
 *   privileged      MFA-required identity: shorter timeouts (§18.5)
 *   mfa_verified    the second factor was passed in this session (EnsureMfa)
 *   confirmed_at    last password + second factor confirmation (RequiresRecentAuth)
 *   session_ref     the session-list row (SessionTracker)
 *   device_id       the registered device (EnsureDeviceAllowed)
 *   mfa_attempts    wrong second-factor codes in this sign-in
 *
 * Nothing here is ever sent to the browser; no credential is ever kept in browser storage.
 */
final class AuthSession
{
    public function __construct(private readonly Session $session) {}

    public static function for(Session $session): self
    {
        return new self($session);
    }

    /** @param array{privileged: bool, session_ref: string, device_id: ?string} $state */
    public function begin(AuthGuard $guard, array $state): void
    {
        $now = CarbonImmutable::now('UTC')->getTimestamp();
        $this->session->put($this->key($guard), [
            'started_at' => $now,
            'last_seen_at' => $now,
            'privileged' => $state['privileged'],
            'mfa_verified' => false,
            'confirmed_at' => null,
            'session_ref' => $state['session_ref'],
            'device_id' => $state['device_id'],
            'mfa_attempts' => 0,
        ]);
    }

    public function exists(AuthGuard $guard): bool
    {
        return is_array($this->session->get($this->key($guard)));
    }

    public function get(AuthGuard $guard, string $field): mixed
    {
        $state = $this->session->get($this->key($guard));

        return is_array($state) ? ($state[$field] ?? null) : null;
    }

    public function set(AuthGuard $guard, string $field, mixed $value): void
    {
        $state = $this->session->get($this->key($guard));

        if (is_array($state)) {
            $state[$field] = $value;
            $this->session->put($this->key($guard), $state);
        }
    }

    public function mfaVerified(AuthGuard $guard): bool
    {
        return $this->get($guard, 'mfa_verified') === true;
    }

    /** Passing the second factor also counts as a fresh confirmation (password + factor just given). */
    public function markMfaVerified(AuthGuard $guard): void
    {
        $this->set($guard, 'mfa_verified', true);
        $this->set($guard, 'mfa_attempts', 0);
        $this->markConfirmed($guard);
    }

    public function markConfirmed(AuthGuard $guard): void
    {
        $this->set($guard, 'confirmed_at', CarbonImmutable::now('UTC')->getTimestamp());
    }

    public function recentlyConfirmed(AuthGuard $guard): bool
    {
        $at = $this->get($guard, 'confirmed_at');

        return is_int($at) && CarbonImmutable::now('UTC')->getTimestamp() - $at <= 60 * (int) config('alt.auth.session.recent_auth_minutes');
    }

    public function countMfaFailure(AuthGuard $guard): int
    {
        $attempts = (int) $this->get($guard, 'mfa_attempts') + 1;
        $this->set($guard, 'mfa_attempts', $attempts);

        return $attempts;
    }

    public function forget(AuthGuard $guard): void
    {
        $this->session->forget($this->key($guard));
    }

    private function key(AuthGuard $guard): string
    {
        return 'alt.auth.'.$guard->value;
    }
}
