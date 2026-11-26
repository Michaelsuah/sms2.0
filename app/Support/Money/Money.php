<?php

declare(strict_types=1);

namespace App\Support\Money;

use BcMath\Number;
use InvalidArgumentException;
use JsonSerializable;
use RoundingMode;

/**
 * An exact amount in one currency (ADR 0005, §10.6.2, §24 financial accuracy, CLAUDE.md rule 5).
 *
 * Arithmetic uses PHP's BcMath\Number: decimal, arbitrary precision, never float. An amount always has the
 * currency's scale. Creating one with more decimals than that is refused unless rounding is asked for
 * explicitly; multiplication rounds with the configured (or given) mode.
 */
final readonly class Money implements \Stringable, JsonSerializable
{
    private function __construct(private Number $amount, public Currency $currency) {}

    /** Exact: refuses an amount with more decimals than the currency allows. */
    public static function of(string|int $amount, Currency|string $currency): self
    {
        $currency = is_string($currency) ? Currency::of($currency) : $currency;
        $number = Decimal::parse($amount);

        if (Decimal::decimalsOf($number) > $currency->scale) {
            throw new InvalidArgumentException("{$currency->code} amounts have at most {$currency->scale} decimal places.");
        }

        return new self($number->round($currency->scale), $currency);
    }

    /** Rounds an amount with more decimals than the currency allows (for computed values). */
    public static function ofRounded(string|int $amount, Currency|string $currency, ?RoundingMode $mode = null): self
    {
        $currency = is_string($currency) ? Currency::of($currency) : $currency;

        return new self(Decimal::parse($amount)->round($currency->scale, $mode ?? Rounding::configured()), $currency);
    }

    /** The same amount at another precision of the same currency (for example the school's own scale, FIN-03). */
    public function withCurrency(Currency $currency, ?RoundingMode $mode = null): self
    {
        if (! $currency->sameCode($this->currency)) {
            throw CurrencyMismatch::between($this->currency, $currency);
        }

        return new self($this->amount->round($currency->scale, $mode ?? Rounding::configured()), $currency);
    }

    public static function zero(Currency|string $currency): self
    {
        return self::of(0, $currency);
    }

    /** The amount as a decimal string with exactly the currency's scale, e.g. "1250.50". */
    public function amount(): string
    {
        $string = (string) $this->amount->round($this->currency->scale);

        if ($this->currency->scale === 0) {
            return $string;
        }

        [$whole, $fraction] = array_pad(explode('.', $string, 2), 2, '');

        return $whole.'.'.str_pad($fraction, $this->currency->scale, '0');
    }

    public function plus(self $other): self
    {
        $this->assertSameCurrency($other);

        return new self($this->amount->add($other->amount), $this->currency);
    }

    public function minus(self $other): self
    {
        $this->assertSameCurrency($other);

        return new self($this->amount->sub($other->amount), $this->currency);
    }

    /** Multiplies by an exact decimal factor (for example a quantity or a percentage as "0.15"). */
    public function multipliedBy(string|int $factor, ?RoundingMode $mode = null): self
    {
        $product = $this->amount->mul(Decimal::parse($factor));

        return new self($product->round($this->currency->scale, $mode ?? Rounding::configured()), $this->currency);
    }

    public function negated(): self
    {
        return new self($this->amount->mul(-1), $this->currency);
    }

    /**
     * Splits the amount into parts by integer ratios without losing or creating a single minor unit.
     * Remainders go to the first parts, one minor unit each.
     *
     * @param  list<int>  $ratios
     * @return list<self>
     */
    public function allocate(array $ratios): array
    {
        if ($ratios === [] || min($ratios) < 0 || array_sum($ratios) <= 0) {
            throw new InvalidArgumentException('Allocation ratios are non-negative integers with a positive total.');
        }

        $unit = new Number('1')->div(new Number('10')->pow($this->currency->scale), $this->currency->scale);

        // The amount is always a whole number of minor units (constructor invariant); check rather than assume.
        if (Decimal::decimalsOf($this->amount) > $this->currency->scale) {
            throw new \LogicException('Only an amount with the currency precision can be allocated.');
        }
        $total = new Number((string) array_sum($ratios));
        $parts = [];
        $allocated = new Number('0');

        foreach ($ratios as $ratio) {
            $share = $this->amount->mul($ratio)->div($total, $this->currency->scale + 4)->round($this->currency->scale, RoundingMode::TowardsZero);
            $parts[] = $share;
            $allocated = $allocated->add($share);
        }

        $remainder = $this->amount->sub($allocated);
        $step = $remainder->compare(0) < 0 ? $unit->mul(-1) : $unit;

        for ($i = 0; $remainder->compare(0) !== 0 && $i < count($parts); $i++) {
            if ($ratios[$i] === 0) {
                continue;
            }
            $parts[$i] = $parts[$i]->add($step);
            $remainder = $remainder->sub($step);
        }

        return array_map(fn (Number $part) => new self($part, $this->currency), $parts);
    }

    public function compareTo(self $other): int
    {
        $this->assertSameCurrency($other);

        return $this->amount->compare($other->amount);
    }

    public function equals(self $other): bool
    {
        return $this->currency->equals($other->currency) && $this->amount->compare($other->amount) === 0;
    }

    public function isZero(): bool
    {
        return $this->amount->compare(0) === 0;
    }

    public function isNegative(): bool
    {
        return $this->amount->compare(0) < 0;
    }

    /** @internal Exact value for conversions inside this namespace. */
    public function toNumber(): Number
    {
        return $this->amount;
    }

    /** @return array{amount: string, currency: string} */
    public function jsonSerialize(): array
    {
        return ['amount' => $this->amount(), 'currency' => $this->currency->code];
    }

    public function __toString(): string
    {
        return $this->amount().' '.$this->currency->code;
    }

    private function assertSameCurrency(self $other): void
    {
        if (! $this->currency->equals($other->currency)) {
            throw CurrencyMismatch::between($this->currency, $other->currency);
        }
    }
}
