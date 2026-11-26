<?php

declare(strict_types=1);

namespace App\Support\Money;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * For models with the monetaryRecord() columns (§10.6.2). Set amounts with recordAmounts(); read them back with
 * originalMoney() / operatingMoney(). Once saved, the stored amounts, currencies and rate can never change:
 * historical records are never re-converted, corrections are new records (reversals, Prompts 23–26).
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

    public function originalMoney(): Money
    {
        return Money::ofRounded((string) $this->getAttribute('original_amount'), (string) $this->getAttribute('original_currency'));
    }

    public function operatingMoney(): Money
    {
        return Money::ofRounded((string) $this->getAttribute('operating_amount'), (string) $this->getAttribute('operating_currency'));
    }
}
