<?php

declare(strict_types=1);

namespace App\Modules\Identity\Mfa;

use App\Modules\Identity\Contracts\Identity;
use App\Modules\Identity\Support\Keyed;
use App\Support\Notifications\SecurityMessage;
use App\Support\Notifications\SecurityMessenger;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Enrolment and verification of the second factor (§18.5, D-61, AUT-02).
 *
 * - TOTP is the method; its secret is encrypted (SensitiveEncrypted) and only confirmed by a correct code.
 * - SMS one-time codes are a fallback only for users an administrator has allowed (sms_fallback_allowed) and who
 *   have a phone number on record (§18.5 "where a smartphone is not available").
 * - Recovery codes are checked by RecoveryCodes.
 * There is deliberately no way for a user to remove or disable their own factor (§18.5, §22.1): only an
 * administrator reset (IdentityAdministration::resetSecondFactor) removes it.
 */
final class SecondFactor
{
    private const SMS_PURPOSE = 'mfa_sms_code';

    public function __construct(
        private readonly Totp $totp,
        private readonly RecoveryCodes $recoveryCodes,
        private readonly SecurityMessenger $messenger,
    ) {}

    /**
     * Starts (or restarts) TOTP enrolment: a new secret on an unconfirmed factor. Refused when a confirmed TOTP
     * factor exists, because replacing it would be a self-service reset.
     */
    public function beginTotp(Identity $user): string
    {
        $factor = $this->factor($user, 'totp');

        if ($factor !== null && $factor->getAttribute('confirmed_at') !== null) {
            throw new \LogicException('A confirmed authenticator can only be replaced after an administrator reset.');
        }

        $secret = $this->totp->newSecret();
        $user->mfaFactors()->updateOrCreate(['type' => 'totp'], ['totp_secret' => $secret, 'confirmed_at' => null, 'last_used_timestep' => null]);

        return $secret;
    }

    public function pendingTotpSecret(Identity $user): ?string
    {
        $factor = $this->factor($user, 'totp');
        $secret = $factor?->getAttribute('totp_secret');

        return $factor !== null && $factor->getAttribute('confirmed_at') === null && is_string($secret) ? $secret : null;
    }

    /** Confirms enrolment with a code from the authenticator app. */
    public function confirmTotp(Identity $user, string $code): bool
    {
        $factor = $this->factor($user, 'totp');
        $secret = $factor?->getAttribute('totp_secret');

        if ($factor === null || $factor->getAttribute('confirmed_at') !== null || ! is_string($secret)) {
            return false;
        }

        $step = $this->totp->verify($secret, $code, null);

        if ($step === null) {
            return false;
        }

        $factor->forceFill(['confirmed_at' => CarbonImmutable::now('UTC'), 'last_used_timestep' => $step])->save();

        return true;
    }

    public function smsAvailable(Identity $user): bool
    {
        return $user->smsFallbackAllowed() && $user->phoneNumber() !== null;
    }

    /** Sends a one-time code by SMS. Returns false (and sends nothing) when the fallback is not allowed. */
    public function sendSmsCode(Identity $user): bool
    {
        if (! $this->smsAvailable($user)) {
            return false;
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $user->mfaFactors()->updateOrCreate(['type' => 'sms'], [
            'pending_code_hash' => Keyed::hash(self::SMS_PURPOSE, $user->identityId().'|'.$code),
            'pending_code_expires_at' => CarbonImmutable::now('UTC')->addMinutes((int) config('alt.auth.mfa.sms_code_ttl_minutes')),
        ]);

        $this->messenger->send(new SecurityMessage(
            'sms',
            (string) $user->phoneNumber(),
            self::SMS_PURPOSE,
            "Your AfroLandTech SMS sign-in code is {$code}. It expires in ".config('alt.auth.mfa.sms_code_ttl_minutes').' minutes. Never share it.',
        ));

        return true;
    }

    /**
     * Verifies a sign-in code: a TOTP code from a confirmed authenticator, or a pending SMS code. An SMS code
     * confirms the SMS factor the first time it is used (enrolment by SMS). Each code works once.
     */
    public function verify(Identity $user, string $code): bool
    {
        $totp = $this->factor($user, 'totp');
        $secret = $totp?->getAttribute('totp_secret');

        if ($totp !== null && $totp->getAttribute('confirmed_at') !== null && is_string($secret)) {
            $step = $this->totp->verify($secret, $code, $totp->getAttribute('last_used_timestep'));

            if ($step !== null) {
                $totp->forceFill(['last_used_timestep' => $step])->save();

                return true;
            }
        }

        return $this->verifySms($user, $code);
    }

    public function useRecoveryCode(Identity $user, string $code): bool
    {
        return $this->recoveryCodes->consume($user, $code);
    }

    private function verifySms(Identity $user, string $code): bool
    {
        $sms = $this->factor($user, 'sms');
        $hash = $sms?->getAttribute('pending_code_hash');
        $expires = $sms?->getAttribute('pending_code_expires_at');
        $code = preg_replace('/\s+/', '', $code) ?? '';

        if ($sms === null || ! is_string($hash) || ! $expires instanceof CarbonImmutable || $expires->isPast() || ! $this->smsAvailable($user)) {
            return false;
        }

        if (! Keyed::equals($hash, self::SMS_PURPOSE, $user->identityId().'|'.$code)) {
            return false;
        }

        $sms->forceFill([
            'pending_code_hash' => null,
            'pending_code_expires_at' => null,
            'confirmed_at' => $sms->getAttribute('confirmed_at') ?? CarbonImmutable::now('UTC'),
        ])->save();

        return true;
    }

    private function factor(Identity $user, string $type): ?Model
    {
        return $user->mfaFactors()->where('type', $type)->first();
    }
}
