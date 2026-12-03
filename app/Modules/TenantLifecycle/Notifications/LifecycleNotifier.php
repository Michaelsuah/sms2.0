<?php

declare(strict_types=1);

namespace App\Modules\TenantLifecycle\Notifications;

use App\Modules\TenantLifecycle\Models\LifecycleNotice;

/**
 * External delivery (SMS / email) of lifecycle and export notices to the school's administrators and Principal
 * (D-24, D-46). The Notification Engine (Prompt 18) rebinds this contract and resolves the recipients inside the
 * school. Until then the bound LogLifecycleNotifier only records the hand-over; the notice is already visible in-app on
 * the school's offboarding page. A delivery failure never blocks or rolls back the lifecycle action (NOT-01).
 */
interface LifecycleNotifier
{
    public function deliver(LifecycleNotice $notice): void;
}
