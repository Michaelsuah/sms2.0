<?php

declare(strict_types=1);

namespace App\Modules\Identity\Mfa;

use App\Support\Notifications\SecurityMessage;
use App\Support\Notifications\SecurityMessenger;
use Illuminate\Support\Facades\Log;
use Throwable;

use function Illuminate\Support\defer;

/**
 * Sends a security NOTICE after the response, and never lets a delivery failure break the user's sign-in or
 * set-up: the failure is logged (purpose only) for monitoring. Codes the user is waiting for are sent directly.
 */
final class SafeSend
{
    public static function after(SecurityMessenger $messenger, SecurityMessage $message): void
    {
        defer(function () use ($messenger, $message) {
            try {
                $messenger->send($message);
            } catch (Throwable $e) {
                Log::error('security.notice_failed', ['purpose' => $message->purpose, 'error' => $e::class]);
            }
        });
    }
}
