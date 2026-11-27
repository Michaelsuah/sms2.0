<?php

declare(strict_types=1);

namespace App\Support\Money;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * For models with the monetaryRecord() columns (§10.6.2). Set amounts with recordAmounts(); read them back with
 * originalMoney() / operatingMoney(). Once saved, the stored amounts, currencies and rate can never change:
 * historical records are never re-converted, corrections are new records (reversals, Prompts 23–26).
 * The guard covers model saves; a bulk Model::query()->update() bypasses model events, so monetary tables must
 * never be bulk-updated (reviewed per module; a builder guard like AppendOnlyBuilder can be added in Prompt 23).
 *
 * @mixin Model
 */
trait HasMonetaryRecord
{
    /** @var list<string> */
    private static array $monetaryColumns = [
        'original_amount', 'original_currency', 'rate_reference', 'rate_value', 'operating_amount', 'operating_currency',
    ];

    public static function bootHasMonetaryRecord(): void
    {
        static::updating(function (Model $model) {
            foreach (self::$monetaryColumns as $column) {
                if ($model->isDirty($column)) {
                    throw new LogicException('Stored monetary amounts and rates are never changed. Record a reversal or a new entry.');
                }
            }
        });
    }

    public function recordAmounts(MonetaryAmounts $amounts): static
    {
        return $this->forceFill($amounts->toColumns());
    }

    /** Pass the school's currency (with its own precision, FIN-03) to read at that precision; default: platform. */
    public function originalMoney(?Currency $currency = null): Money
    {
        return $this->storedMoney('original', $currency);
    }

    public function operatingMoney(?Currency $currency = null): Money
    {
        return $this->storedMoney('operating', $currency);
    }

    private function storedMoney(string $prefix, ?Currency $currency): Money
    {
        $code = (string) $this->getAttribute($prefix.'_currency');

        if ($currency !== null && $currency->code !== $code) {
            throw new LogicException("This record's {$prefix} amount is in {$code}, not {$currency->code}.");
        }

        return Money::ofRounded((string) $this->getAttribute($prefix.'_amount'), $currency ?? $code);
    }
}
