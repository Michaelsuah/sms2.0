<?php

declare(strict_types=1);

namespace App\Modules\TenantLifecycle\Console;

use App\Modules\TenantLifecycle\Classification\DataClassifications;
use Illuminate\Console\Command;

/** Copies config/data_classification.php into the central data_classifications table (§9.10.4). Run on deploy. */
final class SyncClassificationsCommand extends Command
{
    protected $signature = 'lifecycle:sync-classifications';

    protected $description = 'Sync the §9.10.4 data classification registry into the central database';

    public function handle(DataClassifications $classifications): int
    {
        $this->info('Classified objects: '.$classifications->sync());

        return self::SUCCESS;
    }
}
