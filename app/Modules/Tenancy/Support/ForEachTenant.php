<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Support;

use App\Modules\Tenancy\Exceptions\CrossTenantAccessDenied;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\TenantDatabaseStatus;
use App\Modules\Tenancy\Models\TenantStatus;
use Closure;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Runs scheduled work once per school, explicitly, one school at a time (TEN-05, ADR 0008). Each school gets its own
 * resolved context; nothing is carried from one school to the next, and every run is logged with the school key.
 * Only schools whose status allows normal access and whose database is ready are visited. A failure in one school
 * is logged and does not stop the others; the run reports it at the end.
 */
final class ForEachTenant
{
    public function __construct(private readonly TenantDatabaseResolver $resolver, private readonly TenantContext $context) {}

    /**
     * @param  Closure(Tenant): mixed  $work
     * @return list<string> The keys of the schools visited.
     */
    public function run(string $task, Closure $work): array
    {
        if ($this->context->raw() !== null) {
            throw new CrossTenantAccessDenied('ForEachTenant runs from a platform context, never inside a school.');
        }

        $visited = [];
        $failed = [];

        $tenants = Tenant::query()
            ->whereIn('status', array_map(fn (TenantStatus $s) => $s->value, array_filter(TenantStatus::cases(), fn (TenantStatus $s) => $s->allowsNormalAccess())))
            ->whereHas('database', fn ($q) => $q->where('status', TenantDatabaseStatus::Ready->value))
            ->orderBy('id')
            ->get();

        foreach ($tenants as $tenant) {
            Log::info('tenancy.for_each', ['task' => $task, 'tenant_key' => $tenant->key]);

            try {
                $this->resolver->run($tenant, ResolutionPurpose::Scheduler, fn () => $work($tenant));
                $visited[] = $tenant->key;
            } catch (Throwable $e) {
                $failed[] = $tenant->key;
                Log::error('tenancy.for_each_failed', ['task' => $task, 'tenant_key' => $tenant->key, 'error' => $e::class]);
            }
        }

        if ($failed !== []) {
            throw new RuntimeException("{$task} failed for ".count($failed).' school(s): '.implode(', ', $failed));
        }

        return $visited;
    }
}
