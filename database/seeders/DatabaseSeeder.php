<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Authorization\Catalog\CatalogSync;
use App\Modules\FeatureManagement\Catalog\FeatureCatalogSync;
use Illuminate\Database\Seeder;

final class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Prompt 07 (ADR 0010): the platform-defined platform and governance catalogs and role templates. No accounts.
        app(CatalogSync::class)->syncCentral();

        // Prompt 08 (FEA-01, ADR 0011): the complete feature catalog (§29.A) with its dependencies. No plan is seeded:
        // plans and their entitlements are created by AfroLandTech.
        app(FeatureCatalogSync::class)->sync();

        // Prompt 05 (TEN-07): three demo schools in the local multi-database environment. Identities are created
        // with `php artisan identity:create-user` (Prompt 06); no default account or password is ever seeded.
        if (app()->isLocal()) {
            $this->call(DemoTenantSeeder::class);
        }
    }
}
