<?php

declare(strict_types=1);

namespace App\Modules\FeatureManagement\Jobs;

use App\Modules\FeatureManagement\Runtime\FeatureState;

/**
 * §8.7.4 Table 12, background jobs: Active "Running"; Read-only "Stopped, except retention and export"; Scheduled and
 * Inactive "Stopped".
 */
enum FeatureJobKind: string
{
    case Regular = 'regular';
    case Retention = 'retention';
    case Export = 'export';

    public function allowedIn(FeatureState $state): bool
    {
        return match ($state->effective()) {
            FeatureState::Active => true,
            FeatureState::ReadOnly => $this !== self::Regular,
            default => false,
        };
    }
}
