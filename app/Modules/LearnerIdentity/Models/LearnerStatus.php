<?php

declare(strict_types=1);

namespace App\Modules\LearnerIdentity\Models;

/** Status of a central learner identity (§10.2.2 A). A merged or retired identity is kept, never deleted or reissued. */
enum LearnerStatus: string
{
    case Active = 'active';
    case Merged = 'merged';
    case Retired = 'retired';
}
