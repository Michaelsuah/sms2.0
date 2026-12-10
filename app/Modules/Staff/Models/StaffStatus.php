<?php

declare(strict_types=1);

namespace App\Modules\Staff\Models;

/** A staff record is Active, or Left (end date set; kept read-only, never deleted, §10.10 "records retained"). */
enum StaffStatus: string
{
    case Active = 'active';
    case Left = 'left';

    public function label(): string
    {
        return $this === self::Active ? 'Active' : 'Left the school';
    }
}
