<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Jobs;

use App\Modules\Notifications\Engine\NotificationEngine;
use App\Modules\Notifications\Stores\SchoolStore;
use App\Modules\Tenancy\Jobs\TenantAware;
use App\Modules\Tenancy\Jobs\TenantAwareJob;
use App\Modules\Tenancy\Support\ResolutionPurpose;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Processes one notification request raised in a school (NOT-01): recipients, channels, templates, SMS reservation,
 * deliveries. Carries ids only (TEN-05). Lifecycle notices run with the Offboarding purpose so they still reach a
 * Suspended or Archived school (D-24, §9.10.5); everything else is an ordinary school job.
 */
final class ProcessSchoolNotification implements ShouldQueue, TenantAwareJob
{
    use Dispatchable, InteractsWithQueue, Queueable, TenantAware;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60];

    public function __construct(public readonly string $requestId, public readonly bool $offboarding = false) {}

    public function tenantPurpose(): ResolutionPurpose
    {
        return $this->offboarding ? ResolutionPurpose::Offboarding : ResolutionPurpose::Job;
    }

    public function handle(NotificationEngine $engine, SchoolStore $store): void
    {
        $engine->process($store, $this->requestId);
    }
}
