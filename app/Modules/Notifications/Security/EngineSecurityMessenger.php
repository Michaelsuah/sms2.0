<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Security;

use App\Modules\Notifications\Sms\SegmentCalculator;
use App\Modules\SmsCredits\Ledger\CreditLedger;
use App\Modules\SmsCredits\Ledger\ReservationRequest;
use App\Modules\SmsCredits\Models\Billing;
use App\Support\Notifications\SecurityMessage;
use App\Support\Notifications\SecurityMessenger;
use Illuminate\Support\Str;

/**
 * Security messages (sign-in codes, password reset and activation links, notices that a second factor was reset) through
 * the Notification Engine (Prompt 18 task 10; Prompt 06 A19). SMS is charged to the AfroLandTech platform account with
 * billing platform_security and is never refused for lack of credits (D6-3, D18-2). The text holds a code or a link,
 * so it is never stored: it travels only in the encrypted queue payload, and the ledger keeps quantities only. Sent on
 * the priority queue so a person waiting for a code gets it first.
 */
final class EngineSecurityMessenger implements SecurityMessenger
{
    public function __construct(private readonly CreditLedger $ledger, private readonly SegmentCalculator $segments) {}

    public function send(SecurityMessage $message): void
    {
        $reservationId = null;
        $segments = 0;
        if ($message->channel === 'sms') {
            $segments = max(1, $this->segments->count($message->text)->segments);
            $reservationId = $this->ledger->reserve(new ReservationRequest(null, (string) Str::ulid(), Billing::PlatformSecurity, 'security', $segments))->id;
        }

        dispatch((new SendSecurityMessage($message->channel, $message->to, $message->text, $message->subject, $message->purpose, $reservationId, $segments))
            ->onQueue('notifications-priority'));
    }
}
