<?php

declare(strict_types=1);

use App\Modules\Notifications\Actions\SmsSending;
use App\Modules\Notifications\Models\Delivery;
use App\Modules\Notifications\Models\SmsMessage;
use App\Modules\SmsCredits\Admin\SmsCreditAdministration;
use App\Modules\SmsCredits\Ledger\CreditLedger;
use App\Modules\SmsCredits\Ledger\InsufficientCredits;
use App\Modules\SmsCredits\Ledger\LedgerRefused;
use App\Modules\SmsCredits\Models\EntryType;
use App\Modules\SmsCredits\Models\LedgerEntry;
use App\Modules\SmsCredits\Models\Reservation;
use App\Support\Audit\AuditImmutableException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Fixtures\Identity\Identities;
use Tests\Fixtures\Notifications\Sms;

// Prompt 18 AC3 (§12.5, D-29, D-30; prompt task 5 and 6; SMS-01, SMS-02, SMS-04): the central ledger is append-only (in
// the model and in the database), has no expiry, holds quantities only, its balance is the sum of its entries, every
// send reserves its whole cost atomically before anything is queued, and a correction is a reasoned adjustment. The
// no-overspend proof under 20 parallel processes is Ac3ConcurrencyTest.php.

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->school = Sms::school('p18-ac3');
    $this->admin = Sms::admin($this->school);
    $this->platformAdmin = Sms::platformAdmin();
    $this->ledger = app(CreditLedger::class);
});

test('AC3 D-29: there is no expiry entry type, and no expiry column anywhere in the credit tables', function () {
    $types = array_map(fn (EntryType $t) => $t->value, EntryType::cases());
    expect($types)->toBe(['plan_allocation', 'topup_allocation', 'adjustment', 'consumption', 'refund', 'emergency_use', 'emergency_recovery']);
    foreach (['sms_credit_accounts', 'sms_credit_ledger', 'sms_reservations', 'sms_emergency_allowances'] as $table) {
        expect(implode(' ', Schema::connection('central')->getColumnListing($table)))->not->toContain('expir');
    }
});

test('AC3 §12.5: the ledger holds quantities only; message text and phone numbers stay in the school database', function () {
    app(SmsCreditAdministration::class)->allocate($this->platformAdmin, $this->school->id, 'topup', 5, 'TOPUP-AC3-1', '25.00', 'USD', null);
    Identities::in($this->school, fn () => app(SmsSending::class)->send($this->admin, Sms::draft('individual', 'Confidential: fees reminder for Kpoto.', ['phone' => '0777000041'])));

    $columns = Schema::connection('central')->getColumnListing('sms_credit_ledger');
    expect(array_intersect($columns, ['body', 'message', 'text', 'phone', 'recipient', 'to']))->toBe([])
        ->and(json_encode(DB::connection('central')->table('sms_credit_ledger')->get()))->not->toContain('Confidential')->not->toContain('0777000041')
        ->and(json_encode(DB::connection('central')->table('sms_reservations')->get()))->not->toContain('Confidential')->not->toContain('0777000041')
        ->and(Identities::in($this->school, fn () => SmsMessage::query()->sole()->body))->toBe('Confidential: fees reminder for Kpoto.');
});

test('AC3 §12.5: ledger entries cannot be changed or deleted, in the model or in the database; a correction is a reasoned adjustment', function () {
    app(SmsCreditAdministration::class)->allocate($this->platformAdmin, $this->school->id, 'topup', 10, 'TOPUP-AC3-2', null, null, null);
    $entry = LedgerEntry::query()->sole();

    expect(fn () => $entry->forceFill(['quantity' => 1000])->save())->toThrow(AuditImmutableException::class)
        ->and(fn () => $entry->delete())->toThrow(AuditImmutableException::class)
        ->and(fn () => DB::connection('central')->table('sms_credit_ledger')->where('id', $entry->id)->update(['quantity' => 1000]))->toThrow(QueryException::class)
        ->and(fn () => DB::connection('central')->table('sms_credit_ledger')->where('id', $entry->id)->delete())->toThrow(QueryException::class)
        ->and(fn () => app(SmsCreditAdministration::class)->adjust($this->platformAdmin, $this->school->id, -3, ''))->toThrow(LedgerRefused::class);

    app(SmsCreditAdministration::class)->adjust($this->platformAdmin, $this->school->id, -3, 'Allocated three credits too many by mistake');
    $adjustment = LedgerEntry::query()->where('entry_type', EntryType::Adjustment->value)->sole();
    expect($adjustment->quantity)->toBe(-3)->and($adjustment->reason)->toBe('Allocated three credits too many by mistake')
        ->and(LedgerEntry::query()->find($entry->id)->quantity)->toBe(10)
        ->and(Sms::balance($this->school))->toBe(7)
        ->and((int) LedgerEntry::query()->sum('quantity'))->toBe(7)
        ->and($this->ledger->schoolAccount($this->school->id)->cached_balance)->toBe(7);
});

test('AC3 §12.5: the whole cost (segments × recipients) is reserved before anything is queued; a send the balance cannot cover queues nothing', function () {
    app(SmsCreditAdministration::class)->allocate($this->platformAdmin, $this->school->id, 'topup', 5, 'TOPUP-AC3-3', null, null, null);
    [$class] = Sms::classWithGuardians($this->school, $this->admin, 3);
    $twoParts = str_repeat('Exam timetable is on the notice board. ', 5); // 195 GSM-7 characters: 2 parts × 3 = 6 credits

    try {
        Identities::in($this->school, fn () => app(SmsSending::class)->send($this->admin, Sms::draft('class', $twoParts, ['target' => $class->id])));
        $this->fail('The send should have been refused.');
    } catch (InsufficientCredits $e) {
        expect($e->cost)->toBe(6)->and($e->available)->toBe(5)->and($e->shortfall())->toBe(1);
    }
    expect(Reservation::query()->count())->toBe(0)->and(Sms::fake()->sent())->toBe([])
        ->and(Identities::in($this->school, fn () => [SmsMessage::query()->count(), Delivery::query()->count()]))->toBe([0, 0]);

    $outcome = Identities::in($this->school, fn () => app(SmsSending::class)->send($this->admin, Sms::draft('class', 'Short notice', ['target' => $class->id])));
    $reservation = Reservation::query()->sole();
    expect($outcome->smsCost)->toBe(3)->and($reservation->reserved_quantity)->toBe(3)
        ->and($reservation->consumed_quantity + $reservation->released_quantity)->toBe(3)
        ->and($reservation->status)->toBe(Reservation::SETTLED)
        ->and(Sms::balance($this->school))->toBe(2);
});

test('AC3 D-30: a message refused before acceptance is released, never charged; accepted ones are consumption', function () {
    app(SmsCreditAdministration::class)->allocate($this->platformAdmin, $this->school->id, 'topup', 5, 'TOPUP-AC3-4', null, null, null);
    Sms::fake()->reject('+231777000043');

    Identities::in($this->school, fn () => app(SmsSending::class)->send($this->admin, Sms::draft('individual', 'Refused', ['phone' => '0777000043'])));
    Identities::in($this->school, fn () => app(SmsSending::class)->send($this->admin, Sms::draft('individual', 'Accepted', ['phone' => '0777000044'])));

    expect(Sms::balance($this->school))->toBe(4)
        ->and(LedgerEntry::query()->where('entry_type', EntryType::Consumption->value)->sum('quantity'))->toEqual(-1)
        ->and(LedgerEntry::query()->where('entry_type', EntryType::Refund->value)->count())->toBe(0)
        ->and(Reservation::query()->sum('released_quantity'))->toEqual(1);
});
