<?php

declare(strict_types=1);

namespace App\Support\Notifications;

/**
 * Sends security messages (Prompt 06). Bound to the Notification Engine (Prompt 18, EngineSecurityMessenger): queued
 * at the highest priority, SMS charged to the platform security allocation and never refused (Q-057, D18-2). The SMS
 * provider is the Fake until the Orange agreement and credentials exist (EV-10).
 */
interface SecurityMessenger
{
    public function send(SecurityMessage $message): void;
}
