<?php

declare(strict_types=1);

namespace App\Modules\Identity\Support;

/**
 * Keyed one-way hashes (HMAC-SHA256 with a key derived from APP_KEY per purpose). Used for IP addresses (Q-078:
 * IPs only as keyed hashes), reset tokens, SMS codes, recovery codes and throttle keys. A database leak does not
 * reveal them, and a value hashed for one purpose cannot be matched against another purpose's hashes.
 */
final class Keyed
{
    public static function hash(string $purpose, string $value): string
    {
        $key = hash_hmac('sha256', 'alt.identity.'.$purpose, (string) config('app.key'));

        return hash_hmac('sha256', $value, $key);
    }

    public static function ip(?string $ip): ?string
    {
        return $ip === null || $ip === '' ? null : self::hash('ip', $ip);
    }

    public static function equals(string $known, string $purpose, string $value): bool
    {
        return hash_equals($known, self::hash($purpose, $value));
    }
}
