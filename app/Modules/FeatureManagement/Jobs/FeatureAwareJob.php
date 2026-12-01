<?php

declare(strict_types=1);

namespace App\Modules\FeatureManagement\Jobs;

use App\Modules\Tenancy\Jobs\TenantAwareJob;

/**
 * A school job that belongs to a feature (Prompt 08 task 7, §8.7.4, FEA-04). Implement it with the FeatureAware
 * trait: the queue then skips the job when the feature's state does not allow its kind for that school
 * (RequireFeatureForJob), and scheduled per-school work goes through ForEachTenantWithFeature.
 * tests/Arch/FeatureAwareJobsTest.php checks every implementation keeps both middleware.
 */
interface FeatureAwareJob extends TenantAwareJob
{
    public function featureKey(): string;

    public function featureJobKind(): FeatureJobKind;
}
