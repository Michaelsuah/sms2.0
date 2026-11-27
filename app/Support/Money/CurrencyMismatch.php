<?php

declare(strict_types=1);

namespace App\Support\Money;

use InvalidArgumentException;

final class CurrencyMismatch extends InvalidArgumentException
{
    public static function between(Currency $a, Currency $b): self
    {
        if ($a->code === $b->code) {
            return new self("{$a->code} amounts with {$a->scale} and {$b->scale} decimal places cannot be combined. Convert one with withCurrency() first.");
        }

        return new self("Amounts in {$a->code} and {$b->code} cannot be combined without an exchange rate.");
    }
}
