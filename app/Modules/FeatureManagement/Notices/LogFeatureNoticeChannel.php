<?php

declare(strict_types=1);

namespace App\Modules\FeatureManagement\Notices;

use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\Log;

/**
 * Interim channel until the Notification Engine (Prompt 18): logs that the notice was dispatched (school key, feature,
 * new state). The full text is in the activation history. Fake channel per Prompt 08 task 5; NOT a delivered
 * notification.
 */
final class LogFeatureNoticeChannel implements FeatureNoticeChannel
{
    public function send(Tenant $tenant, FeatureNotice $notice): void
    {
        Log::info('features.notice_dispatched', [
            'tenant_key' => $tenant->key,
            'feature' => $notice->featureKey,
            'to_state' => $notice->to->value,
            'history_id' => $notice->historyId,
            'channel' => 'interim-log',
        ]);
    }
}
