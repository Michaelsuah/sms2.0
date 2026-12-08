<?php

declare(strict_types=1);

namespace App\Modules\Mapping\Console;

use App\Modules\Mapping\Actions\LocationRefused;
use App\Modules\Mapping\Releases\MapReleases;
use Illuminate\Console\Command;

/** Registers (and optionally activates) a base-map release prepared off-server (D-62; docs/runbooks/maps.md). */
final class RegisterReleaseCommand extends Command
{
    protected $signature = 'maps:release {version : Directory under storage/maps/} {--activate : Activate it after registering} {--activate-only : It is registered already; activate it (rollback)}';

    protected $description = 'Verify and register a map tile release (checksums, manifest), and activate it';

    public function handle(MapReleases $releases): int
    {
        $version = (string) $this->argument('version');
        try {
            if (! $this->option('activate-only')) {
                $release = $releases->register($version);
                $this->info("Registered {$release->version} ({$release->environment}, {$release->size_bytes} bytes, manifest SHA-256 {$release->sha256}).");
            }
            if ($this->option('activate') || $this->option('activate-only')) {
                $release = $releases->activate($version);
                $this->info("Active release: {$release->version}".($release->previous_version !== null ? " (rollback target: {$release->previous_version})" : '').'.');
                $this->line('Now recreate the tile container: docker compose --profile maps up -d --force-recreate tiles');
            }
        } catch (LocationRefused $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
