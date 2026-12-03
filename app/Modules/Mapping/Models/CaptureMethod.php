<?php

declare(strict_types=1);

namespace App\Modules\Mapping\Models;

/** How a location was taken (§8.8.2): the device's location, a pin placed on the map, or typed coordinates. */
enum CaptureMethod: string
{
    case Device = 'device';
    case Pin = 'pin';
    case Manual = 'manual';

    public function label(): string
    {
        return match ($this) {
            self::Device => 'Device location',
            self::Pin => 'Pin on the map',
            self::Manual => 'Typed coordinates',
        };
    }
}
