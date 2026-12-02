<?php

declare(strict_types=1);

namespace App\Modules\Registry\Models;

/** Registry status of a county, district or school (§8.5). Inactive = closed to new registrations; the code is kept. */
enum RegistryStatus: string
{
    case Active = 'active';
    case Inactive = 'inactive';

    public function label(): string
    {
        return $this === self::Active ? 'Active' : 'Inactive for new registrations';
    }
}
