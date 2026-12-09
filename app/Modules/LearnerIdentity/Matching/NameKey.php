<?php

declare(strict_types=1);

namespace App\Modules\LearnerIdentity\Matching;

use Normalizer;

/**
 * Normalization used ONLY to find candidates for a person to review (§10.2.2 C). A key never decides anything: two
 * records with the same key are at most a "possible match", and similar names alone never reuse or merge an identity.
 *
 *  - name key: given and family names, lower case, accents and punctuation removed, tokens sorted, so "Kollie, Musu"
 *    and "Musu Kollie" agree. Middle names are left out (they are often missing or abbreviated).
 *  - surname key: metaphone of the family name, for spelling variants (Kollie / Kolly).
 */
final class NameKey
{
    public static function of(string $first, string $last): string
    {
        $tokens = array_merge(self::tokens($first), self::tokens($last));
        sort($tokens);

        return mb_substr(implode(' ', $tokens), 0, 191);
    }

    /** Key of a full name typed as one string (variations). */
    public static function ofFull(string $full): string
    {
        $tokens = self::tokens($full);
        if (count($tokens) > 2) {
            // Keep the first and last token: "Musu Mary Kollie" → "kollie musu", like the record's own key.
            $tokens = [$tokens[0], $tokens[count($tokens) - 1]];
        }
        sort($tokens);

        return mb_substr(implode(' ', $tokens), 0, 191);
    }

    public static function surname(string $last): string
    {
        $plain = implode('', self::tokens($last));

        return mb_substr(metaphone($plain) ?: $plain, 0, 32);
    }

    public static function initial(string $name): string
    {
        $tokens = self::tokens($name);

        return $tokens === [] ? '' : mb_substr($tokens[0], 0, 1);
    }

    /** @return list<string> */
    public static function tokens(string $value): array
    {
        $value = Normalizer::normalize($value, Normalizer::FORM_D) ?: $value;
        $value = (string) preg_replace('/\p{Mn}+/u', '', $value);
        $value = mb_strtolower($value);
        // Apostrophes join a name rather than split it: "O'Neal" and "ONeal" are the same token.
        $value = (string) preg_replace("/['\x{2019}\x{2018}`]+/u", '', $value);
        $value = (string) preg_replace('/[^a-z0-9]+/', ' ', $value);

        return array_values(array_filter(explode(' ', trim($value)), fn (string $t) => $t !== ''));
    }
}
