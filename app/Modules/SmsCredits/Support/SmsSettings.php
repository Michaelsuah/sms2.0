<?php

declare(strict_types=1);

namespace App\Modules\SmsCredits\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Platform-set SMS values (D-31 emergency allowance; D18-6 unusual-consumption thresholds). Stored in sms_settings,
 * defaulting to config('alt.sms.defaults'). Changed only through SmsCreditAdministration::changeSetting (sms.allocate,
 * audited).
 */
final class SmsSettings
{
    public const EMERGENCY_ALLOWANCE = 'emergency_allowance_credits';

    public const UNUSUAL_MULTIPLIER = 'unusual_multiplier';

    public const UNUSUAL_MINIMUM = 'unusual_minimum';

    public const KEYS = [self::EMERGENCY_ALLOWANCE, self::UNUSUAL_MULTIPLIER, self::UNUSUAL_MINIMUM];

    public function get(string $key): int
    {
        $this->known($key);
        $stored = DB::connection('central')->table('sms_settings')->where('key', $key)->value('value');

        return $stored !== null ? (int) $stored : (int) config('alt.sms.defaults.'.$key);
    }

    /** @return array<string, int> */
    public function all(): array
    {
        return array_combine(self::KEYS, array_map($this->get(...), self::KEYS));
    }

    public function put(string $key, int $value, string $userId): void
    {
        $this->known($key);
        $now = CarbonImmutable::now();
        DB::connection('central')->table('sms_settings')->upsert(
            [['key' => $key, 'value' => $value, 'updated_by' => $userId, 'created_at' => $now, 'updated_at' => $now]],
            ['key'], ['value', 'updated_by', 'updated_at'],
        );
    }

    private function known(string $key): void
    {
        if (! in_array($key, self::KEYS, true)) {
            throw new InvalidArgumentException('Unknown SMS setting.');
        }
    }
}
