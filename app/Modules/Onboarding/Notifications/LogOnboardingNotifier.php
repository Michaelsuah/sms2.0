<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Notifications;

use App\Modules\Onboarding\Models\OnboardingRecord;
use Illuminate\Support\Facades\Log;

/**
 * Interim notifier until Prompt 18 (D12-3, recorded deferral: no status notice reaches a person yet). Logs the
 * reference and the event only, never a contact. Keeps the events of this process so tests can read them.
 */
final class LogOnboardingNotifier implements OnboardingNotifier
{
    /** @var list<array{reference: string, event: string}> */
    private array $sent = [];

    public function statusChanged(OnboardingRecord $record, string $event): void
    {
        $this->sent[] = ['reference' => $record->reference, 'event' => $event];
        $this->sent = array_slice($this->sent, -100); // a long-running worker never grows this without bound
        Log::info('onboarding.notice_logged', ['reference' => $record->reference, 'event' => $event]);
    }

    /** @return list<array{reference: string, event: string}> */
    public function sent(): array
    {
        return $this->sent;
    }
}
