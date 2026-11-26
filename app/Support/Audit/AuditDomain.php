<?php

declare(strict_types=1);

namespace App\Support\Audit;

/**
 * Where an audited action happened. These are the four authorization domains of §16.3 (Figure 3).
 * School actions are written to the school's own audit table; the others to the central one.
 */
enum AuditDomain: string
{
    case Platform = 'platform';
    case Governance = 'governance';
    case School = 'school';
    case Public = 'public';

    public function isTenant(): bool
    {
        return $this === self::School;
    }
}
