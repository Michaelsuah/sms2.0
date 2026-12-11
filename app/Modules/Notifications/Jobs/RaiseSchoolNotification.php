<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Jobs;

use App\Modules\Notifications\Engine\NotificationEngine;
use App\Modules\Notifications\Engine\NotificationRequest;
use App\Modules\Tenancy\Jobs\TenantAware;
use App\Modules\Tenancy\Jobs\TenantAwareJob;
use App\Modules\Tenancy\Support\ResolutionPurpose;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Records a school notification raised from central code (a lifecycle notice, an SMS credit alert) inside that school's
 * database, through the resolver (§9). The payload is encrypted on the queue. Lifecycle notices use the Offboarding
 * purpose so a Suspended or Archived school still receives them (D-24, §9.10.5).
 */
final class RaiseSchoolNotification implements ShouldBeEncrypted, ShouldQueue, TenantAwareJob
{
    use Dispatchable, InteractsWithQueue, Queueable, TenantAware;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60];

    public function __construct(public readonly NotificationRequest $request, public readonly bool $offboarding = false) {}

    public function tenantPurpose(): ResolutionPurpose
    {
        return $this->offboarding ? ResolutionPurpose::Offboarding : ResolutionPurpose::Job;
    }

    public function handle(NotificationEngine $engine): void
    {
        $engine->raise($this->request);
    }
}
