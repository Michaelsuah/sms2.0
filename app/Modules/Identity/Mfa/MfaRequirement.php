<?php

declare(strict_types=1);

namespace App\Modules\Identity\Mfa;

use App\Modules\Identity\Contracts\Identity;

/**
 * D-61 (§18.5, §16.2, AUT-02): who must use a second factor. Server-side and never a user preference.
 *
 * - Every central identity (AfroLandTech platform staff, education governance officers): always.
 * - A school identity: when it holds any role flagged requires_mfa. The D-61 baseline school roles are always
 *   flagged (Role::isD61Key); so is every role holding a current MFA-flagged permission of the catalog (Q-073,
 *   Prompt 07), checked here directly against the permissions as well as through the role flag.
 * - Everyone else (teachers, students, parents): optional. They may enrol; once enrolled they are challenged.
 *
 * Privileged identities (those for whom MFA is required) also get the shorter session timeouts (§18.5).
 */
final class MfaRequirement
{
    public function requiredFor(Identity $user): bool
    {
        if ($user->authGuard()->isCentral()) {
            return true;
        }

        // The D-61 keys are matched directly too, so a raw update of the flag can never switch MFA off (C-6).
        return $user->roles()
            ->where(fn ($q) => $q->where('requires_mfa', true)
                ->orWhereIn('key', (array) config('alt.auth.mfa.d61_school_role_keys'))
                ->orWhereHas('permissions', fn ($p) => $p->where('requires_mfa', true)->whereNull('retired_at')))
            ->exists();
    }

    public function hasConfirmedFactor(Identity $user): bool
    {
        return $user->mfaFactors()->whereNotNull('confirmed_at')->exists();
    }

    /** Must this user pass a second factor at sign-in? Required, or voluntarily enrolled. */
    public function mustChallenge(Identity $user): bool
    {
        return $this->hasConfirmedFactor($user) || $this->requiredFor($user);
    }
}
