<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Engine;

/** The four channels, in the §12.1 priority order: SMS, push, in-app, email. */
enum Channel: string
{
    case Sms = 'sms';
    case Push = 'push';
    case InApp = 'in_app';
    case Email = 'email';

    public function label(): string
    {
        return match ($this) {
            self::Sms => 'SMS',
            self::Push => 'Push notification',
            self::InApp => 'In-app notice',
            self::Email => 'Email',
        };
    }

    /** @param list<string> $values @return list<self> in §12.1 priority order */
    public static function ordered(array $values): array
    {
        return array_values(array_filter(self::cases(), fn (self $c) => in_array($c->value, $values, true)));
    }
}
