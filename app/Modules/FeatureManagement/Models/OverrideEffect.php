<?php

declare(strict_types=1);

namespace App\Modules\FeatureManagement\Models;

/** School-level override of plan entitlements (§8.7.2): grant adds a feature, withhold removes it. */
enum OverrideEffect: string
{
    case Grant = 'grant';
    case Withhold = 'withhold';
}
