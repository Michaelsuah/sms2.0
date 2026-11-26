<?php

declare(strict_types=1);

namespace App\Support\Money;

use InvalidArgumentException;

final class CurrencyMismatch extends InvalidArgumentException
{
    public static function between(Currency $a, Currency $b): self
    {
        return new self("Amounts in {$a->code} and {$b->code} cannot be combined without an exchange rate.");
    }
}
