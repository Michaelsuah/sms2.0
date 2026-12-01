<?php

declare(strict_types=1);

namespace App\Modules\FeatureManagement\Console;

use App\Modules\FeatureManagement\Catalog\CatalogDocument;
use Illuminate\Console\Command;

final class CatalogDocumentCommand extends Command
{
    protected $signature = 'features:catalog-doc';

    protected $description = 'Regenerate the feature catalog table in docs/modules/feature-management.md';

    public function handle(): int
    {
        $path = base_path(CatalogDocument::PATH);
        file_put_contents($path, CatalogDocument::apply((string) file_get_contents($path)));
        $this->info('Updated '.CatalogDocument::PATH);

        return self::SUCCESS;
    }
}
