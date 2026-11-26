<?php

declare(strict_types=1);

namespace App\Support\Money;

use InvalidArgumentException;

/**
 * The amounts every monetary record stores (§10.6.2 "Transaction recording", §27 Phase 1 currency fields):
 * original amount and currency, the rate applied (reference and value) where a conversion occurred, and the
 * converted amount in the operating currency on that date. Built once; never re-converted later.
 */
final readonly class MonetaryAmounts
{
    private function __construct(
        public Money $original,
        public Money $operating,
        public ?string $rateReference,
        public ?string $rateValue,
    ) {}

    public static function record(Money $original, Currency $operatingCurrency, ?ExchangeRate $rate = null): self
    {
        if ($original->currency->equals($operatingCurrency)) {
            if ($rate !== null) {
                throw new InvalidArgumentException('No exchange rate applies when the amount is already in the operating currency.');
            }

            return new self($original, Money::of($original->amount(), $operatingCurrency), null, null);
        }

        if ($rate === null) {
            throw new InvalidArgumentException("An amount in {$original->currency->code} needs an exchange rate into {$operatingCurrency->code}.");
        }

        return new self($original, $rate->convert($original, $operatingCurrency), $rate->reference, $rate->value());
    }

    /** @return array<string, string|null> column => value, for the monetaryRecord() columns. */
    public function toColumns(string $prefix = ''): array
    {
        return [
            $prefix.'original_amount' => $this->original->amount(),
            $prefix.'original_currency' => $this->original->currency->code,
            $prefix.'rate_reference' => $this->rateReference,
            $prefix.'rate_value' => $this->rateValue,
            $prefix.'operating_amount' => $this->operating->amount(),
            $prefix.'operating_currency' => $this->operating->currency->code,
        ];
    }
}
