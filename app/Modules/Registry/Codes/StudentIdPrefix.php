<?php

declare(strict_types=1);

namespace App\Modules\Registry\Codes;

use InvalidArgumentException;

/**
 * The geographic part of the School-specific Student ID, CC-DD-SSSS (§10.2.2 B, D-52, LID-03), derived from the
 * permanent 8-digit school code as strings (leading zeros kept):
 *   CC   = the 2-digit county code (first 2 digits);
 *   DD   = the district sequence (last 3 digits of the 5-digit district code) written as 2 digits, at most 99;
 *   SSSS = the school sequence (last 3 digits of the school code) left-padded to 4 digits.
 * 06001001 → 06-01-0001; 04002001 → 04-02-0001. Prepared in Prompt 10, used by the Student ID generator in Prompt 16,
 * which takes the school code at the time the ID is issued (redistricting never changes an issued ID).
 */
final class StudentIdPrefix
{
    public static function fromSchoolCode(string $schoolCode): string
    {
        if (preg_match('/^\d{8}$/', $schoolCode) !== 1) {
            throw new InvalidArgumentException('A school code is exactly 8 digits (§8.5).');
        }

        $county = substr($schoolCode, 0, 2);
        $district = substr($schoolCode, 2, 3);
        $school = substr($schoolCode, 5, 3);

        if ($district[0] !== '0' || $district === '000') {
            throw new InvalidArgumentException('The district sequence of a school code must be 01–99 (D-52 hard limit).');
        }
        if ($school === '000') {
            throw new InvalidArgumentException('The school sequence of a school code starts at 001 (§8.5).');
        }

        return $county.'-'.substr($district, 1, 2).'-'.str_pad($school, 4, '0', STR_PAD_LEFT);
    }
}
