<?php

declare(strict_types=1);

namespace App\Modules\LearnerIdentity\Matching;

/** Comparison keys of an external identifier (§10.2.2 E): case, spaces and punctuation never decide a difference. */
final class ExternalIdKey
{
    public static function authority(string $authority): string
    {
        return mb_substr(implode(' ', NameKey::tokens($authority)), 0, 120);
    }

    public static function number(string $number): string
    {
        return mb_substr(strtoupper((string) preg_replace('/[^A-Za-z0-9]+/', '', $number)), 0, 64);
    }
}
