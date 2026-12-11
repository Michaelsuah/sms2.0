<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Engine;

use RuntimeException;

/** A plain-language refusal for a sender (no recipients, message too long, SMS not available, too many sends). */
final class NotificationRefused extends RuntimeException {}
