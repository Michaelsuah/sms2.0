<?php

declare(strict_types=1);

namespace App\Modules\Authorization\Console;

use App\Modules\Authorization\Catalog\CatalogDocument;
use Illuminate\Console\Command;

final class CatalogDocumentCommand extends Command
{
    protected $signature = 'authorization:catalog-doc';

    protected $description = 'Regenerate docs/security/permission-catalog.md from the permission catalog (Prompt 07)';

    public function handle(): int
    {
        file_put_contents(base_path(CatalogDocument::PATH), CatalogDocument::render());
        $this->info('Wrote '.CatalogDocument::PATH.'.');

        return self::SUCCESS;
    }
}
