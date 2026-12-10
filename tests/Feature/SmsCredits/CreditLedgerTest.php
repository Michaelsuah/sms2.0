<?php

declare(strict_types=1);

use App\Modules\SmsCredits\Ledger\CreditLedger;
use App\Modules\SmsCredits\Ledger\InsufficientCredits;
use App\Modules\SmsCredits\Ledger\LedgerActor;
use App\Modules\SmsCredits\Ledger\LedgerRefused;
use App\Modules\SmsCredits\Ledger\ReservationRequest;
use App\Modules\SmsCredits\Models\Billing;
use App\Modules\SmsCredits\Models\EntryType;
use App\Modules\SmsCredits\Models\LedgerEntry;
use App\Modules\SmsCredits\Models\Reservation;
use App\Modules\SmsCredits\Models\SmsCreditAccount;
use App\Modules\SmsCredits\Terms\Term;
use App\Support\Audit\AuditImmutableException;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// SMS-01–SMS-04 (§12.5, D-29, D-30, D-31; ADR 0023 §2–§5): the central ledger on its own, without a school database.

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->ledger = app(CreditLedger::class);
    $this->tenantId = (string) Str::ulid();
    $this->account = $this->ledger->schoolAccount($this->tenantId);
    $this->admin = new LedgerActor('platform', (string) Str::ulid(), 'Platform admin');
    $this->term = new Term('school_node:T1', 'Semester 1', CarbonImmutable::parse('2026-09-01'), CarbonImmutable::parse('2027-01-31'), 'school_part');
});

function ledgerReserve(int $cost, bool $emergency = false, ?Term $term = null, Billing $billing = Billing::School, ?string $tenant = null): Reservation
{
    $test = test();

    return $test->ledger->reserve(new ReservationRequest($billing === Billing::School ? ($tenant ?? $test->tenantId) : null, (string) Str::ulid(), $billing,
        'sms', $cost, (string) Str::ulid(), $emergency, $term));
}

function ledgerAllocate(int $quantity, EntryType $type = EntryType::PlanAllocation): array
{
    $test = test();

    return $test->ledger->allocate($test->account->refresh(), $type, $quantity, $test->admin, ['reason' => 'Term allocation']);
}

test('the balance is the sum of the entries and every allocation, consumption and adjustment is its own entry', function () {
    ledgerAllocate(100);
    ledgerAllocate(20, EntryType::TopupAllocation);
    $r = ledgerReserve(30);
    $this->ledger->settle($r->id, 30, 0);
    $this->ledger->adjust($this->account->refresh(), -5, $this->admin, 'Duplicate allocation corrected');

    $sum = (int) LedgerEntry::query()->where('account_id', $this->account->id)->sum('quantity');
    expect($this->ledger->balance($this->account))->toBe(85)->and($sum)->toBe(85)
        ->and($this->account->refresh()->cached_balance)->toBe(85)
        ->and(LedgerEntry::query()->where('account_id', $this->account->id)->orderBy('occurred_at')->pluck('entry_type')->map->value->all())
        ->toBe(['plan_allocation', 'topup_allocation', 'consumption', 'adjustment']);
});

test('the ledger has no expiry entry type (D-29)', function () {
    $values = array_map(fn (EntryType $t) => $t->value, EntryType::cases());

    expect($values)->toBe(['plan_allocation', 'topup_allocation', 'adjustment', 'consumption', 'refund', 'emergency_use', 'emergency_recovery'])
        ->and(implode(' ', $values))->not->toContain('expir');
});

test('ledger entries are append-only in the model and in the database', function () {
    ['allocation' => $entry] = ledgerAllocate(10);

    expect(fn () => $entry->forceFill(['quantity' => 999])->save())->toThrow(AuditImmutableException::class)
        ->and(fn () => $entry->delete())->toThrow(AuditImmutableException::class)
        ->and(fn () => DB::connection('central')->table('sms_credit_ledger')->where('id', $entry->id)->update(['quantity' => 999]))->toThrow(QueryException::class)
        ->and(fn () => DB::connection('central')->table('sms_credit_ledger')->where('id', $entry->id)->delete())->toThrow(QueryException::class)
        ->and(LedgerEntry::query()->find($entry->id)->quantity)->toBe(10);
});

test('an adjustment needs a reason and never takes credits that are not available', function () {
    ledgerAllocate(10);

    expect(fn () => $this->ledger->adjust($this->account->refresh(), 5, $this->admin, ' '))->toThrow(LedgerRefused::class)
        ->and(fn () => $this->ledger->adjust($this->account->refresh(), -11, $this->admin, 'Reverse an allocation'))->toThrow(LedgerRefused::class);
    ledgerReserve(8);
    expect(fn () => $this->ledger->adjust($this->account->refresh(), -3, $this->admin, 'Reverse an allocation'))->toThrow(LedgerRefused::class);
});

test('insufficient balance refuses the reservation and holds nothing', function () {
    ledgerAllocate(10);
    ledgerReserve(6);

    try {
        ledgerReserve(5);
        $this->fail('Expected a refusal.');
    } catch (InsufficientCredits $e) {
        expect($e->cost)->toBe(5)->and($e->available)->toBe(4)->and($e->shortfall())->toBe(1)->and($e->getMessage())->toContain('1 short');
    }
    expect($this->ledger->available($this->account))->toBe(4);
});

test('a non-emergency send is refused at a zero or negative balance', function () {
    expect(fn () => ledgerReserve(1))->toThrow(InsufficientCredits::class);

    $r = ledgerReserve(30, emergency: true, term: $this->term);
    $this->ledger->settle($r->id, 30, 0);
    expect($this->ledger->balance($this->account))->toBe(-30)
        ->and(fn () => ledgerReserve(1))->toThrow(InsufficientCredits::class);
});

test('pre-acceptance failures cost nothing; accepted messages are consumption (D-30)', function () {
    ledgerAllocate(50);
    $r = ledgerReserve(20);
    $this->ledger->settle($r->id, 12, 8);

    expect($r->refresh()->status)->toBe('settled')->and($this->ledger->balance($this->account))->toBe(38)
        ->and($this->ledger->available($this->account))->toBe(38)
        ->and(LedgerEntry::query()->where('account_id', $this->account->id)->where('entry_type', EntryType::Consumption)->sum('quantity'))->toEqual(-12);
});

test('post-acceptance undelivered messages are not refunded until the Orange agreement says so (EV-10)', function () {
    ledgerAllocate(10);
    expect($this->ledger->refundUndelivered($this->account->refresh(), 2, (string) Str::ulid(), 'sms'))->toBeNull();

    config()->set('alt.sms.refund_undelivered_after_acceptance', true);
    $refund = $this->ledger->refundUndelivered($this->account->refresh(), 2, (string) Str::ulid(), 'sms');
    expect($refund->entry_type)->toBe(EntryType::Refund)->and($this->ledger->balance($this->account))->toBe(12);
});

test('emergency SMS within the allowance creates a negative balance; each use is its own entry with user, message and term (D-31)', function () {
    ledgerAllocate(20);
    $r = ledgerReserve(50, emergency: true, term: $this->term);
    expect($r->emergency_quantity)->toBe(30);
    $this->ledger->settle($r->id, 50, 0);

    $use = LedgerEntry::query()->where('entry_type', EntryType::EmergencyUse)->sole();
    expect($this->ledger->balance($this->account))->toBe(-30)
        ->and($use->quantity)->toBe(-30)->and($use->term_key)->toBe('school_node:T1')->and($use->message_ref)->toBe($r->message_ref)
        ->and($use->sender_id)->toBe($r->sender_id)
        ->and(LedgerEntry::query()->where('entry_type', EntryType::Consumption)->sole()->quantity)->toBe(-20)
        ->and($this->ledger->emergencyStatus($this->account, $this->term))->toBe(['allowance' => 500, 'used' => 30, 'reserved' => 0, 'remaining' => 470]);
});

test('emergency beyond the allowance is refused, and without a term only the ordinary balance can be used', function () {
    $r = ledgerReserve(480, emergency: true, term: $this->term);
    $this->ledger->settle($r->id, 480, 0);

    expect(fn () => ledgerReserve(21, emergency: true, term: $this->term))->toThrow(InsufficientCredits::class)
        ->and(ledgerReserve(20, emergency: true, term: $this->term)->emergency_quantity)->toBe(20);
    try {
        ledgerReserve(1, emergency: true, term: null);
        $this->fail('Expected a refusal.');
    } catch (InsufficientCredits $e) {
        expect($e->reason)->toBe(InsufficientCredits::NO_TERM);
    }
});

test('the next allocation recovers the negative balance; a partial recovery carries forward (D-31)', function () {
    $r = ledgerReserve(120, emergency: true, term: $this->term);
    $this->ledger->settle($r->id, 120, 0);

    ['recovery' => $first] = ledgerAllocate(50);
    expect($first->entry_type)->toBe(EntryType::EmergencyRecovery)->and($first->quantity)->toBe(0)->and($first->recovered_quantity)->toBe(50)
        ->and($first->reason)->toContain('70 credits carry forward')
        ->and($this->ledger->balance($this->account))->toBe(-70)->and($this->ledger->unrecoveredEmergency($this->account->id))->toBe(70);

    ['recovery' => $second] = ledgerAllocate(100, EntryType::TopupAllocation);
    expect($second->recovered_quantity)->toBe(70)->and($this->ledger->balance($this->account))->toBe(30)
        ->and($this->ledger->unrecoveredEmergency($this->account->id))->toBe(0);

    ['recovery' => $none] = ledgerAllocate(10);
    expect($none)->toBeNull()->and($this->ledger->balance($this->account))->toBe(40);
});

test('the allowance renews each term and is never added to the ordinary balance (D-31)', function () {
    $r = ledgerReserve(500, emergency: true, term: $this->term);
    $this->ledger->settle($r->id, 500, 0);
    expect(fn () => ledgerReserve(1, emergency: true, term: $this->term))->toThrow(InsufficientCredits::class);

    $next = new Term('school_node:T2', 'Semester 2', CarbonImmutable::parse('2027-02-01'), CarbonImmutable::parse('2027-06-30'), 'school_part');
    expect(ledgerReserve(100, emergency: true, term: $next)->emergency_quantity)->toBe(100)
        ->and($this->ledger->balance($this->account))->toBe(-500)
        ->and(fn () => ledgerReserve(1))->toThrow(InsufficientCredits::class);
});

test('a cancelled reservation releases everything it held', function () {
    ledgerAllocate(10);
    $r = ledgerReserve(10);
    expect($this->ledger->available($this->account))->toBe(0);

    $this->ledger->releaseAll($r->id);
    expect($this->ledger->available($this->account))->toBe(10)->and($r->refresh()->status)->toBe('settled')
        ->and(LedgerEntry::query()->where('account_id', $this->account->id)->count())->toBe(1);
});

test('security SMS is charged to the platform account and never refused, even below zero (D6-3, D18-2)', function () {
    $platform = $this->ledger->platformAccount();
    $r = ledgerReserve(3, billing: Billing::PlatformSecurity);
    $this->ledger->settle($r->id, 3, 0);

    expect($r->account_id)->toBe($platform->id)->and($this->ledger->balance($platform))->toBe(-3)
        ->and(fn () => ledgerReserve(1, billing: Billing::Platform))->toThrow(InsufficientCredits::class)
        ->and(SmsCreditAccount::query()->where('account_type', 'platform')->count())->toBe(1);
});

test('one school\'s reservations never use another school\'s credits', function () {
    ledgerAllocate(100);
    $other = (string) Str::ulid();

    expect(fn () => ledgerReserve(1, tenant: $other))->toThrow(InsufficientCredits::class)
        ->and($this->ledger->available($this->account))->toBe(100);
});

test('the nightly reconcile detects a cached balance that drifted from the sum', function () {
    ledgerAllocate(10);
    expect($this->ledger->reconcile($this->account->refresh()))->toBeTrue();

    DB::connection('central')->table('sms_credit_accounts')->where('id', $this->account->id)->update(['cached_balance' => 7]);
    expect($this->ledger->reconcile($this->account->refresh()))->toBeFalse()
        ->and($this->account->refresh()->cached_balance)->toBe(10)->and($this->account->reconcile_status)->toBe('mismatch');
});
