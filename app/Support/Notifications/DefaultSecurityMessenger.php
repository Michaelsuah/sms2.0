<?php

declare(strict_types=1);

namespace App\Support\Notifications;

use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;

/** Interim SecurityMessenger until the Notification Engine (Prompt 18): Laravel mail for email, SmsGateway for SMS. */
final class DefaultSecurityMessenger implements SecurityMessenger
{
    public function __construct(private readonly SmsGateway $sms) {}

    public function send(SecurityMessage $message): void
    {
        if ($message->channel === 'sms') {
            $this->sms->send($message->to, $message->text, $message->purpose, SecurityMessage::BILLING);

            return;
        }

        Mail::raw($message->text, function (Message $mail) use ($message) {
            $mail->to($message->to)->subject($message->subject ?? 'AfroLandTech SMS security notice');
        });
    }
}
