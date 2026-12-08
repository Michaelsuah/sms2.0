<?php

declare(strict_types=1);

namespace App\Modules\SchoolConfig\Settings;

use App\Modules\Onboarding\Models\School\SchoolSetting;

/**
 * Read and write access to the school's own settings (school_settings, key → JSON; Prompt 12 created the table and the
 * currency defaults). Only the keys listed here exist (§22: these are the school-configurable items of this prompt;
 * platform-standard items never live in a school database). Callers authorize; this class only stores.
 */
final class SchoolSettings
{
    public const BRANDING = 'branding';

    public const TIMEZONE = 'timezone';

    public const TERMINOLOGY = 'terminology';

    public const CURRENCY = 'currency';

    public const ACADEMIC = 'academic';

    public const KEYS = [self::BRANDING, self::TIMEZONE, self::TERMINOLOGY, self::CURRENCY, self::ACADEMIC];

    /** @return array<string, mixed> */
    public function get(string $key): array
    {
        $this->known($key);
        $value = SchoolSetting::query()->where('key', $key)->value('value');
        $value = is_string($value) ? json_decode($value, true) : $value;

        return is_array($value) ? $value : [];
    }

    /** @param array<string, mixed> $value */
    public function put(string $key, array $value): void
    {
        $this->known($key);
        $row = SchoolSetting::query()->firstOrNew(['key' => $key]);
        $row->forceFill(['value' => $value])->save();
    }

    /** §9.11 task 2 rule (ADR 0020 §6): one Active year at a time unless the school turns this on. */
    public function allowsConcurrentActiveYears(): bool
    {
        return ($this->get(self::ACADEMIC)['concurrent_active_years'] ?? false) === true;
    }

    private function known(string $key): void
    {
        if (! in_array($key, self::KEYS, true)) {
            throw new \InvalidArgumentException("Unknown school setting [{$key}].");
        }
    }
}
