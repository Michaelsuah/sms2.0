<?php

declare(strict_types=1);

use App\Integrations\Sms\FakeSmsProvider;
use App\Modules\Notifications\Actions\SmsSending;
use App\Modules\Notifications\Catalog\NotificationTypes;
use App\Modules\Notifications\Engine\NotificationEngine;
use App\Modules\Notifications\Engine\NotificationRequest;
use App\Modules\Notifications\Models\Delivery;
use App\Modules\Notifications\Models\RequestRecord;
use App\Modules\Notifications\Models\SmsMessage;
use App\Modules\Notifications\Recipients\RecipientSpec;
use App\Modules\SmsCredits\Ledger\InsufficientCredits;
use App\Modules\SmsCredits\Models\LedgerEntry;
use App\Modules\SmsCredits\Models\ProviderMessage;
use App\Modules\SmsCredits\Models\Reservation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\Identity\Identities;
use Tests\Fixtures\Notifications\Sms;

// §12.3 SMS capabilities with tracking and history; §12.5 send-time reservation; D-30 (SMS-02, SMS-05, COM-04, COM-05).

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->school = Sms::school('p18-send');
    $this->admin = Sms::admin($this->school);
    Sms::fake()->heal('+231777000001');
});

test('an individual SMS is previewed, reserved, sent through the Fake provider, charged and tracked', function () {
    Sms::allocate($this->school, 10);

    Identities::in($this->school, function () {
        $sending = app(SmsSending::class);
        $draft = Sms::draft('individual', 'Dear parent, school reopens on Monday at 8:00.', ['phone' => '0777000001', 'label' => 'Musu Kollie']);
        $preview = $sending->preview($this->admin, $draft);
        expect($preview->recipients)->toBe(1)->and($preview->segments)->toBe(1)->and($preview->cost)->toBe(1)->and($preview->available)->toBe(10);

        $outcome = $sending->send($this->admin, $draft);
        expect($outcome->smsCost)->toBe(1)->and($outcome->recipients)->toBe(1);

        $delivery = Delivery::query()->where('channel', 'sms')->sole();
        expect($delivery->status)->toBe('sent')->and($delivery->address_hint)->not->toContain('0777000001')
            ->and(SmsMessage::query()->sole()->status)->toBe('completed');
    });

    expect(Sms::fake()->last()['to'])->toBe('+231777000001')
        ->and(Sms::balance($this->school))->toBe(9)
        ->and(LedgerEntry::query()->where('entry_type', 'consumption')->sole()->quantity)->toBe(-1)
        ->and(LedgerEntry::query()->where('entry_type', 'consumption')->sole()->source_module)->toBe('sms')
        ->and(Reservation::query()->sole()->status)->toBe(Reservation::SETTLED)
        ->and(json_encode(DB::connection('central')->table('sms_credit_ledger')->get()))->not->toContain('school reopens');
});

test('a class SMS reaches every guardian of the class; cost is segments × recipients', function () {
    Sms::allocate($this->school, 50);
    [$class] = Sms::classWithGuardians($this->school, $this->admin, 3);
    $text = str_repeat('Exam timetable is on the notice board. ', 5); // 195 GSM-7 characters: 2 parts

    $outcome = Identities::in($this->school, fn () => app(SmsSending::class)->send($this->admin, Sms::draft('class', $text, ['target' => $class->id])));

    expect($outcome->recipients)->toBe(3)->and($outcome->smsCost)->toBe(6)
        ->and(Sms::balance($this->school))->toBe(44)
        ->and(Identities::in($this->school, fn () => Delivery::query()->where('status', 'sent')->count()))->toBe(3);
});

test('an SMS the balance cannot cover is never queued; the shortfall is reported', function () {
    Sms::allocate($this->school, 1);
    [$class] = Sms::classWithGuardians($this->school, $this->admin, 3);

    Identities::in($this->school, function () use ($class) {
        try {
            app(SmsSending::class)->send($this->admin, Sms::draft('class', 'Short notice', ['target' => $class->id]));
            $this->fail('A send beyond the balance must be refused.');
        } catch (InsufficientCredits $e) {
            expect($e->cost)->toBe(3)->and($e->available)->toBe(1)->and($e->shortfall())->toBe(2);
        }
        expect(Delivery::query()->count())->toBe(0)->and(SmsMessage::query()->count())->toBe(0);
    });

    expect(Sms::fake()->sent())->toBe([])->and(Reservation::query()->count())->toBe(0)->and(Sms::balance($this->school))->toBe(1);
});

test('D-30: a message the provider refuses is never charged and stays visible as failed', function () {
    Sms::allocate($this->school, 5);
    Sms::fake()->reject('+231777000002');

    Identities::in($this->school, fn () => app(SmsSending::class)->send($this->admin, Sms::draft('individual', 'Hello', ['phone' => '0777000002'])));

    $delivery = Identities::in($this->school, fn () => Delivery::query()->where('channel', 'sms')->sole());
    expect($delivery->status)->toBe('failed')->and($delivery->failure_class)->toBe('pre_acceptance')
        ->and(Sms::balance($this->school))->toBe(5)
        ->and(LedgerEntry::query()->where('entry_type', 'consumption')->count())->toBe(0)
        ->and(Reservation::query()->sole()->released_quantity)->toBe(1);
});

test('delivery reports: signed reports update the delivery; undelivered after acceptance stays charged and is listed for review', function () {
    Sms::allocate($this->school, 5);
    config(['alt.sms.webhook_secret' => 'test-secret']);
    Identities::in($this->school, fn () => app(SmsSending::class)->send($this->admin, Sms::draft('individual', 'One', ['phone' => '0777000003'])));
    Identities::in($this->school, fn () => app(SmsSending::class)->send($this->admin, Sms::draft('individual', 'Two', ['phone' => '0777000004'])));
    [$first, $second] = array_map(fn ($s) => $s['id'], Sms::fake()->sent());

    $body = json_encode(['reports' => [['id' => $first, 'status' => 'delivered'], ['id' => $second, 'status' => 'undelivered', 'error' => 'absent']]]);
    $this->call('POST', '/integrations/sms/fake/reports', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_'.str_replace('-', '_', strtoupper(FakeSmsProvider::SIGNATURE_HEADER)) => 'wrong'], $body)->assertForbidden();
    $this->call('POST', '/integrations/sms/fake/reports', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_'.str_replace('-', '_', strtoupper(FakeSmsProvider::SIGNATURE_HEADER)) => hash_hmac('sha256', $body, 'test-secret')], $body)
        ->assertOk()->assertJson(['applied' => 2]);

    $statuses = Identities::in($this->school, fn () => Delivery::query()->where('channel', 'sms')->orderBy('created_at')->get(['status', 'failure_class'])->toArray());
    expect($statuses)->toBe([['status' => 'delivered', 'failure_class' => null], ['status' => 'failed', 'failure_class' => 'post_acceptance']])
        ->and(Sms::balance($this->school))->toBe(3)
        ->and(LedgerEntry::query()->where('entry_type', 'refund')->count())->toBe(0)
        ->and(ProviderMessage::query()->where('status', 'undelivered')->whereNull('goodwill_reviewed_at')->count())->toBe(1);

    // A repeated report changes nothing.
    $this->call('POST', '/integrations/sms/fake/reports', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_'.str_replace('-', '_', strtoupper(FakeSmsProvider::SIGNATURE_HEADER)) => hash_hmac('sha256', $body, 'test-secret')], $body)
        ->assertOk()->assertJson(['applied' => 0]);
    // A gated provider (Orange before EV-10) has no webhook.
    $this->call('POST', '/integrations/sms/orange/reports', [], [], [], ['CONTENT_TYPE' => 'application/json'], $body)->assertNotFound();
});

test('idempotency: the same event raised twice records one request and one delivery per recipient and channel', function () {
    Identities::in($this->school, function () {
        $request = new NotificationRequest(NotificationTypes::FEATURE_NOTICE, [RecipientSpec::user($this->admin->id), RecipientSpec::user($this->admin->id)], 'features',
            ['feature' => 'Timetable', 'summary' => 'Timetable is now active.'], idempotencyKey: 'feature-notice:TEST1');
        $first = app(NotificationEngine::class)->raise($request);
        $second = app(NotificationEngine::class)->raise($request);

        expect($first)->not->toBeNull()->and($second)->toBe($first)
            ->and(RequestRecord::query()->count())->toBe(1)
            ->and(Delivery::query()->where('channel', 'in_app')->count())->toBe(1);
    });
});

test('a notification that cannot be recorded never rolls back the business action that raised it', function () {
    DB::connection('central')->transaction(function () {
        DB::connection('central')->table('sms_settings')->insert(['key' => 'p18_business_row', 'value' => 1, 'updated_by' => 'test', 'created_at' => now(), 'updated_at' => now()]);
        // Outside any school: a school notice cannot be recorded, so raise() logs and returns null instead of throwing.
        $id = app(NotificationEngine::class)->raise(new NotificationRequest(NotificationTypes::FEATURE_NOTICE, [RecipientSpec::user('01J0000000000000000000000X')], 'features', ['feature' => 'X', 'summary' => 'Y']));
        expect($id)->toBeNull();
    });

    expect(DB::connection('central')->table('sms_settings')->where('key', 'p18_business_row')->exists())->toBeTrue();
});
