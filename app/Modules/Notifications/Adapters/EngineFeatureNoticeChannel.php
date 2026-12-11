<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Adapters;

use App\Modules\FeatureManagement\Notices\FeatureNotice;
use App\Modules\FeatureManagement\Notices\FeatureNoticeChannel;
use App\Modules\Notifications\Catalog\NotificationTypes;
use App\Modules\Notifications\Engine\NotificationEngine;
use App\Modules\Notifications\Engine\NotificationRequest;
use App\Modules\Notifications\Recipients\RecipientSpec;
use App\Modules\Tenancy\Models\Tenant;

/**
 * Feature state notices to the school's administrators (§8.7.4, FEA-04) through the Notification Engine. Runs inside
 * the school's context (SendFeatureNotice), so the request is recorded in the school's database. One per change.
 */
final class EngineFeatureNoticeChannel implements FeatureNoticeChannel
{
    public function __construct(private readonly NotificationEngine $engine) {}

    public function send(Tenant $tenant, FeatureNotice $notice): void
    {
        $this->engine->raise(new NotificationRequest(NotificationTypes::FEATURE_NOTICE, [RecipientSpec::group('holders', ['roles' => ['school_administrator']])],
            'features', ['feature' => $notice->featureName, 'summary' => $notice->summary()], idempotencyKey: 'feature-notice:'.$notice->historyId,
            sourceType: 'feature_state_change', sourceId: $notice->historyId));
    }
}
