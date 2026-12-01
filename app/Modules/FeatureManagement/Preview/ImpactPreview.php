<?php

declare(strict_types=1);

namespace App\Modules\FeatureManagement\Preview;

use Carbon\CarbonImmutable;

/**
 * The impact preview shown before a deactivation (§8.7.4, FEA-04): pending items, dependent modules and affected
 * users. D8-1: computed inside the school by BuildImpactPreview and kept only as counts, short labels and opaque
 * references; it is kept in the cache for a short time and copied into the history row when the change is confirmed.
 */
final readonly class ImpactPreview
{
    /**
     * @param  list<string>  $features  The feature and its centrally activated descendants that stop with it
     * @param  array<string, array{feature: string, type: string, reference: string, label: string}>  $pendingItems
     * @param  array<string, string>  $activeDependents  key => name: other features that rely on it and are active (blocking)
     */
    public function __construct(
        public string $id,
        public string $tenantId,
        public string $featureKey,
        public array $features,
        public array $pendingItems,
        public array $activeDependents,
        public int $affectedUsers,
        public CarbonImmutable $computedAt,
        public string $target = '',
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenantId,
            'feature_key' => $this->featureKey,
            'features' => $this->features,
            'pending_items' => $this->pendingItems,
            'active_dependents' => $this->activeDependents,
            'affected_users' => $this->affectedUsers,
            'computed_at' => $this->computedAt->toIso8601String(),
            'target' => $this->target,
        ];
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            (string) $data['id'], (string) $data['tenant_id'], (string) $data['feature_key'],
            array_values((array) $data['features']), (array) $data['pending_items'], (array) $data['active_dependents'],
            (int) $data['affected_users'], CarbonImmutable::parse((string) $data['computed_at']), (string) ($data['target'] ?? ''),
        );
    }

    /** Summary stored in the history row (no labels beyond the module's short ones). */
    public function summary(): array
    {
        return [
            'pending_items' => count($this->pendingItems),
            'pending_by_type' => array_count_values(array_map(fn (array $i) => $i['type'], $this->pendingItems)),
            'active_dependents' => array_keys($this->activeDependents),
            'affected_users' => $this->affectedUsers,
            'features' => $this->features,
            'computed_at' => $this->computedAt->toIso8601String(),
        ];
    }
}
