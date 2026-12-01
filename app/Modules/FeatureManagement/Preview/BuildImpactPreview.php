<?php

declare(strict_types=1);

namespace App\Modules\FeatureManagement\Preview;

use App\Modules\FeatureManagement\Runtime\FeatureState;
use App\Modules\Tenancy\Jobs\TenantAware;
use App\Modules\Tenancy\Jobs\TenantAwareJob;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\Audit\AuditActor;
use App\Support\Audit\AuditDomain;
use App\Support\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Builds the impact preview of a deactivation INSIDE the school (D8-1, ADR 0011 §6): a tenant-aware job resolved for
 * that one school like any other school job (not a cross-tenant reader). It collects the modules' pending items and
 * counts affected users, and stores only the minimal summary for the platform administrator, keyed to this school.
 * The payload carries IDs and keys only (P04-F6).
 */
final class BuildImpactPreview implements ShouldQueue, TenantAwareJob
{
    use Dispatchable, InteractsWithQueue, Queueable, TenantAware;

    public int $tries = 1;

    public function __construct(
        public readonly string $previewId,
        public readonly string $featureKey,
        public readonly string $target,
    ) {}

    public function handle(ImpactAnalyzer $analyzer, PendingItemsRegistry $registry, PreviewStore $store, AuditLogger $audit): void
    {
        // The school can see that AfroLandTech looked at its pending work and user counts (SEC8-S2, §9.2.1 "audited").
        $audit->record('features.impact_preview_built', null, after: ['feature' => $this->featureKey, 'target' => $this->target, 'preview_id' => $this->previewId],
            domain: AuditDomain::School, actor: AuditActor::system('AfroLandTech feature management'));

        $tenant = Tenant::query()->findOrFail($this->tenantId);
        $features = $analyzer->stoppingWith($this->featureKey);

        $pending = [];
        foreach ($registry->collect($features) as $ref => $entry) {
            $pending[$ref] = $entry['item']->toArray();
        }

        $store->put(new ImpactPreview(
            id: $this->previewId,
            tenantId: $tenant->id,
            featureKey: $this->featureKey,
            features: $features,
            pendingItems: $pending,
            activeDependents: $analyzer->blockingDependents($tenant, $this->featureKey, FeatureState::from($this->target)),
            affectedUsers: $analyzer->affectedUsers($features),
            computedAt: CarbonImmutable::now(),
            target: $this->target,
        ));
    }
}
