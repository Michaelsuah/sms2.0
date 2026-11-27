<?php

declare(strict_types=1);

namespace App\Modules\Identity\Mfa;

use App\Modules\Identity\Contracts\Identity;

/**
 * D-61 (§18.5, §16.2, AUT-02): who must use a second factor. Server-side and never a user preference.
 *
 * - Every central identity (AfroLandTech platform staff, education governance officers): always.
 * - A school identity: when it holds any role flagged requires_mfa. The D-61 baseline school roles are always
 *   flagged (Role::isD61Key); Prompt 07 flags every role holding a privileged permission (Q-073).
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

        return $user->roles()->where('requires_mfa', true)->exists();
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
