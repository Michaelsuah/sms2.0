<?php

declare(strict_types=1);

namespace App\Modules\Classes\Support;

use Carbon\CarbonImmutable;

/** Small shared checks of the Prompt 17 actions: a reason for every assignment change (§10.3.1 audit), a real date. */
final class Reason
{
    public static function require(string $reason, string $field = 'reason'): string
    {
        $reason = trim(preg_replace('/\s+/', ' ', $reason) ?? '');
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 500) {
            throw RecordRefused::fields([$field => 'Give a reason of 5 to 500 characters. It is kept in the history.']);
        }

        return $reason;
    }

    public static function optional(?string $reason): ?string
    {
        $reason = trim(preg_replace('/\s+/', ' ', (string) $reason) ?? '');

        return $reason === '' ? null : mb_substr($reason, 0, 500);
    }

    public static function date(string|CarbonImmutable|null $value, string $field = 'date'): CarbonImmutable
    {
        if ($value instanceof CarbonImmutable) {
            return $value->startOfDay();
        }
        if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1) {
            try {
                $date = CarbonImmutable::createFromFormat('!Y-m-d', $value, 'UTC');
                if ($date !== null && $date->format('Y-m-d') === $value) {
                    return $date;
                }
            } catch (\Throwable) {
                // fall through to the refusal
            }
        }

        throw RecordRefused::fields([$field => 'Enter a valid date.']);
    }
}
