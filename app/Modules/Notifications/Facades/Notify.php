<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Facades;

use App\Modules\Notifications\Engine\NotificationEngine;
use App\Modules\Notifications\Engine\NotificationRequest;
use App\Modules\Notifications\Engine\Preview;
use App\Modules\Notifications\Engine\SendOutcome;
use Illuminate\Support\Facades\Facade;

/**
 * The Notification Engine for module code (Prompt 18 task 1: "Notify::send(NotificationRequest)"). Modules call
 * Notify::raise(); a sender's screen calls Notify::send() through SmsSending.
 *
 * @method static string|null raise(NotificationRequest $request)
 * @method static SendOutcome send(NotificationRequest $request)
 * @method static Preview preview(NotificationRequest $request)
 *
 * @see NotificationEngine
 */
final class Notify extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return NotificationEngine::class;
    }
}
