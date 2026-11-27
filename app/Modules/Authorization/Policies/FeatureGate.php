<?php

declare(strict_types=1);

namespace App\Modules\Authorization\Policies;

/**
 * Feature state in the authorization decision (§8.7.3: "the feature is released ... the school is entitled ... the
 * activation state permits the action"). Prompt 08 builds the feature catalog, entitlements and activation states and
 * binds the real implementation. Until then FailClosedFeatureGate is bound.
 */
interface FeatureGate
{
    /** $action is "view" (allowed in Read-only state) or "write" (a new transaction, §8.7.3, §8.7.4). */
    public function allows(string $featureKey, string $action): bool;
}
