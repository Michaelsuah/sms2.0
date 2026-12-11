<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Jobs;

use App\Modules\Notifications\Engine\DeliveryRunner;
use App\Modules\Notifications\Stores\SchoolStore;
use App\Modules\Tenancy\Jobs\TenantAware;
use App\Modules\Tenancy\Jobs\TenantAwareJob;
use App\Modules\Tenancy\Support\ResolutionPurpose;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Applies one provider delivery report to the school's delivery record (§12.3). The school is the one recorded with the
 * provider message id when the SMS was sent (sms_provider_messages), never one named in the report. Ids only.
 */
final class ApplyDeliveryReport implements ShouldQueue, TenantAwareJob
{
    use Dispatchable, InteractsWithQueue, Queueable, TenantAware;

    public int $tries = 3;

    public function __construct(public readonly string $deliveryId, public readonly bool $delivered, public readonly ?string $code) {}

    public function tenantPurpose(): ResolutionPurpose
    {
        return ResolutionPurpose::Offboarding; // a report for a message sent before suspension still lands (D-24)
    }

    public function handle(DeliveryRunner $runner, SchoolStore $store): void
    {
        $runner->applyReport($store, $this->deliveryId, $this->delivered, $this->code);
    }
}
