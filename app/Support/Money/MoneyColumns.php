<?php

declare(strict_types=1);

namespace App\Support\Money;

use Illuminate\Database\Schema\Blueprint;

/**
 * Blueprint macros for money columns (docs/database/data-ownership.md §6.1): DECIMAL(19,4) amounts, CHAR(3)
 * currency codes, DECIMAL(18,8) rates. Registered in AppServiceProvider.
 *
 *   $table->money('fee');          // fee_amount, fee_currency
 *   $table->monetaryRecord();      // original_*, rate_*, operating_* (every monetary record, §10.6.2)
 */
final class MoneyColumns
{
    public static function register(): void
    {
        Blueprint::macro('money', function (string $name, bool $nullable = false) {
            /** @var Blueprint $this */
            $this->decimal($name.'_amount', 19, 4)->nullable($nullable);
            $this->char($name.'_currency', 3)->nullable($nullable);
        });

        Blueprint::macro('monetaryRecord', function () {
            /** @var Blueprint $this */
            $this->decimal('original_amount', 19, 4);
            $this->char('original_currency', 3);
            $this->string('rate_reference', 64)->nullable()->comment('Exchange rate row used, when converted');
            $this->decimal('rate_value', 18, 8)->nullable();
            $this->decimal('operating_amount', 19, 4)->comment('Converted on the transaction date, never re-converted');
            $this->char('operating_currency', 3);
        });
    }
}
