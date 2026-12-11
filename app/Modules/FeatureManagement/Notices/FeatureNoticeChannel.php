<?php

declare(strict_types=1);

namespace App\Modules\FeatureManagement\Notices;

use App\Modules\Tenancy\Models\Tenant;

/**
 * Delivery of feature notices to a school's administrators (§12.6). Bound to the Notification Engine (Prompt 18,
 * EngineFeatureNoticeChannel): in-app and email by default, SMS and push if the school chooses (§22). The notice text
 * is also kept in the feature history.
 */
interface FeatureNoticeChannel
{
    /** Runs inside the school's context (SendFeatureNotice), so the recipients can be resolved from its users. */
    public function send(Tenant $tenant, FeatureNotice $notice): void;
}
