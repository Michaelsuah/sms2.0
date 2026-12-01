<?php

declare(strict_types=1);

namespace App\Modules\Authorization\Policies;

/**
 * Feature state in the authorization decision (§8.7.3: "the feature is released ... the school is entitled ... the
 * activation state permits the action"). Implemented by App\Modules\FeatureManagement\Runtime\RuntimeFeatureGate
 * (Prompt 08, ADR 0011). Without the Feature Management module nothing is bound and resolution fails: fail closed.
 */
interface FeatureGate
{
    /** $action is "view", "print" or "export" (allowed in Read-only state) or "write" (a new transaction, §8.7.3, §8.7.4). */
    public function allows(string $featureKey, string $action): bool;
}
