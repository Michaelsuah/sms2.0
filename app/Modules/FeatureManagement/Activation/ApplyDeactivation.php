<?php

declare(strict_types=1);

namespace App\Modules\FeatureManagement\Activation;

use App\Modules\FeatureManagement\Preview\ImpactAnalyzer;
use App\Modules\FeatureManagement\Preview\PendingItemsRegistry;
use App\Modules\FeatureManagement\Runtime\FeatureState;
use App\Modules\Tenancy\Jobs\TenantAware;
use App\Modules\Tenancy\Jobs\TenantAwareJob;
use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Applies a deactivation INSIDE the school (D8-1, §8.7.4, FEA-04). It re-reads the pending items now, because work
 * may have been completed or added since the preview:
 *   - an item that is no longer pending was completed in the school (recorded as "completed");
 *   - an item decided "cancel" is cancelled through its module with the administrator's reason;
 *   - an item decided "carry" stays as it is (Read-only target only);
 *   - an item nobody decided on BLOCKS the change (recorded in the history), except for a scheduled run, which carries
 *     it into Read-only instead (an Inactive target then becomes Read-only, recorded), and a bulk Read-only change,
 *     which carries every item. Nothing is silently dropped. No record of the module is deleted.
 * Only then is the new state recorded (ActivationService::recordDeactivation): history, audit, cache, notice.
 */
final class ApplyDeactivation implements ShouldQueue, TenantAwareJob
{
    use Dispatchable, InteractsWithQueue, Queueable, TenantAware;

    public int $tries = 1;

    /**
     * @param  array<string, array{action?: string, reason?: string, label?: string}>  $resolutions
     * @param  array<string, mixed>|null  $impact
     */
    public function __construct(
        public readonly string $featureKey,
        public readonly string $target,
        public readonly string $reason,
        public readonly array $resolutions,
        public readonly ?string $actorId,
        public readonly ?array $impact,
        public readonly ?string $batchId,
        public readonly bool $carryAll,
        public readonly bool $fallbackToReadOnly,
    ) {}

    public function handle(ActivationService $service, ImpactAnalyzer $analyzer, PendingItemsRegistry $registry): void
    {
        $tenant = Tenant::query()->findOrFail($this->tenantId);
        $target = FeatureState::from($this->target);
        $features = $analyzer->stoppingWith($this->featureKey);
        $current = $registry->collect($features);

        $unresolved = [];
        foreach ($current as $ref => $entry) {
            $action = $this->resolutions[$ref]['action'] ?? null;
            if ($action === 'cancel' || ($action === 'carry' && $target === FeatureState::ReadOnly)) {
                continue;
            }
            if ($this->carryAll && $target === FeatureState::ReadOnly) {
                continue;
            }
            $unresolved[$ref] = $entry['item']->label;
        }

        $outcome = [];
        if ($unresolved !== []) {
            if (! $this->fallbackToReadOnly) {
                $service->recordBlocked($tenant, $this->featureKey,
                    'Not deactivated: '.count($unresolved).' pending item(s) have no decision (completed, cancelled with a reason, or carried into Read-only): '.implode('; ', $unresolved),
                    $this->actorId, $this->impact);

                return;
            }

            // A scheduled run never drops work: undecided items are carried, so the target becomes Read-only.
            $target = FeatureState::ReadOnly;
            foreach ($unresolved as $ref => $label) {
                $outcome[$ref] = ['action' => 'carried', 'label' => $label, 'note' => 'New since scheduling; carried into Read-only'];
            }
        }

        $blocking = $analyzer->blockingDependents($tenant, $this->featureKey, $target);
        if ($blocking !== []) {
            $service->recordBlocked($tenant, $this->featureKey, 'Not deactivated: these features rely on it and must be changed first: '.implode('; ', $blocking), $this->actorId, $this->impact);

            return;
        }

        foreach ($current as $ref => $entry) {
            if (isset($outcome[$ref])) {
                continue;
            }
            $decision = $this->resolutions[$ref] ?? ['action' => 'carry'];
            if (($decision['action'] ?? null) === 'cancel') {
                $entry['provider']->cancel($entry['item'], (string) ($decision['reason'] ?? $this->reason));
                $outcome[$ref] = ['action' => 'cancelled', 'reason' => (string) ($decision['reason'] ?? $this->reason), 'label' => $entry['item']->label];
            } else {
                $outcome[$ref] = ['action' => 'carried', 'label' => $entry['item']->label];
            }
        }

        // Items in the administrator's decisions that are no longer pending were completed in the school.
        foreach ($this->resolutions as $ref => $decision) {
            if (! isset($current[$ref])) {
                $outcome[$ref] = ['action' => 'completed', 'label' => (string) ($decision['label'] ?? $ref)];
            }
        }

        $impact = $this->impact ?? [
            'pending_items' => count($current),
            'affected_users' => $analyzer->affectedUsers($features),
            'features' => $features,
            'computed_at' => CarbonImmutable::now()->toIso8601String(),
        ];

        $reason = $target->value !== $this->target ? $this->reason.' (Read-only instead of Inactive: new pending items were carried)' : $this->reason;
        $service->recordDeactivation($tenant, $this->featureKey, $target, $reason, $this->actorId, $impact, $outcome, $this->batchId);
    }
}
