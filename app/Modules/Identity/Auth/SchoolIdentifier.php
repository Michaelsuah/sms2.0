<?php

declare(strict_types=1);

namespace App\Modules\Identity\Auth;

use App\Modules\Identity\Models\SchoolUser;

/**
 * How a school user is found from what they type (Q-074): username or email for everyone; phone number for parents
 * when parent phone sign-in is enabled. Runs only inside the resolved school.
 */
final class SchoolIdentifier
{
    public static function find(?string $userType, string $identifier): ?SchoolUser
    {
        $identifier = trim($identifier);

        if ($identifier === '' || mb_strlen($identifier) > 191) {
            return null;
        }

        $query = SchoolUser::query();

        if ($userType !== null) {
            $query->where('user_type', $userType);
        }

        $phoneAllowed = (bool) config('alt.auth.school.parent_phone_login') && ($userType === null || $userType === 'parent');

        return $query->where(function ($q) use ($identifier, $phoneAllowed) {
            $q->where('username', $identifier)->orWhere('email', mb_strtolower($identifier));

            if ($phoneAllowed) {
                $q->orWhere(fn ($p) => $p->where('user_type', 'parent')->where('phone', $identifier));
            }
        })->first();
    }
}
