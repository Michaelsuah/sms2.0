<?php

declare(strict_types=1);

namespace App\Modules\FeatureManagement\Catalog;

/**
 * Release status of a catalog entry (§8.7.1). §8.7.3: a request is allowed only when the feature "is released for
 * production". Pilot and Generally available count as released; In development and Retired do not (ADR 0011 §3).
 */
enum ReleaseStatus: string
{
    case InDevelopment = 'in_development';
    case Pilot = 'pilot';
    case GenerallyAvailable = 'generally_available';
    case Retired = 'retired';

    public function isReleased(): bool
    {
        return $this === self::Pilot || $this === self::GenerallyAvailable;
    }

    public function label(): string
    {
        return match ($this) {
            self::InDevelopment => 'In development',
            self::Pilot => 'Pilot',
            self::GenerallyAvailable => 'Generally available',
            self::Retired => 'Retired',
        };
    }
}
