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

    /** Prompt 16: Student ID width (ADR 0021 §4). */
    public const STUDENTS = 'students';

    /** Prompt 17: employee number pattern (ADR 0022 §2). */
    public const STAFF = 'staff';

    /** Prompt 17: class settings, e.g. whether a teacher may sponsor more than one class (D17-3). */
    public const CLASSES = 'classes';

    public const KEYS = [self::BRANDING, self::TIMEZONE, self::TERMINOLOGY, self::CURRENCY, self::ACADEMIC, self::STUDENTS, self::STAFF, self::CLASSES];

    /**
     * Default employee number pattern (ADR 0022 §2, implementation recommendation; the school changes it). Tokens:
     * {YEAR} the year the number is issued, {SEQ:n} the running number with n digits (3–6), once.
     */
    public const EMPLOYEE_NUMBER_PATTERN_DEFAULT = 'EMP-{SEQ:4}';

    /** Default and allowed widths of NNNN in a new Student ID (D-52: configurable per school, new IDs only). */
    public const STUDENT_ID_WIDTH_DEFAULT = 4;

    public const STUDENT_ID_WIDTH_MAX = 6;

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

    /** Width of NNNN for NEW Student IDs (default 4). Issued IDs are never reformatted. */
    public function studentIdWidth(): int
    {
        $width = $this->get(self::STUDENTS)['student_id_width'] ?? self::STUDENT_ID_WIDTH_DEFAULT;

        return is_int($width) && $width >= self::STUDENT_ID_WIDTH_DEFAULT && $width <= self::STUDENT_ID_WIDTH_MAX ? $width : self::STUDENT_ID_WIDTH_DEFAULT;
    }

    public function employeeNumberPattern(): string
    {
        $pattern = $this->get(self::STAFF)['employee_number_pattern'] ?? null;

        return is_string($pattern) && $pattern !== '' ? $pattern : self::EMPLOYEE_NUMBER_PATTERN_DEFAULT;
    }

    /** §10.3.1 "a teacher may sponsor more than one class where the school allows it"; off unless turned on (D17-3). */
    public function allowsMultipleSponsorships(): bool
    {
        return ($this->get(self::CLASSES)['multiple_sponsorships'] ?? false) === true;
    }

    private function known(string $key): void
    {
        if (! in_array($key, self::KEYS, true)) {
            throw new \InvalidArgumentException("Unknown school setting [{$key}].");
        }
    }
}
