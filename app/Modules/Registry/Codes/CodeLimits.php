<?php

declare(strict_types=1);

namespace App\Modules\Registry\Codes;

/**
 * Sequence limits of the code standard (§8.5, D-52) and the near-limit warning thresholds (Q-022 safe default:
 * "threshold is configuration"). The limits are fixed by the architecture and are not configurable: 99 counties,
 * 99 districts per county (hard limit, D-52), 999 schools per district.
 */
final class CodeLimits
{
    public const COUNTIES = 99;

    public const DISTRICTS_PER_COUNTY = 99;

    public const SCHOOLS_PER_DISTRICT = 999;

    /** The eight-digit network-wide learner number of ALT-YYYY-NNNNNNNN (§10.2.2 A, D-52; Prompt 16). */
    public const LEARNERS = 99_999_999;

    public static function warnAt(string $scope): int
    {
        $default = ['platform' => 90, 'county' => 90, 'district' => 900][$scope];
        $value = config('alt.registry.warn_at.'.$scope, $default);

        return is_numeric($value) ? (int) $value : $default;
    }

    public static function max(string $scope): int
    {
        return ['platform' => self::COUNTIES, 'county' => self::DISTRICTS_PER_COUNTY, 'district' => self::SCHOOLS_PER_DISTRICT, 'learner_network' => self::LEARNERS][$scope];
    }
}
