<?php

declare(strict_types=1);

namespace Tests\Fixtures\Tenancy;

use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Support\ResolutionPurpose;
use App\Modules\Tenancy\Support\TenantDatabaseResolver;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;

/** A badly behaved job for the worker test: it opens a school and never closes it. */
final class LeaveSchoolOpenJob implements ShouldQueue
{
    use Dispatchable;
    use Queueable;

    public function __construct(public readonly string $tenantId) {}

    public function handle(TenantDatabaseResolver $resolver): void
    {
        $resolver->activate(Tenant::query()->findOrFail($this->tenantId), ResolutionPurpose::Job);
    }
}
