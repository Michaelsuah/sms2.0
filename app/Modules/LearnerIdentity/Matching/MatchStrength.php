<?php

declare(strict_types=1);

namespace App\Modules\LearnerIdentity\Matching;

/**
 * How a candidate was found. Neither strength reuses an identity on its own: reuse always needs positive verification
 * confirmed by the registrar (§10.2.2 C).
 */
enum MatchStrength: string
{
    /** The Learner ID presented, the previous Student ID at the stated school, or an external identifier. */
    case Reference = 'reference';
    /** Similar details (name and date of birth). Never enough to reuse or merge. */
    case Possible = 'possible';

    public function label(): string
    {
        return match ($this) {
            self::Reference => 'Matches an identifier you entered',
            self::Possible => 'Similar details only',
        };
    }
}
