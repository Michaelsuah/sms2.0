<?php

declare(strict_types=1);

namespace App\Support\Money;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Casts an amount column plus a currency column to Money: 'fee' => MoneyCast::class.':fee_amount,fee_currency'.
 *
 * @implements CastsAttributes<Money|null, mixed>
 */
final class MoneyCast implements CastsAttributes
{
    public function __construct(private readonly string $amountColumn, private readonly string $currencyColumn) {}

    public function get(Model $model, string $key, mixed $value, array $attributes): ?Money
    {
        $amount = $attributes[$this->amountColumn] ?? null;
        $currency = $attributes[$this->currencyColumn] ?? null;

        if ($amount === null || $currency === null) {
            return null;
        }

        // DECIMAL(19,4) comes back with trailing zeros; round to the currency scale without losing value.
        return Money::ofRounded((string) $amount, (string) $currency);
    }

    /** @return array<string, string|null> */
    public function set(Model $model, string $key, mixed $value, array $attributes): array
    {
        if ($value === null) {
            return [$this->amountColumn => null, $this->currencyColumn => null];
        }
        if (! $value instanceof Money) {
            throw new InvalidArgumentException("{$key} must be set to a Money value.");
        }

        return [$this->amountColumn => $value->amount(), $this->currencyColumn => $value->currency->code];
    }
}
