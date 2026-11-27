<?php

declare(strict_types=1);

namespace App\Support\Money;

use InvalidArgumentException;
use RoundingMode;

/** Maps the configured rounding name (config('alt.money.rounding')) to PHP's RoundingMode. */
final class Rounding
{
    public static function configured(): RoundingMode
    {
        return self::fromName((string) config('alt.money.rounding'));
    }

    public static function fromName(string $name): RoundingMode
    {
        return match ($name) {
            'half_up' => RoundingMode::HalfAwayFromZero,
            'half_down' => RoundingMode::HalfTowardsZero,
            'half_even' => RoundingMode::HalfEven,
            'up' => RoundingMode::AwayFromZero,
            'down' => RoundingMode::TowardsZero,
            'ceiling' => RoundingMode::PositiveInfinity,
            'floor' => RoundingMode::NegativeInfinity,
            default => throw new InvalidArgumentException("Unknown rounding mode {$name}."),
        };
    }
}
