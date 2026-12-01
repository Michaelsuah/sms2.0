<?php

declare(strict_types=1);

namespace App\Modules\FeatureManagement\Jobs;

use App\Modules\Tenancy\Jobs\TenantAware;
use App\Modules\Tenancy\Jobs\WithTenantContext;

/**
 * Implements FeatureAwareJob's middleware: resolve the school first (WithTenantContext), then check the feature
 * (RequireFeatureForJob). A job that defines its own middleware() must keep both, in this order. Regular kind by
 * default; retention and export jobs override featureJobKind().
 */
trait FeatureAware
{
    use TenantAware;

    public function featureJobKind(): FeatureJobKind
    {
        return FeatureJobKind::Regular;
    }

    /** @return list<object> */
    public function middleware(): array
    {
        return [new WithTenantContext, new RequireFeatureForJob];
    }
}
