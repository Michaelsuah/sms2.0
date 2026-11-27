<?php

declare(strict_types=1);

namespace App\Modules\Identity\Passwords;

use Closure;
use Illuminate\Validation\Rules\Password;

/**
 * The platform password policy (AUT-01, §18.3; values IMPL-REC, Q-072): at least 10 characters, not on the local
 * list of common passwords, and not in a known breach (Laravel Password::uncompromised(), a k-anonymity range
 * query that sends only 5 hash characters). If the breach service cannot be reached, Laravel's check passes and the
 * local list still applies: the offline-safe fallback.
 */
final class PasswordPolicy
{
    /** @return list<mixed> Validation rules for a new password. */
    public static function rules(): array
    {
        $password = Password::min((int) config('alt.auth.password.min_length'))->max(128);

        if ((bool) config('alt.auth.password.breach_check_remote')) {
            $password = $password->uncompromised();
        }

        return ['required', 'string', 'confirmed', $password, self::notCommon()];
    }

    public static function isCommon(string $password): bool
    {
        static $list = null;

        if ($list === null) {
            $lines = file(base_path((string) config('alt.auth.password.local_denylist')), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
            $list = array_fill_keys(array_filter($lines, fn (string $l) => ! str_starts_with($l, '#')), true);
        }

        return isset($list[mb_strtolower($password)]);
    }

    private static function notCommon(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (is_string($value) && self::isCommon($value)) {
                $fail('This password is too common. Choose a longer phrase that only you would use.');
            }
        };
    }
}
