<?php

declare(strict_types=1);

namespace App\Modules\Authorization\Scope;

/** The school assignment kinds (§10.3, §10.3.1, §16.2). Sponsorship is an assignment, not a role. */
enum AssignmentType: string
{
    case ClassSubject = 'class_subject';
    case ClassSponsor = 'class_sponsor';
    case AssistantSponsor = 'assistant_sponsor';
}
