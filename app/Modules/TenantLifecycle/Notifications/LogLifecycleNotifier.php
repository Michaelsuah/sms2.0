<?php

declare(strict_types=1);

namespace App\Modules\TenantLifecycle\Notifications;

use App\Modules\TenantLifecycle\Models\LifecycleNotice;
use Illuminate\Support\Facades\Log;

/** Interim binding until Prompt 18 (deferral P13-F1): records the hand-over only, never claims a delivery. */
final class LogLifecycleNotifier implements LifecycleNotifier
{
    /** @var list<array{notice: string, stage: string}> */
    private array $handed = [];

    public function deliver(LifecycleNotice $notice): void
    {
        $this->handed[] = ['notice' => $notice->id, 'stage' => $notice->stage];
        Log::info('lifecycle.notice_pending_engine', ['notice' => $notice->id, 'stage' => $notice->stage, 'suppressed' => $notice->external_delivery === 'suppressed']);
    }

    /** @return list<array{notice: string, stage: string}> */
    public function handed(): array
    {
        return $this->handed;
    }
}
