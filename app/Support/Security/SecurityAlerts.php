<?php

declare(strict_types=1);

namespace App\Support\Security;

/**
 * Security monitoring hook (SEC-04, §18.3 "lockout/alerting on repeated failures"). Prompt 06 raises sign-in bursts
 * and lockouts here; Prompt 38 binds the real alerting channel. Context never holds credentials or personal data.
 */
interface SecurityAlerts
{
    /** @param array<string, scalar|null> $context */
    public function raise(string $type, array $context = []): void;
}
