<?php

declare(strict_types=1);

namespace App\Modules\Authorization\Policies;

/**
 * The feature-state stub until Prompt 08 (§8.7.3, security plan §2.3 / SN-03). It DENIES every feature, so no route is
 * ever open because the feature check is missing. The only exception is the explicit allow-list
 * config('alt.authorization.feature_test_allow_list'), honoured ONLY in the testing environment, so policy tests can
 * exercise permission and scope. Tracked in the execution register as "wired in 08"; it is not a finished feature check.
 */
final class FailClosedFeatureGate implements FeatureGate
{
    public function allows(string $featureKey, string $action): bool
    {
        if (! app()->environment('testing')) {
            return false;
        }

        return in_array($featureKey, (array) config('alt.authorization.feature_test_allow_list'), true);
    }
}
