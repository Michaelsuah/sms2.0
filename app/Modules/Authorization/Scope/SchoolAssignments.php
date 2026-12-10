<?php

declare(strict_types=1);

namespace App\Modules\Authorization\Scope;

use App\Modules\Identity\Models\SchoolUser;
use Carbon\CarbonImmutable;

/**
 * The source of a school user's assignment scope (§10.3.1, §16.2, AUZ-03): their active class-subject, Class Sponsor
 * and Assistant Sponsor assignments on a day. Prompt 17 binds the real tables (ClassSponsors module,
 * EloquentSchoolAssignments); the default (NoSchoolAssignments) assigns nobody, so the scope fails closed.
 */
interface SchoolAssignments
{
    /** @return list<ActiveAssignment> */
    public function activeFor(SchoolUser $user, CarbonImmutable $on): array;
}
