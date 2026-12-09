<?php

declare(strict_types=1);

namespace App\Modules\Students\Support;

/**
 * Liberian phone numbers in E.164 (ADR 0021 §9, IMPL-REC). Accepts +231…, 00231…, 231… or a national number starting
 * with 0, with spaces, dots or dashes. Stores "+231" followed by 7 to 9 digits. Only the country code and the length
 * are checked: the national numbering plan is not in the architecture, so no operator prefix is assumed.
 */
final class LiberianPhone
{
    public static function normalize(?string $input): ?string
    {
        if ($input === null) {
            return null;
        }
        $digits = (string) preg_replace('/[\s().-]+/', '', trim($input));
        if ($digits === '' || preg_match('/^\+?\d+$/', $digits) !== 1) {
            return null;
        }
        $digits = ltrim($digits, '+');
        if (str_starts_with($digits, '00231')) {
            $national = substr($digits, 5);
        } elseif (str_starts_with($digits, '231') && strlen($digits) >= 10) {
            $national = substr($digits, 3);
        } elseif (str_starts_with($digits, '0')) {
            $national = substr($digits, 1);
        } else {
            return null;
        }
        $national = ltrim($national, '0');

        return preg_match('/^\d{7,9}$/', $national) === 1 ? '+231'.$national : null;
    }

    public static function message(): string
    {
        return 'Enter a Liberian phone number, for example 0770 123 456 or +231 77 012 3456.';
    }
}
