<?php

declare(strict_types=1);

namespace App\Modules\Authorization\Scope;

use App\Modules\Identity\Models\SchoolUser;

/** Fail-closed default until Prompt 16 binds the formal guardian–student links (§16.2). Tracked in the register. */
final class NoGuardianLinks implements GuardianLinks
{
    public function isLinked(SchoolUser $parent, string $studentRef): bool
    {
        return false;
    }

    public function hasAnyLink(SchoolUser $parent): bool
    {
        return false;
    }
}
