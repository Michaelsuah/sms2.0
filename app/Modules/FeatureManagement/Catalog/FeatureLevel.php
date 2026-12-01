<?php

declare(strict_types=1);

namespace App\Modules\FeatureManagement\Catalog;

/** The three catalog levels (§8.7.1): module (Finance), submodule (Fund Management), capability (bulk SMS). */
enum FeatureLevel: string
{
    case Module = 'module';
    case Submodule = 'submodule';
    case Capability = 'capability';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
