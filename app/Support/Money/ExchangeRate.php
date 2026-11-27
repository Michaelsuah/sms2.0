<?php

declare(strict_types=1);

namespace App\Support\Money;

use BcMath\Number;
use Carbon\CarbonImmutable;
use InvalidArgumentException;
use RoundingMode;

/**
 * A dated, one-directional exchange rate (§10.6.2): 1 unit of $from = $rate units of $to.
 *
 * USD→LRD and LRD→USD are two separate rates. A rate records when it takes effect, who entered it and its
 * reference (the ID of the stored rate row, Prompt 23 / Prompt 26). A rate used by a transaction is never edited;
 * a new rate is entered. The platform never fetches or invents rates (§28, governance rule 5).
 */
final readonly class ExchangeRate
{
    public Number $rate;

    public function __construct(
        public Currency $from,
        public Currency $to,
        string $rate,
        public CarbonImmutable $effectiveAt,
        public string $enteredBy,
        public string $reference,
        public ?string $note = null,
    ) {
        if ($from->sameCode($to)) {
            throw new InvalidArgumentException('An exchange rate converts between two different currencies.');
        }

        $value = Decimal::parse($rate);
        $scale = (int) config('alt.money.rate_scale');

        if ($value->compare(0) <= 0 || Decimal::decimalsOf($value) > $scale) {
            throw new InvalidArgumentException("An exchange rate is a positive number with at most {$scale} decimal places.");
        }
        if ($enteredBy === '' || $reference === '') {
            throw new InvalidArgumentException('An exchange rate records who entered it and its reference.');
        }

        $this->rate = $value;
    }

    /** The rate as a decimal string, e.g. "190.25". */
    public function value(): string
    {
        return (string) $this->rate;
    }

    /** Converts an amount in $from into $to, rounded to the target currency's scale. */
    public function convert(Money $money, ?Currency $target = null, ?RoundingMode $mode = null): Money
    {
        if (! $money->currency->sameCode($this->from)) {
            throw CurrencyMismatch::between($money->currency, $this->from);
        }

        $target ??= $this->to;
        if (! $target->sameCode($this->to)) {
            throw CurrencyMismatch::between($target, $this->to);
        }

        return Money::ofRounded((string) $money->toNumber()->mul($this->rate), $target, $mode);
    }
}
