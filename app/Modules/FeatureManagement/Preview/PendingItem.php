<?php

declare(strict_types=1);

namespace App\Modules\FeatureManagement\Preview;

/**
 * One pending item a module reports before deactivation (§8.7.4: unposted payroll runs, open purchase requests,
 * scheduled SMS, scheduled live classes). D8-1: only what an administrator needs to decide, never personal data:
 * the type, an opaque reference (the record's ID in the school database) and a short label such as
 * "Payroll run March 2027 (not posted)". Labels must not contain names, phone numbers or message text.
 */
final readonly class PendingItem
{
    public function __construct(
        public string $featureKey,
        public string $type,
        public string $reference,
        public string $label,
    ) {}

    /** Stable key of the item in a preview and in the resolutions an administrator submits. */
    public function ref(): string
    {
        return $this->type.':'.$this->reference;
    }

    /** @return array{feature: string, type: string, reference: string, label: string} */
    public function toArray(): array
    {
        return ['feature' => $this->featureKey, 'type' => $this->type, 'reference' => $this->reference, 'label' => mb_substr($this->label, 0, 160)];
    }
}
