<?php

declare(strict_types=1);

namespace App\Support\Money;

use InvalidArgumentException;

/**
 * An ISO 4217 currency supported by the platform (§10.6.2: LRD and USD at launch, from config('alt.money')).
 * The scale (decimal places) defaults to the platform value; a school may configure its own (FIN-03).
 */
final readonly class Currency implements \Stringable
{
    private function __construct(public string $code, public int $scale) {}

    public static function of(string $code, ?int $scale = null): self
    {
        /** @var array<string, array{name: string, scale: int}> $supported */
        $supported = config('alt.money.currencies');

        if (! isset($supported[$code])) {
            throw new InvalidArgumentException("Currency {$code} is not supported by the platform.");
        }

        $scale ??= (int) $supported[$code]['scale'];
        $max = (int) config('alt.money.storage_scale');

        if ($scale < 0 || $scale > $max) {
            throw new InvalidArgumentException("A currency precision is between 0 and {$max} decimal places.");
        }

        return new self($code, $scale);
    }

    /** @return list<string> */
    public static function supportedCodes(): array
    {
        return array_keys((array) config('alt.money.currencies'));
    }

    /** Same code and same precision. Amounts can be combined only when both match (no hidden extra decimals). */
    public function equals(self $other): bool
    {
        return $this->code === $other->code && $this->scale === $other->scale;
    }

    /** Same ISO code, whatever the precision (for exchange-rate direction checks). */
    public function sameCode(self $other): bool
    {
        return $this->code === $other->code;
    }

    public function __toString(): string
    {
        return $this->code;
    }
}
