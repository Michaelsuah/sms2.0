<?php

declare(strict_types=1);

namespace App\Modules\FeatureManagement\Notices;

use App\Modules\Tenancy\Models\Tenant;

/**
 * Delivery of feature notices to a school's administrators (§12.6). Prompt 18 binds the Notification Engine
 * (in-app first, SMS by configuration). Until then LogFeatureNoticeChannel is bound: the notice text is kept in the
 * history and a log line records the dispatch. It does not reach anyone yet (recorded deferral, see the register).
 */
interface FeatureNoticeChannel
{
    /** Runs inside the school's context (SendFeatureNotice), so the recipients can be resolved from its users. */
    public function send(Tenant $tenant, FeatureNotice $notice): void;
}
