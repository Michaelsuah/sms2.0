<?php

declare(strict_types=1);

namespace App\Modules\AcademicCalendar\Catalog;

/**
 * The platform-managed list of academic levels a school chooses from (§10.3.2, §22.1 "academic levels offered" is
 * school-configurable; the list itself is AfroLandTech's). Keys are permanent. AfroLandTech adds entries here in a
 * release ("plus additions", ADR 0020 §2); a school never adds a catalog entry, but names each level it offers in its
 * own words and may offer the same entry more than once (for example two TVET programmes).
 *
 * The catalog carries NO subjects, curriculum, grading scale or rule: no national curriculum is built in (§10.3.2).
 * $suggestedGradingModel is only the pre-selected answer on the form (D-38: descriptive is the expected choice for
 * early grades); the school always chooses.
 */
final class AcademicLevelCatalog
{
    /** @return array<string, array{name: string, description: string, suggested_grading_model: string}> */
    public static function all(): array
    {
        return [
            'ece' => ['name' => 'Early Childhood Education', 'description' => 'Early childhood classes', 'suggested_grading_model' => 'descriptive'],
            'kg' => ['name' => 'Kindergarten', 'description' => 'Kindergarten classes', 'suggested_grading_model' => 'descriptive'],
            'primary' => ['name' => 'Primary', 'description' => 'Primary school grades', 'suggested_grading_model' => 'numeric'],
            'jss' => ['name' => 'Junior Secondary School', 'description' => 'Junior high grades', 'suggested_grading_model' => 'numeric'],
            'sss' => ['name' => 'Senior Secondary School', 'description' => 'Senior high grades', 'suggested_grading_model' => 'numeric'],
            'alternative' => ['name' => 'Alternative Education', 'description' => 'Accelerated or second-chance programmes, with their own structure', 'suggested_grading_model' => 'numeric'],
            'tvet' => ['name' => 'Technical and Vocational Education and Training (TVET)', 'description' => 'Technical and vocational programmes, with their own structure', 'suggested_grading_model' => 'numeric'],
        ];
    }

    public static function has(string $key): bool
    {
        return array_key_exists($key, self::all());
    }

    public static function name(string $key): string
    {
        return self::all()[$key]['name'] ?? $key;
    }

    /** @return array<string, string> key => name, for a select */
    public static function options(): array
    {
        return array_map(fn (array $e) => $e['name'], self::all());
    }
}
