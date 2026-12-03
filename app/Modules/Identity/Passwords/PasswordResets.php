<?php

declare(strict_types=1);

namespace App\Modules\Identity\Passwords;

use App\Modules\Identity\Auth\SchoolIdentifier;
use App\Modules\Identity\Contracts\Identity;
use App\Modules\Identity\Login\LoginEvents;
use App\Modules\Identity\Models\CentralPasswordReset;
use App\Modules\Identity\Models\CentralUser;
use App\Modules\Identity\Models\PasswordReset;
use App\Modules\Identity\Models\SchoolUser;
use App\Modules\Identity\Sessions\SessionTracker;
use App\Modules\Identity\Support\AuthGuard;
use App\Modules\Identity\Support\Keyed;
use App\Modules\Identity\Support\SchoolScope;
use App\Support\Audit\AuditActor;
use App\Support\Audit\AuditLogger;
use App\Support\Notifications\SecurityMessage;
use App\Support\Notifications\SecurityMessenger;
use App\Support\Notifications\SmsGateway;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

use function Illuminate\Support\defer;

/**
 * Password reset (AUT-01, §18.3, §18.5 enumeration protection).
 *
 * - The response to a request is identical whether or not the account (or the school code) exists; the message is
 *   sent after the response, so timing does not tell them apart either.
 * - Tokens are random, single use, valid for 30 minutes (IMPL-REC, Q-072) and stored only as keyed hashes. A new
 *   request replaces earlier tokens.
 * - The link goes by email, or by SMS (SecurityMessenger; fake SMS gateway until Prompt 18) when the account has
 *   no email address.
 * - A successful reset ends every session of the account and is audited.
 */
final class PasswordResets
{
    private const PURPOSE = 'password_reset';

    public function __construct(
        private readonly SchoolScope $schools,
        private readonly SecurityMessenger $messenger,
        private readonly SessionTracker $sessions,
        private readonly LoginEvents $events,
        private readonly AuditLogger $audit,
    ) {}

    /** "central" side: $guard is Platform or Governance. School side: $guard is School and $schoolCode is given. */
    public function request(AuthGuard $guard, ?string $schoolCode, string $identifier): void
    {
        if ($guard->isCentral()) {
            $user = CentralUser::query()->where('domain', $guard->value)->where('email', mb_strtolower(trim($identifier)))->first();

            if ($user !== null && ! $user->isSuspended()) {
                $this->issue($user, route($guard->route('password.reset'), ['token' => '__TOKEN__']));
            }

            return;
        }

        $tenant = $this->schools->tenantForCode((string) $schoolCode, $guard);

        if ($tenant === null) {
            return;
        }

        $this->schools->run($tenant, function () use ($identifier, $schoolCode) {
            $user = SchoolIdentifier::find(null, $identifier);

            if ($user !== null && ! $user->isSuspended()) {
                $this->issue($user, route('school.password.reset', ['school' => strtoupper(trim((string) $schoolCode)), 'token' => '__TOKEN__']));
            }
        });
    }

    /**
     * Sets a new password with a valid token. Returns false for an unknown, used or expired token (one message for
     * all three). The caller has validated the new password against PasswordPolicy.
     */
    public function reset(AuthGuard $guard, ?string $schoolCode, string $token, #[\SensitiveParameter] string $password, ?Request $request): bool
    {
        if ($guard->isCentral()) {
            return $this->consume(CentralPasswordReset::class, $token, $password, $request,
                fn (string $userId) => CentralUser::query()->where('domain', $guard->value)->find($userId));
        }

        $tenant = $this->schools->tenantForCode((string) $schoolCode, $guard);

        return $tenant !== null && (bool) $this->schools->run($tenant, fn () => $this->consume(PasswordReset::class, $token, $password, $request,
            fn (string $userId) => SchoolUser::query()->find($userId)));
    }

    private function issue(Identity $user, string $linkPattern): void
    {
        // At most 3 reset messages an hour per account (security review S-8). The answer to the request does not
        // change, so this reveals nothing.
        $limit = 'password-reset-issue:'.Keyed::hash('reset_issue', $user->authGuard()->domain().'|'.($user->schoolTenantId() ?? 'central').'|'.$user->identityId());

        if (RateLimiter::tooManyAttempts($limit, 3)) {
            return;
        }

        RateLimiter::hit($limit, 3600);
        $token = Str::random(48);
        $user->passwordResets()->delete();
        $smsWorks = app(SmsGateway::class)->canDeliver();
        $channel = $user->emailAddress() !== null ? 'email' : ($user->phoneNumber() !== null && $smsWorks ? 'sms' : null);

        if ($channel === null) {
            return;
        }

        $user->passwordResets()->create([
            'token_hash' => Keyed::hash(self::PURPOSE, $token),
            'channel' => $channel,
            'expires_at' => CarbonImmutable::now('UTC')->addMinutes((int) config('alt.auth.reset.expire_minutes')),
            'created_at' => CarbonImmutable::now('UTC'),
        ]);

        $link = str_replace('__TOKEN__', $token, $linkPattern);
        $minutes = (int) config('alt.auth.reset.expire_minutes');
        $message = new SecurityMessage(
            $channel,
            (string) ($channel === 'email' ? $user->emailAddress() : $user->phoneNumber()),
            self::PURPOSE,
            "Someone asked to reset your AfroLandTech SMS password. To choose a new password, open this link within {$minutes} minutes: {$link}\n\nIf this was not you, ignore this message. Your password has not changed.",
            'Reset your AfroLandTech SMS password',
        );

        defer(fn () => $this->messenger->send($message));
    }

    /**
     * @param  class-string<CentralPasswordReset|PasswordReset>  $model
     * @param  \Closure(string): (Identity|null)  $findUser
     */
    private function consume(string $model, string $token, #[\SensitiveParameter] string $password, ?Request $request, \Closure $findUser): bool
    {
        $record = $model::query()->where('token_hash', Keyed::hash(self::PURPOSE, $token))->first();

        if ($record === null || $record->used_at !== null || $record->expires_at->isPast()) {
            return false;
        }

        // Single use, even under concurrent submissions: only one update can claim the unused token.
        $claimed = $model::query()->whereKey($record->getKey())->whereNull('used_at')->update(['used_at' => CarbonImmutable::now('UTC')]);
        $user = $findUser($record->user_id);

        if ($claimed !== 1 || $user === null || $user->isSuspended()) {
            return false;
        }

        $user->saveIdentityAttributes(['password' => $password, 'password_changed_at' => CarbonImmutable::now('UTC')]);
        $user->passwordResets()->whereKeyNot($record->getKey())->delete();
        $this->sessions->endAll($user, 'password_reset');
        $this->events->record($user->authGuard(), $user->identityId(), LoginEvents::PASSWORD_RESET, $request);
        $this->audit->record('identity.password_reset', $user->auditSubject(), reason: 'Reset link used ('.$record->channel.')',
            domain: $user->authGuard()->auditDomain(), actor: AuditActor::fromUser($user));

        return true;
    }
}
