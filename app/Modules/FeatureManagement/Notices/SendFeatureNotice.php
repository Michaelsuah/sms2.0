<?php

declare(strict_types=1);

namespace App\Modules\FeatureManagement\Notices;

use App\Modules\FeatureManagement\Catalog\CatalogRepository;
use App\Modules\FeatureManagement\Models\TenantFeatureStateChange;
use App\Modules\Tenancy\Jobs\TenantAware;
use App\Modules\Tenancy\Jobs\TenantAwareJob;
use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Queued notice of one activation-state change to the school's administrators (§8.7.4, §12.6, AC3). Tenant-aware:
 * it runs in that school's context. Appends a notice_sent history row.
 */
final class SendFeatureNotice implements ShouldQueue, TenantAwareJob
{
    use Dispatchable, InteractsWithQueue, Queueable, TenantAware;

    public int $tries = 3;

    public function __construct(public readonly string $historyId) {}

    public function handle(FeatureNoticeChannel $channel, CatalogRepository $catalog): void
    {
        $tenant = Tenant::query()->findOrFail($this->tenantId);
        $change = TenantFeatureStateChange::query()->where('tenant_id', $tenant->id)->findOrFail($this->historyId);

        if ($change->to_state === null) {
            return;
        }

        $notice = new FeatureNotice(
            historyId: $change->id,
            featureKey: $change->feature_key,
            featureName: $catalog->find($change->feature_key)->name ?? $change->feature_key,
            from: $change->from_state,
            to: $change->to_state,
            effectiveAt: $change->occurred_at,
            reason: $change->reason,
        );

        $channel->send($tenant, $notice);

        TenantFeatureStateChange::query()->create([
            'tenant_id' => $tenant->id,
            'feature_key' => $change->feature_key,
            'event' => TenantFeatureStateChange::NOTICE_SENT,
            'from_state' => null,
            'to_state' => $change->to_state,
            'actor_id' => null,
            'actor_display' => 'System',
            'reason' => 'Notice to school administrators for change '.$change->id,
            'notice_summary' => $notice->summary(),
            'occurred_at' => CarbonImmutable::now(),
        ]);
    }
}
