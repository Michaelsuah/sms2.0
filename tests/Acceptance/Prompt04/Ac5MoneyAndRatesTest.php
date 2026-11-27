<?php

declare(strict_types=1);

use App\Support\Money\Currency;
use App\Support\Money\CurrencyMismatch;
use App\Support\Money\ExchangeRate;
use App\Support\Money\MonetaryAmounts;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Fixtures\Foundation\PaymentRecord;

// AC5: Money and rate primitives store original, rate and converted values, with no floats (§10.6.2, FIN-03).

uses(RefreshDatabase::class);

function usdToLrd(string $rate = '190.25'): ExchangeRate
{
    return new ExchangeRate(Currency::of('USD'), Currency::of('LRD'), $rate, CarbonImmutable::parse('2026-11-26 08:00', 'UTC'), 'user-7', 'rate-01JD', 'Central bank board');
}

test('supported currencies come from configuration: LRD and USD', function () {
    expect(Currency::supportedCodes())->toBe(['LRD', 'USD'])
        ->and(fn () => Currency::of('EUR'))->toThrow(InvalidArgumentException::class);
});

test('arithmetic is exact where floats are not', function () {
    expect(Money::of('0.10', 'USD')->plus(Money::of('0.20', 'USD'))->equals(Money::of('0.30', 'USD')))->toBeTrue()
        ->and(Money::of('1000000000000.01', 'LRD')->plus(Money::of('0.02', 'LRD'))->amount())->toBe('1000000000000.03')
        ->and(Money::of('5', 'USD')->amount())->toBe('5.00')
        ->and(Money::of('5.10', 'USD')->minus(Money::of('7.25', 'USD'))->amount())->toBe('-2.15');
});

test('an amount with more decimals than the currency allows is refused unless rounding is explicit', function () {
    expect(fn () => Money::of('1.005', 'USD'))->toThrow(InvalidArgumentException::class)
        ->and(Money::ofRounded('1.005', 'USD')->amount())->toBe('1.01')
        ->and(Money::ofRounded('1.005', 'USD', RoundingMode::HalfEven)->amount())->toBe('1.00')
        ->and(Money::ofRounded('-1.005', 'USD')->amount())->toBe('-1.01');
});

test('rounding mode and precision come from configuration', function () {
    config(['alt.money.rounding' => 'down', 'alt.money.currencies.LRD.scale' => 0]);

    expect(Money::of('100', 'LRD')->multipliedBy('0.155')->amount())->toBe('15')
        ->and(Money::of('100', Currency::of('LRD', 3))->multipliedBy('0.1555')->amount())->toBe('15.550')
        ->and(fn () => Currency::of('LRD', 5))->toThrow(InvalidArgumentException::class);
});

test('different currencies are never added together', function () {
    expect(fn () => Money::of('1', 'USD')->plus(Money::of('1', 'LRD')))->toThrow(CurrencyMismatch::class);
});

test('amounts of one currency at different precisions are never combined silently', function () {
    $platform = Money::of('1.00', 'USD');
    $school = Money::of('0.0049', Currency::of('USD', 4));

    expect(fn () => $platform->plus($school))->toThrow(CurrencyMismatch::class, 'decimal places')
        ->and(fn () => $platform->compareTo($school))->toThrow(CurrencyMismatch::class)
        ->and($platform->equals(Money::of('1.0000', Currency::of('USD', 4))))->toBeFalse()
        ->and($school->withCurrency(Currency::of('USD'))->amount())->toBe('0.00')
        ->and($platform->withCurrency(Currency::of('USD', 4))->plus($school)->amount())->toBe('1.0049');
});

test('property: allocation is exact at every precision, including scale 0', function () {
    mt_srand(4);
    foreach ([0, 1, 2, 3, 4] as $scale) {
        $currency = Currency::of('LRD', $scale);
        for ($i = 0; $i < 100; $i++) {
            $amount = Money::ofRounded(mt_rand(-999_999, 999_999).'.'.mt_rand(0, 9999), $currency);
            $parts = $amount->allocate([mt_rand(1, 7), mt_rand(0, 7), mt_rand(1, 7)]);
            $sum = array_reduce($parts, fn (Money $c, Money $p) => $c->plus($p), Money::zero($currency));

            expect($sum->equals($amount))->toBeTrue();
        }
    }
});

test('amounts larger than DECIMAL(19,4) can store are refused with a clear message', function () {
    expect(fn () => Money::of('1234567890123456', 'LRD'))->toThrow(InvalidArgumentException::class, '15 whole digits');
});

test('allocation never loses or creates a cent', function () {
    $parts = Money::of('100.00', 'USD')->allocate([1, 1, 1]);

    expect(array_map(fn (Money $m) => $m->amount(), $parts))->toBe(['33.34', '33.33', '33.33'])
        ->and(array_map(fn (Money $m) => $m->amount(), Money::of('-0.05', 'USD')->allocate([1, 1])))->toBe(['-0.03', '-0.02']);
});

test('property: for 500 random amounts, sums, differences and allocations are exact', function () {
    mt_srand(20261126);
    for ($i = 0; $i < 500; $i++) {
        $a = Money::of(mt_rand(-10_000_000, 10_000_000).'.'.str_pad((string) mt_rand(0, 99), 2, '0', STR_PAD_LEFT), 'LRD');
        $b = Money::of(mt_rand(0, 999_999).'.'.str_pad((string) mt_rand(0, 99), 2, '0', STR_PAD_LEFT), 'LRD');

        expect($a->plus($b)->minus($b)->equals($a))->toBeTrue();

        $ratios = [mt_rand(1, 9), mt_rand(0, 9), mt_rand(1, 9)];
        $sum = array_reduce($a->allocate($ratios), fn (Money $carry, Money $part) => $carry->plus($part), Money::zero('LRD'));
        expect($sum->equals($a))->toBeTrue();
    }
});

test('a float can never become money (TypeError under strict types)', function () {
    expect(fn () => Money::of(0.1, 'USD'))->toThrow(TypeError::class)
        ->and(fn () => Money::of('1e3', 'USD'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Money::of('1,000.00', 'USD'))->toThrow(InvalidArgumentException::class);
});

test('an exchange rate records from, to, value, effective time, who entered it and its reference', function () {
    $rate = usdToLrd();

    expect($rate->from->code)->toBe('USD')
        ->and($rate->to->code)->toBe('LRD')
        ->and($rate->value())->toBe('190.25')
        ->and($rate->effectiveAt->toIso8601String())->toBe('2026-11-26T08:00:00+00:00')
        ->and($rate->enteredBy)->toBe('user-7')
        ->and($rate->reference)->toBe('rate-01JD')
        ->and($rate->convert(Money::of('12.50', 'USD'))->amount())->toBe('2378.13')
        ->and(fn () => usdToLrd('0'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => usdToLrd('1.123456789'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => new ExchangeRate(Currency::of('USD'), Currency::of('USD'), '1', CarbonImmutable::now(), 'u', 'r'))->toThrow(InvalidArgumentException::class);
});

test('a monetary record stores original amount, rate reference and value, and the converted amount', function () {
    Schema::create('p04_payment_records', function (Blueprint $table) {
        $table->temporary();
        $table->ulid('id')->primary();
        $table->monetaryRecord();
        $table->timestamps();
    });

    $amounts = MonetaryAmounts::record(Money::of('12.50', 'USD'), Currency::of('LRD'), usdToLrd());
    $record = (new PaymentRecord)->recordAmounts($amounts);
    $record->save();

    $row = (array) DB::table('p04_payment_records')->first();
    expect($row['original_amount'])->toBe('12.5000')
        ->and($row['original_currency'])->toBe('USD')
        ->and($row['rate_reference'])->toBe('rate-01JD')
        ->and($row['rate_value'])->toBe('190.25000000')
        ->and($row['operating_amount'])->toBe('2378.1300')
        ->and($row['operating_currency'])->toBe('LRD')
        ->and($record->fresh()->operatingMoney()->amount())->toBe('2378.13');

    $columns = collect(DB::select('show columns from p04_payment_records'))->pluck('Type', 'Field');
    expect($columns['original_amount'])->toBe('decimal(19,4)')
        ->and($columns['rate_value'])->toBe('decimal(18,8)')
        ->and($columns['original_currency'])->toBe('char(3)');
});

test('the same-currency record carries no rate, and a cross-currency one needs a rate', function () {
    $same = MonetaryAmounts::record(Money::of('500', 'LRD'), Currency::of('LRD'));

    expect($same->rateReference)->toBeNull()
        ->and($same->operating->amount())->toBe('500.00')
        ->and(fn () => MonetaryAmounts::record(Money::of('5', 'USD'), Currency::of('LRD')))->toThrow(InvalidArgumentException::class)
        ->and(fn () => MonetaryAmounts::record(Money::of('5', 'LRD'), Currency::of('LRD'), usdToLrd()))->toThrow(InvalidArgumentException::class);
});

test('stored amounts and rates are never re-converted or edited', function () {
    Schema::create('p04_payment_records', function (Blueprint $table) {
        $table->temporary();
        $table->ulid('id')->primary();
        $table->monetaryRecord();
        $table->timestamps();
    });
    $record = (new PaymentRecord)->recordAmounts(MonetaryAmounts::record(Money::of('12.50', 'USD'), Currency::of('LRD'), usdToLrd()));
    $record->save();

    expect(fn () => $record->recordAmounts(MonetaryAmounts::record(Money::of('12.50', 'USD'), Currency::of('LRD'), usdToLrd('200')))->save())
        ->toThrow(LogicException::class, 'never changed');
});

test('no price, fee or exchange rate is configured in config/alt.php', function () {
    $config = file_get_contents(config_path('alt.php'));

    expect($config)->not->toMatch('/\b(price|fee|tariff|rate)s?\'\s*=>\s*[\'"]?\d/i');
});
