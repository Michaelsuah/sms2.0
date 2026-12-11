<?php

declare(strict_types=1);

use App\Integrations\Sms\FakeSmsProvider;
use App\Integrations\Sms\OrangeSmsProvider;
use App\Integrations\Sms\OutboundSms;
use App\Integrations\Sms\SmsProviders;
use App\Integrations\Sms\SmsProviderUnavailable;
use App\Modules\Notifications\Actions\SmsSending;
use App\Modules\SmsCredits\Admin\SmsCreditAdministration;
use App\Modules\SmsCredits\Ledger\LedgerRefused;
use App\Modules\SmsCredits\Models\LedgerEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Finder\Finder;
use Tests\Fixtures\Identity\Identities;
use Tests\Fixtures\Notifications\Sms;

// Prompt 18 AC5 (§12.4, D-32, EV-10; prompt task 2 and 8; SMS-04, INT-01): the Orange adapter is gated behind EV-10
// (no agreement, API documentation or credentials exist: nothing is invented); the Fake provider is used otherwise;
// no SMS price is hardcoded: a top-up records the amount AfroLandTech agreed, entered by hand, and nothing computes one.

uses(RefreshDatabase::class);

test('AC5 EV-10: the Fake provider is the configured provider; Orange cannot be selected, deliver or receive reports', function () {
    expect(config('alt.sms.provider'))->toBe('fake')
        ->and(app(SmsProviders::class)->configured())->toBeInstanceOf(FakeSmsProvider::class)
        ->and(SmsProviders::GATED)->toBe(['orange' => 'EV-10'])
        ->and(array_keys(SmsProviders::AVAILABLE))->toBe(['fake'])
        ->and(app(SmsProviders::class)->byKey('orange'))->toBeNull();

    config(['alt.sms.provider' => 'orange']);
    expect(fn () => app(SmsProviders::class)->configured())->toThrow(SmsProviderUnavailable::class, 'EV-10');

    $orange = new OrangeSmsProvider;
    expect($orange->canDeliver())->toBeFalse()
        ->and(fn () => $orange->send(new OutboundSms('+231777000051', 'Hello', 'ref-1')))->toThrow(SmsProviderUnavailable::class);
    $this->postJson('/integrations/sms/orange/reports', ['reports' => []])->assertNotFound();

    // The Fake provider (and its central outbox, fake_sms_outbox) works only in local development and tests: in any
    // other environment it refuses, so no message text is ever written to the central outbox there.
    $environment = app()->environment();
    try {
        app()->instance('env', 'production');
        expect(app(FakeSmsProvider::class)->canDeliver())->toBeFalse()
            ->and(fn () => app(FakeSmsProvider::class)->send(new OutboundSms('+231777000053', 'Hello', 'ref-2')))->toThrow(SmsProviderUnavailable::class);
    } finally {
        app()->instance('env', $environment);
    }
    expect(DB::connection('central')->table('fake_sms_outbox')->count())->toBe(0);
});

test('AC5 EV-10: with Orange chosen before EV-10, a school send is never handed to any provider and costs nothing', function () {
    $school = Sms::school('p18-ac5');
    $admin = Sms::admin($school);
    Sms::allocate($school, 5);
    config(['alt.sms.provider' => 'orange']);

    try {
        Identities::in($school, fn () => app(SmsSending::class)->send($admin, Sms::draft('individual', 'Hello', ['phone' => '0777000052'])));
    } catch (SmsProviderUnavailable) {
        // Refusing at once is as acceptable as failing the delivery: either way nothing is sent or charged.
    }

    expect(Sms::fake()->sent())->toBe([])
        ->and(Sms::balance($school))->toBe(5)
        ->and(LedgerEntry::query()->where('entry_type', 'consumption')->count())->toBe(0);
});

test('AC5 D-32: no price is hardcoded; a top-up stores the amount agreed and entered by AfroLandTech, as given', function () {
    // No price, tariff or per-credit rate anywhere in the SMS code or configuration (identifiers and strings; comments may explain the rule).
    $hits = [];
    $files = Finder::create()->files()->name('*.php')->in([base_path('app/Modules/SmsCredits'), base_path('app/Modules/Notifications'), base_path('app/Integrations/Sms')])->append([base_path('config/alt.php')]);
    foreach ($files as $file) {
        foreach (PhpToken::tokenize($file->getContents()) as $token) {
            if ($token->is([T_STRING, T_VARIABLE, T_CONSTANT_ENCAPSED_STRING]) && preg_match('/price|tariff|unit_?cost|per_?credit|cost_?per/i', $token->text) === 1) {
                $hits[] = $file->getFilename().':'.$token->line.' '.$token->text;
            }
        }
    }
    expect($hits)->toBe([]);

    $school = Sms::school('p18-ac5-price');
    app(SmsCreditAdministration::class)->allocate(Sms::platformAdmin(), $school->id, 'topup', 1000, 'INV-2026-0042', '123.4500', 'USD', 'Agreed by phone with the school');
    $entry = LedgerEntry::query()->where('entry_type', 'topup_allocation')->sole();
    expect($entry->quantity)->toBe(1000)->and((string) $entry->agreed_amount)->toBe('123.4500')->and($entry->agreed_currency)->toBe('USD')
        ->and($entry->reference)->toBe('INV-2026-0042');

    // An amount must be a decimal string; nothing is computed from a quantity.
    expect(fn () => app(SmsCreditAdministration::class)->allocate(Sms::platformAdmin(), $school->id, 'topup', 10, 'INV-2026-0043', '12.3.4', 'USD', null))
        ->toThrow(LedgerRefused::class, 'Enter the agreed amount as a number');
});
