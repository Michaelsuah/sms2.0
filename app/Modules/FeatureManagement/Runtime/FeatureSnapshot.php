<?php

declare(strict_types=1);

namespace App\Modules\FeatureManagement\Runtime;

use Carbon\CarbonImmutable;

/**
 * The effective state of every catalog feature for one school at one moment: release status, production gate,
 * entitlement, activation state, parent and dependency states and the tenant lifecycle already combined (§8.7.3).
 * $validUntil is the next moment an override starts or ends; after it the snapshot is recomputed.
 */
final readonly class FeatureSnapshot
{
    /** @param array<string, FeatureState> $states */
    public function __construct(
        public array $states,
        public ?CarbonImmutable $validUntil,
    ) {}

    public function state(string $featureKey): FeatureState
    {
        return $this->states[$featureKey] ?? FeatureState::Inactive;
    }

    public function isFresh(): bool
    {
        return $this->validUntil === null || CarbonImmutable::now()->lessThan($this->validUntil);
    }

    /** @return array{states: array<string, string>, valid_until: string|null} */
    public function toArray(): array
    {
        return [
            'states' => array_map(fn (FeatureState $s) => $s->value, $this->states),
            'valid_until' => $this->validUntil?->toIso8601String(),
        ];
    }

    /** @param array<mixed> $data */
    public static function fromArray(array $data): ?self
    {
        if (! isset($data['states']) || ! is_array($data['states'])) {
            return null;
        }

        $states = [];
        foreach ($data['states'] as $key => $value) {
            $state = is_string($value) ? FeatureState::tryFrom($value) : null;
            if ($state === null) {
                return null;
            }
            $states[(string) $key] = $state;
        }

        $until = isset($data['valid_until']) && is_string($data['valid_until']) ? CarbonImmutable::parse($data['valid_until']) : null;

        return new self($states, $until);
    }
}
