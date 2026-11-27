<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

/** §14.6.3 device access status. Blocked is reversible; Revoked is permanent. */
enum DeviceStatus: string
{
    case Active = 'active';
    case Blocked = 'blocked';
    case Revoked = 'revoked';

    public function allowsAccess(): bool
    {
        return $this === self::Active;
    }
}
