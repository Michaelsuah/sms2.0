<?php

declare(strict_types=1);

namespace App\Modules\TenantLifecycle\Console;

use App\Modules\TenantLifecycle\Deletion\ExecuteTenantDeletion;
use Illuminate\Console\Command;

/**
 * Runs one APPROVED deletion request now, on the CLI (the queue does the same). It refuses anything that is not
 * approved by two people with a successful pre-deletion backup; it never approves or skips a check.
 */
final class DeleteTenantCommand extends Command
{
    protected $signature = 'lifecycle:execute-deletion {request : Deletion request id}';

    protected $description = 'Execute an approved two-person tenant deletion (§9.10.8, D-21)';

    public function handle(ExecuteTenantDeletion $execute): int
    {
        $result = $execute((string) $this->argument('request'));
        $this->line('Result: '.$result);

        return $result === 'completed' ? self::SUCCESS : self::FAILURE;
    }
}
