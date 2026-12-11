<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Jobs;

use App\Modules\Notifications\Engine\DeliveryRunner;
use App\Modules\Notifications\Stores\SchoolStore;
use App\Modules\Tenancy\Jobs\TenantAware;
use App\Modules\Tenancy\Jobs\TenantAwareJob;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Support\ResolutionPurpose;
use App\Modules\Tenancy\Support\TenantDatabaseResolver;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Throwable;

/**
 * Sends one delivery of a school notification (§12.2 per-channel queue; §12.3 retry policy). Retries a provider outage
 * with backoff (alt.sms.retry_backoff); on the last try the failure is final and the credits are released (D-30).
 * Carries the delivery id only: never a number or text.
 */
final class SendSchoolDelivery implements ShouldQueue, TenantAwareJob
{
    use Dispatchable, InteractsWithQueue, Queueable, TenantAware;

    public function __construct(public readonly string $deliveryId, public readonly bool $offboarding = false) {}

    public function tenantPurpose(): ResolutionPurpose
    {
        return $this->offboarding ? ResolutionPurpose::Offboarding : ResolutionPurpose::Job;
    }

    public function tries(): int
    {
        return count((array) config('alt.sms.retry_backoff')) + 1;
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return array_map('intval', (array) config('alt.sms.retry_backoff'));
    }

    public function handle(DeliveryRunner $runner, SchoolStore $store): void
    {
        $runner->run($store, $this->deliveryId, $this->attempts() >= $this->tries());
    }

    /**
     * The queue gave up (an exception other than a provider outage, or a killed worker): the delivery is completed as
     * sent if the provider had accepted it, otherwise failed with its credits released (DeliveryRunner::giveUp). Runs
     * in this school's own context, which the queue does not set for failed().
     */
    public function failed(?Throwable $e): void
    {
        $tenant = $this->tenantId === null ? null : Tenant::query()->find($this->tenantId);
        if ($tenant === null) {
            return;
        }
        app(TenantDatabaseResolver::class)->run($tenant, $this->tenantPurpose(),
            fn () => app(DeliveryRunner::class)->giveUp(app(SchoolStore::class), $this->deliveryId, 'gave_up'));
    }
}
