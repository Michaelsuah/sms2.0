<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Jobs;

use App\Modules\Tenancy\Exceptions\MissingTenantContext;
use App\Modules\Tenancy\Exceptions\TenantNotResolved;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Support\TenantDatabaseResolver;
use Closure;

/**
 * Job middleware: resolves the job's school before handle() and clears it afterwards (TEN-05). A job without a
 * school, or for a school that no longer exists, fails. It never runs against "whatever is connected".
 */
final class WithTenantContext
{
    public function handle(object $job, Closure $next): mixed
    {
        if (! $job instanceof TenantAwareJob) {
            throw new \LogicException($job::class.' uses WithTenantContext but is not a TenantAwareJob.');
        }

        $tenantId = $job->tenantId() ?? throw MissingTenantContext::forJob($job::class);
        $tenant = Tenant::query()->find($tenantId) ?? throw new TenantNotResolved;

        return app(TenantDatabaseResolver::class)->run($tenant, $job->tenantPurpose(), fn () => $next($job));
    }
}
