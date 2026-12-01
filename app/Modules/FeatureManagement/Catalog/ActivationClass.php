<?php

declare(strict_types=1);

namespace App\Modules\FeatureManagement\Catalog;

/**
 * §29.A activation codes, without F: foundations are never catalog entries (§8.7.4, §29.A.6, FEA-06; see Foundations).
 *   B = base school record set, always active for an active tenant (D-49);
 *   C = centrally activated per school, selected schools or plan (D-04);
 *   P = platform service, not school-activated (released or not).
 */
enum ActivationClass: string
{
    case Base = 'base';
    case Central = 'central';
    case Platform = 'platform';

    public function code(): string
    {
        return match ($this) {
            self::Base => 'B',
            self::Central => 'C',
            self::Platform => 'P',
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Base => 'Base record set (always active)',
            self::Central => 'Centrally activated',
            self::Platform => 'Platform service',
        };
    }
}
