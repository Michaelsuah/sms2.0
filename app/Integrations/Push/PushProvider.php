<?php

declare(strict_types=1);

namespace App\Integrations\Push;

/**
 * Web push adapter boundary (§12.1 priority 2, §12.2 "Push Adapter ──► Push Service"; ADR 0023 §7). The adapter exists
 * in Prompt 18; device delivery and the service worker are completed with the PWA in Prompt 30.
 */
interface PushProvider
{
    /** True only when VAPID keys are configured (secrets, never code). Without them the push channel is skipped. */
    public function configured(): bool;

    /** Sends a generic notice with a link (no notice content). Expired: the subscription is gone and is revoked; Failed: try later. */
    public function send(PushTarget $target, string $title, ?string $url = null): PushOutcome;
}
