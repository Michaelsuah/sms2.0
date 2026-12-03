<?php

declare(strict_types=1);

namespace App\Modules\Mapping\Console;

use App\Modules\Mapping\Actions\SchoolLocations;
use Illuminate\Console\Command;

/** Closes captures whose D-60 verification request expired (ADR 0019 §3); they must be captured again. */
final class ExpireLocationsCommand extends Command
{
    protected $signature = 'mapping:expire';

    protected $description = 'Close location captures whose verification request expired';

    public function handle(SchoolLocations $locations): int
    {
        $this->info($locations->expireOverdue().' capture(s) expired.');

        return self::SUCCESS;
    }
}
