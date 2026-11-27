<?php

declare(strict_types=1);

namespace App\Support\Errors;

use Throwable;
use WeakMap;

/**
 * Gives each reported exception a short reference number (SEC-09, §30.3). The same number is written to the log
 * and shown to the user, so support can find the details without the user ever seeing them.
 * Format: ERR- followed by 10 characters from an alphabet without look-alikes (no 0/O, 1/I/L).
 */
final class ErrorReferences
{
    private const ALPHABET = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    /** @var WeakMap<Throwable, string> */
    private WeakMap $references;

    public function __construct()
    {
        $this->references = new WeakMap;
    }

    public function for(Throwable $e): string
    {
        return $this->references[$e] ??= self::generate();
    }

    public static function generate(): string
    {
        $reference = 'ERR-';
        for ($i = 0; $i < 10; $i++) {
            $reference .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        return $reference;
    }

    public static function isValid(string $reference): bool
    {
        return preg_match('/^ERR-['.self::ALPHABET.']{10}$/', $reference) === 1;
    }
}
