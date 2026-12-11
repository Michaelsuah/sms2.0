<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Engine;

use App\Integrations\Sms\DeliveryReport;
use App\Integrations\Sms\SmsProvider;
use App\Modules\Notifications\Jobs\ApplyDeliveryReport;
use App\Modules\Notifications\Stores\PlatformStore;
use App\Modules\SmsCredits\Models\ProviderMessage;
use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;

/**
 * Receives provider delivery reports (§12.3) after the webhook signature is checked. The central provider-message row
 * says which school and delivery a report belongs to; an unknown id is ignored. Each report is applied once.
 */
final class DeliveryReports
{
    public function __construct(private readonly DeliveryRunner $runner, private readonly PlatformStore $platform) {}

    /** @param list<DeliveryReport> $reports @return int reports applied */
    public function receive(SmsProvider $provider, array $reports): int
    {
        $applied = 0;
        foreach (array_slice($reports, 0, 500) as $report) {
            $status = $report->delivered ? ProviderMessage::DELIVERED : ProviderMessage::UNDELIVERED;
            $updated = ProviderMessage::query()->where('provider', $provider->key())->where('provider_message_id', $report->providerMessageId)
                ->where('status', ProviderMessage::ACCEPTED)->update(['status' => $status, 'reported_at' => CarbonImmutable::now(), 'updated_at' => CarbonImmutable::now()]);
            if ($updated !== 1) {
                continue; // unknown, or already reported
            }
            $message = ProviderMessage::query()->where('provider', $provider->key())->where('provider_message_id', $report->providerMessageId)->firstOrFail();
            $code = $report->errorCode === null ? null : mb_substr(preg_replace('/[^A-Za-z0-9_.:-]/', '', $report->errorCode) ?? '', 0, 64);
            if ($message->tenant_id === null) {
                $this->runner->applyReport($this->platform, (string) $message->delivery_id, $report->delivered, $code);
            } else {
                $tenant = Tenant::query()->find($message->tenant_id);
                if ($tenant !== null) {
                    dispatch((new ApplyDeliveryReport((string) $message->delivery_id, $report->delivered, $code))->forTenant($tenant)->onQueue('notifications'));
                }
            }
            $applied++;
        }

        return $applied;
    }
}
