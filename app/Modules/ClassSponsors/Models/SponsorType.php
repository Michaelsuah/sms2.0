<?php

declare(strict_types=1);

namespace App\Modules\ClassSponsors\Models;

/** §10.3.1: the one primary Class Sponsor, and optional Assistant Sponsors/Co-Sponsors. */
enum SponsorType: string
{
    case Primary = 'primary';
    case Assistant = 'assistant';

    public function label(): string
    {
        return $this === self::Primary ? 'Class Sponsor' : 'Assistant Sponsor';
    }
}
