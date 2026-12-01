<?php

declare(strict_types=1);

namespace App\Modules\FeatureManagement\Console;

use App\Modules\FeatureManagement\Catalog\FeatureCatalogSync;
use Illuminate\Console\Command;

/** Writes the code feature catalog to the central tables (FEA-01). Idempotent; also run by the database seeder. */
final class SyncFeaturesCommand extends Command
{
    protected $signature = 'features:sync';

    protected $description = 'Sync the feature catalog (§8.7.1) to the central database';

    public function handle(FeatureCatalogSync $sync): int
    {
        $counts = $sync->sync();
        $this->info("Feature catalog synced: {$counts['created']} created, {$counts['updated']} updated, {$counts['retired']} retired.");

        return self::SUCCESS;
    }
}
