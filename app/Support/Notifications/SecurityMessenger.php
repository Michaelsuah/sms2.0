<?php

declare(strict_types=1);

namespace App\Support\Notifications;

/**
 * Sends security messages (Prompt 06). The central Notification Engine of Prompt 18 rebinds this contract; until
 * then email goes through Laravel mail and SMS through the SmsGateway, which is the FakeSmsGateway (no real SMS is
 * sent until the Orange adapter exists, EV-10).
 */
interface SecurityMessenger
{
    public function send(SecurityMessage $message): void;
}
