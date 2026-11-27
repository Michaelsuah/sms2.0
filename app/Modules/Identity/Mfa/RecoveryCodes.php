<?php

declare(strict_types=1);

namespace App\Modules\Identity\Mfa;

use App\Modules\Identity\Contracts\Identity;
use App\Modules\Identity\Support\Keyed;
use Carbon\CarbonImmutable;

/**
 * Recovery codes (§18.5 "recovery codes issued once"): 10 by default, shown once, stored only as keyed hashes,
 * each usable once. Issuing a new set removes the old one.
 */
final class RecoveryCodes
{
    private const PURPOSE = 'recovery_code';

    private const ALPHABET = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    /** @return list<string> The plain codes, to be shown to the user once and never stored. */
    public function issue(Identity $user): array
    {
        $user->recoveryCodes()->delete();
        $codes = [];

        for ($i = 0; $i < (int) config('alt.auth.mfa.recovery_codes'); $i++) {
            // 10 characters from a 31-symbol alphabet without look-alikes (no 0/O, 1/I/L): about 50 bits each.
            $raw = '';
            for ($c = 0; $c < 10; $c++) {
                $raw .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
            $code = substr($raw, 0, 5).'-'.substr($raw, 5, 5);
            $codes[] = $code;
            $user->recoveryCodes()->create([
                'code_hash' => Keyed::hash(self::PURPOSE, self::normalise($code)),
                'created_at' => CarbonImmutable::now('UTC'),
            ]);
        }

        return $codes;
    }

    /** Uses the code if it is one of the user's unused codes. */
    public function consume(Identity $user, string $code): bool
    {
        $hash = Keyed::hash(self::PURPOSE, self::normalise($code));

        $used = $user->recoveryCodes()
            ->where('code_hash', $hash)
            ->whereNull('used_at')
            ->update(['used_at' => CarbonImmutable::now('UTC')]);

        return $used === 1;
    }

    public function remaining(Identity $user): int
    {
        return $user->recoveryCodes()->whereNull('used_at')->count();
    }

    private static function normalise(string $code): string
    {
        return strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $code));
    }
}
