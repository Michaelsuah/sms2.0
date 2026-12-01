<?php

declare(strict_types=1);

namespace App\Modules\FeatureManagement\Jobs;

use App\Modules\FeatureManagement\Runtime\RuntimeFeatureGate;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Support\TenantContext;
use Closure;
use Illuminate\Support\Facades\Log;

/**
 * Job middleware (after WithTenantContext): a job whose feature state does not allow its kind is SKIPPED, not run and
 * not retried (§8.7.4 "inactive modules run no background jobs"). The skip is logged with the school key, feature and
 * job class only. Its data is untouched; reactivating the feature lets the module schedule the work again.
 */
final class RequireFeatureForJob
{
    public function handle(object $job, Closure $next): mixed
    {
        if (! $job instanceof FeatureAwareJob) {
            throw new \LogicException($job::class.' uses RequireFeatureForJob but is not a FeatureAwareJob.');
        }

        $tenantId = app(TenantContext::class)->requireTenantId();
        $tenant = Tenant::query()->find($tenantId);
        $state = $tenant === null ? null : app(RuntimeFeatureGate::class)->stateFor($tenant, $job->featureKey());

        if ($state === null || ! $job->featureJobKind()->allowedIn($state)) {
            Log::info('features.job_skipped', [
                'job' => $job::class,
                'feature' => $job->featureKey(),
                'kind' => $job->featureJobKind()->value,
                'state' => $state?->value,
                'tenant_key' => $tenant?->key,
            ]);

            return null;
        }

        return $next($job);
    }
}
