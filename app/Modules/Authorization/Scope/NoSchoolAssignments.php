<?php

declare(strict_types=1);

namespace App\Modules\Authorization\Scope;

use App\Modules\Identity\Models\SchoolUser;
use Carbon\CarbonImmutable;

/** Fail-closed default: nobody holds an assignment until a module binds SchoolAssignments (Prompt 17 does). */
final class NoSchoolAssignments implements SchoolAssignments
{
    public function activeFor(SchoolUser $user, CarbonImmutable $on): array
    {
        return [];
    }
}
