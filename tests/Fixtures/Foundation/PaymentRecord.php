<?php

declare(strict_types=1);

namespace Tests\Fixtures\Foundation;

use App\Support\Database\CentralModel;
use App\Support\Money\HasMonetaryRecord;

/** Fixture monetary record. Its table is a temporary table made by the test with $table->monetaryRecord(). */
final class PaymentRecord extends CentralModel
{
    use HasMonetaryRecord;

    protected $table = 'p04_payment_records';

    protected $guarded = [];
}
