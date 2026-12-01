<?php

declare(strict_types=1);

namespace App\Modules\FeatureManagement\Jobs;

use App\Modules\FeatureManagement\Runtime\RuntimeFeatureGate;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Support\ForEachTenant;
use Closure;
use Illuminate\Support\Facades\Log;

/**
 * Scheduled per-school work of a feature (Prompt 08 task 7, §8.7.4): like ForEachTenant, but a school whose state of
 * $featureKey does not allow $kind is skipped, so an inactive module's scheduled tasks never run there.
 */
final class ForEachTenantWithFeature
{
    public function __construct(private readonly ForEachTenant $forEach, private readonly RuntimeFeatureGate $gate) {}

    /**
     * @param  Closure(Tenant): mixed  $work
     * @return list<string> Keys of the schools where the work ran.
     */
    public function run(string $task, string $featureKey, FeatureJobKind $kind, Closure $work): array
    {
        $ran = [];

        $this->forEach->run($task, function (Tenant $tenant) use ($featureKey, $kind, $work, $task, &$ran) {
            if (! $kind->allowedIn($this->gate->stateFor($tenant, $featureKey))) {
                Log::info('features.scheduled_task_skipped', ['task' => $task, 'feature' => $featureKey, 'tenant_key' => $tenant->key]);

                return;
            }

            $work($tenant);
            $ran[] = $tenant->key;
        });

        return $ran;
    }
}
