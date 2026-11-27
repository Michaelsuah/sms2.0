<?php

declare(strict_types=1);

namespace App\Support\Money;

use BcMath\Number;
use InvalidArgumentException;

/**
 * Parses exact decimal strings into BcMath numbers (ADR 0005). Only strings and integers are accepted: floats are
 * rejected by the type system (strict_types), so no binary floating-point value can ever enter a money calculation.
 */
final class Decimal
{
    public static function parse(string|int $value): Number
    {
        $value = is_int($value) ? (string) $value : trim($value);

        // At most 15 whole digits: the largest that DECIMAL(19,4) stores. Larger values are refused here, with a
        // clear message, instead of failing later as a database error.
        if (preg_match('/^-?\d{1,15}(\.\d{1,30})?$/', $value) !== 1) {
            throw new InvalidArgumentException('An amount is a plain decimal number such as "1250.50", with at most 15 whole digits.');
        }

        return new Number($value);
    }

    public static function decimalsOf(Number $number): int
    {
        $string = (string) $number;
        $dot = strpos($string, '.');

        return $dot === false ? 0 : strlen(rtrim(substr($string, $dot + 1), '0'));
    }
}
