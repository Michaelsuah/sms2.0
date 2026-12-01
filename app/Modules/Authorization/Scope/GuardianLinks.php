<?php

declare(strict_types=1);

namespace App\Modules\Authorization\Scope;

use App\Modules\Identity\Models\SchoolUser;

/**
 * "A parent/guardian only ever sees data for the student(s) they are formally linked to" (§16.2). The formal
 * guardian–student link is built with student records in Prompt 16, which binds its implementation. Until then the
 * default (NoGuardianLinks) links nobody, so the parent scope fails closed.
 */
interface GuardianLinks
{
    public function isLinked(SchoolUser $parent, string $studentRef): bool;

    /** Whether the parent is formally linked to at least one student (Prompt 09: parent dashboard widgets). */
    public function hasAnyLink(SchoolUser $parent): bool;
}
