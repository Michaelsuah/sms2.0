<?php

declare(strict_types=1);

namespace App\Modules\TenantLifecycle\Deletion;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Runs an approved deletion on the queue (D5-2: never in a web request). Carries only the deletion request id. It is
 * a platform operation over exactly one school, resolved inside ExecuteTenantDeletion with the Deletion purpose, so it
 * is not a TenantAware job. When the pre-deletion backup is not finished yet the lifecycle scheduler dispatches it
 * again later; it never deletes without that backup.
 */
final class ExecuteTenantDeletionJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 1;

    public int $timeout = 3600;

    /**
     * The worker's retry_after (90 s) is shorter than a long deletion: a redelivered copy only finds the per-request
     * lock held (ExecuteTenantDeletion::LOCK_SECONDS) and returns; tries = 1 means it is never retried blindly, and an
     * interrupted deletion is resumed by the lifecycle scheduler (code review C13-2).
     */
    public function __construct(public readonly string $deletionRequestId)
    {
        $this->onQueue('default');
    }

    public function handle(ExecuteTenantDeletion $execute): void
    {
        $execute($this->deletionRequestId);
    }
}
