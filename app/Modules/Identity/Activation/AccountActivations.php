<?php

declare(strict_types=1);

namespace App\Modules\Identity\Activation;

use App\Modules\Identity\Contracts\Identity;
use App\Modules\Identity\Mfa\SafeSend;
use App\Modules\Identity\Models\AccountActivation;
use App\Modules\Identity\Models\CentralAccountActivation;
use App\Modules\Identity\Models\CentralUser;
use App\Modules\Identity\Models\SchoolUser;
use App\Modules\Identity\Sessions\RequestSession;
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
use Illuminate\Support\Str;

/**
 * Single-use account activation links (decision D6-5; P06-F6, P06-F11, P06-F17; ADR 0017 §5).
 *
 * An account that must activate (activation_required) can set up its two-step login only in a browser session that
 * opened a valid activation link for THAT account. This closes the D6-5 residual: someone who learns or guesses the
 * password of a new or just-reset privileged account cannot register their own authenticator.
 *
 *  - invitation:   a new account (the first School Administrator). The link lets the person choose their password.
 *  - factor_reset: an administrator reset the second factor of an MFA-required account. The link proves the reset
 *                  reached the owner's own email (or phone); the person then signs in with their password.
 *
 * Tokens are random, stored only as keyed hashes, expire (alt.auth.activation.expire_hours, IMPL-REC) and are used
 * once. A new link replaces the earlier unused ones. Issuing and using a link is audited in the account's domain.
 */
final class AccountActivations
{
    public const INVITATION = 'invitation';

    public const FACTOR_RESET = 'factor_reset';

    private const PURPOSE = 'account_activation';

    private const SESSION_KEY = 'alt.activation';

    public function __construct(
        private readonly SecurityMessenger $messenger,
        private readonly AuditLogger $audit,
        private readonly SchoolScope $schools,
        private readonly SessionTracker $sessions,
    ) {}

    /**
     * Issues a link and sends it to the account's email (or SMS where it has no email and SMS can be delivered).
     * Runs in the account's own context: a school account inside its resolved school. Returns false when the account
     * has no channel the link can reach (the caller reports it; nothing is sent).
     */
    /**
     * @param  bool  $deferred  send after the response and never fail the caller (Prompt 06 notice behaviour, SafeSend);
     *                          provisioning sends synchronously so that a send failure fails the step (code review C12-5)
     */
    public function issue(Identity $user, string $purpose, ?AuditActor $actor = null, bool $deferred = false): bool
    {
        if (! in_array($purpose, [self::INVITATION, self::FACTOR_RESET], true)) {
            throw new \InvalidArgumentException('Unknown activation purpose.');
        }

        $channel = $this->channel($user);
        $user->saveIdentityAttributes(['activation_required' => true]);
        if ($channel === null) {
            $this->audit->record('identity.activation_undeliverable', $user->auditSubject(), after: ['purpose' => $purpose], domain: $user->authGuard()->auditDomain(), actor: $actor);

            return false;
        }

        $token = Str::random(48);
        $model = $this->model($user);
        $model::query()->where('user_id', $user->identityId())->whereNull('used_at')->delete();
        $hours = (int) config('alt.auth.activation.expire_hours');
        (new $model)->forceFill([
            'user_id' => $user->identityId(),
            'token_hash' => Keyed::hash(self::PURPOSE, $token),
            'purpose' => $purpose,
            'expires_at' => CarbonImmutable::now('UTC')->addHours($hours),
            'created_at' => CarbonImmutable::now('UTC'),
        ])->save();

        $guard = $user->authGuard();
        $link = $guard === AuthGuard::School
            ? route('school.activate', ['school' => (string) $this->schools->tenantById($user->schoolTenantId())?->school_code, 'token' => $token])
            : route($guard->route('activate'), ['token' => $token]);

        $text = $purpose === self::INVITATION
            ? "You have been invited to AfroLandTech SMS. Open this link within {$hours} hours to choose your password, then sign in and set up two-step login: {$link}\n\nThe link works once. If you did not expect this, ignore this message."
            : "An administrator reset the two-step login on your AfroLandTech SMS account. You will be asked to set it up again the next time you sign in. First open this link within {$hours} hours in the browser you will use, then sign in with your password: {$link}\n\nIf you did not ask for this, contact your administrator at once.";
        // A factor reset stays the Prompt 06 reset notice (same purpose, AC2) and now carries the activation link.
        $messagePurpose = $purpose === self::INVITATION ? self::PURPOSE.'_'.$purpose : 'mfa_reset_notice';
        $message = new SecurityMessage($channel, (string) ($channel === 'email' ? $user->emailAddress() : $user->phoneNumber()), $messagePurpose, $text,
            $purpose === self::INVITATION ? 'Your AfroLandTech SMS invitation' : 'Your two-step login was reset');
        $deferred ? SafeSend::after($this->messenger, $message) : $this->messenger->send($message);

        $this->audit->record('identity.activation_issued', $user->auditSubject(), after: ['purpose' => $purpose, 'channel' => $channel], domain: $guard->auditDomain(), actor: $actor);

        return true;
    }

    /** Can an activation link reach the account (its email, or SMS where it has no email and SMS can be delivered)? */
    public function canReach(Identity $user): bool
    {
        return $this->channel($user) !== null;
    }

    private function channel(Identity $user): ?string
    {
        return $user->emailAddress() !== null ? 'email' : ($user->phoneNumber() !== null && app(SmsGateway::class)->canDeliver() ? 'sms' : null);
    }

    /**
     * Looks up a usable link (not used, not expired) without consuming it. Runs inside the school for school links.
     *
     * @return array{user: Identity, purpose: string}|null
     */
    public function peek(AuthGuard $guard, string $token): ?array
    {
        $model = $guard === AuthGuard::School ? AccountActivation::class : CentralAccountActivation::class;
        $row = $model::query()->where('token_hash', Keyed::hash(self::PURPOSE, $token))->whereNull('used_at')
            ->where('expires_at', '>', CarbonImmutable::now('UTC'))->first();
        if ($row === null) {
            return null;
        }

        $user = $guard === AuthGuard::School ? SchoolUser::query()->find($row->user_id) : CentralUser::query()->where('domain', $guard->value)->find($row->user_id);
        if ($user === null || $user->isSuspended() || ! $user->activationRequired()) {
            return null;
        }

        return ['user' => $user, 'purpose' => $row->purpose];
    }

    /**
     * Uses a link once. For an invitation the new password (already checked against PasswordPolicy by the caller) is
     * set. Marks THIS browser session as activated for the account, so its two-step set-up is allowed after sign-in.
     */
    public function consume(AuthGuard $guard, string $token, Request $request, #[\SensitiveParameter] ?string $password = null): bool
    {
        $model = $guard === AuthGuard::School ? AccountActivation::class : CentralAccountActivation::class;
        $hash = Keyed::hash(self::PURPOSE, $token);
        $found = $this->peek($guard, $token);
        if ($found === null) {
            return false;
        }
        ['user' => $user, 'purpose' => $purpose] = $found;
        if ($purpose === self::INVITATION && ($password === null || $password === '')) {
            return false;
        }

        // Single use even under a double submit: only the request that flips used_at continues.
        $claimed = $model::query()->where('token_hash', $hash)->whereNull('used_at')->update(['used_at' => CarbonImmutable::now('UTC')]);
        if ($claimed !== 1) {
            return false;
        }

        if ($purpose === self::INVITATION) {
            $user->saveIdentityAttributes(['password' => $password, 'password_changed_at' => CarbonImmutable::now('UTC')]);
            $this->sessions->endAll($user, 'activation');
        }

        $activationId = (string) $model::query()->where('token_hash', $hash)->value('id');
        RequestSession::of($request)->put(self::SESSION_KEY.'.'.$guard->value, $this->marker($user, $activationId));
        $this->audit->record('identity.activation_used', $user->auditSubject(), after: ['purpose' => $purpose], domain: $guard->auditDomain(), actor: AuditActor::fromUser($user));

        return true;
    }

    /**
     * True when this account may set up its second factor in this request's session. The session's mark is bound to the
     * exact link that was opened (security review S12-4): only the account's NEWEST link counts, so issuing a new link
     * cuts off any browser that opened an earlier (possibly intercepted) one.
     */
    public function allowsEnrolment(Identity $user, Request $request): bool
    {
        if (! $user->activationRequired()) {
            return true;
        }

        $marker = RequestSession::of($request)->get(self::SESSION_KEY.'.'.$user->authGuard()->value);
        $model = $this->model($user);
        $latest = $model::query()->where('user_id', $user->identityId())->orderByDesc('created_at')->orderByDesc('id')->first();

        return is_string($marker) && $latest !== null && $latest->used_at !== null
            && hash_equals($this->marker($user, $latest->id), $marker);
    }

    /** Called when the two-step set-up succeeded: the account no longer needs a link. */
    public function complete(Identity $user, Request $request): void
    {
        if ($user->activationRequired()) {
            $user->saveIdentityAttributes(['activation_required' => false]);
        }
        RequestSession::of($request)->forget(self::SESSION_KEY.'.'.$user->authGuard()->value);
    }

    private function marker(Identity $user, string $activationId): string
    {
        return Keyed::hash('activation_session', $user->authGuard()->value.'|'.($user->schoolTenantId() ?? 'central').'|'.$user->identityId().'|'.$activationId);
    }

    /** @return class-string<AccountActivation|CentralAccountActivation> */
    private function model(Identity $user): string
    {
        return $user->authGuard()->isCentral() ? CentralAccountActivation::class : AccountActivation::class;
    }
}
