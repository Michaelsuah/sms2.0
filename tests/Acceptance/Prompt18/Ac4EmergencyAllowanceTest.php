<?php

declare(strict_types=1);

use App\Modules\AcademicCalendar\Actions\AcademicYears;
use App\Modules\AcademicCalendar\Models\AcademicLevel;
use App\Modules\Notifications\Actions\SmsSending;
use App\Modules\Notifications\Models\Platform\PlatformRequestRecord;
use App\Modules\Notifications\Models\RequestRecord;
use App\Modules\SmsCredits\Admin\SmsCreditAdministration;
use App\Modules\SmsCredits\Ledger\CreditLedger;
use App\Modules\SmsCredits\Ledger\InsufficientCredits;
use App\Modules\SmsCredits\Models\EntryType;
use App\Modules\SmsCredits\Models\LedgerEntry;
use App\Modules\SmsCredits\Models\PlatformTerm;
use App\Modules\SmsCredits\Models\SmsAlert;
use App\Modules\SmsCredits\Support\SmsSettings;
use App\Modules\SmsCredits\Terms\EmergencyTerms;
use App\Support\Audit\AuditEvent;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Fixtures\AcademicCalendar\Academic;
use Tests\Fixtures\Identity\Identities;
use Tests\Fixtures\Notifications\Sms;
use Tests\Fixtures\SchoolRecords\Records;

// Prompt 18 AC4 (D-31, §12.5; prompt task 7; SMS-03): Emergency SMS needs the segregated sms.emergency permission; it
// may go beyond the ordinary balance within the per-school, per-term allowance (central setting, 500 by default),
// creating a negative balance; each use is its own ledger entry linked to user, message and term; AfroLandTech and the
// school's authorized administrators are notified and it is audited; the next allocation recovers as much as possible
// and the rest carries forward; the allowance renews each term and is never added to the ordinary balance; ordinary
// sends stay blocked at or below zero. Term boundaries: the school's academic calendar, else the platform term table
// (D18-1, ADR 0023 §5). Every step runs through the real send action and the real platform console actions.

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-10-05 09:00:00');
    $this->school = Sms::school('p18-ac4');
    $this->admin = Sms::admin($this->school);
    $this->sender = Sms::emergencySender($this->school);
    $this->platformAdmin = Sms::platformAdmin();
    $this->console = app(SmsCreditAdministration::class);
    [$this->class] = Sms::classWithGuardians($this->school, $this->admin, 4); // 4 guardians × 1 segment = 4 credits a message
});

function p18ac4Send(bool $emergency, string $text = 'Flood warning: school is closed today. Please collect your children.'): int
{
    $test = test();

    return Identities::in($test->school, fn () => app(SmsSending::class)->send($emergency ? $test->sender : $test->admin,
        Sms::draft('class', $text, ['target' => $test->class->id, 'emergency' => $emergency])))->smsCost;
}

function p18ac4Refusal(bool $emergency): InsufficientCredits
{
    try {
        p18ac4Send($emergency, 'Ordinary notice: the PTA meets on Friday.');
    } catch (InsufficientCredits $e) {
        return $e;
    }
    test()->fail('The send should have been refused.');
}

test('AC4 D-31: the allowance is 500 credits per school per term by default, and only sms.emergency may use it', function () {
    expect(app(SmsSettings::class)->get(SmsSettings::EMERGENCY_ALLOWANCE))->toBe(500);
    Identities::in($this->school, function () {
        expect(app(SmsSending::class)->canSendEmergency($this->admin))->toBeFalse()
            ->and(app(SmsSending::class)->canSendEmergency($this->sender))->toBeTrue()
            ->and(fn () => app(SmsSending::class)->send($this->admin, Sms::draft('class', 'Emergency', ['target' => $this->class->id, 'emergency' => true])))
            ->toThrow(AuthorizationException::class);
    });
});

test('AC4 D-31: term boundaries come from the school\'s calendar, else from the platform term table', function () {
    $this->console->addPlatformTerm($this->platformAdmin, 'Term 1 2026/2027', '2026-09-01', '2027-01-31');
    expect(Identities::in($this->school, fn () => app(EmergencyTerms::class)->current())->source)->toBe(EmergencyTerms::SOURCE_PLATFORM);

    // Once the school starts its 2026/2027 year, its own calendar decides (its dated top-level part, else the year).
    $term = Identities::in($this->school, function () {
        $year = Records::year($this->admin);
        Academic::structure($this->admin, $year, [AcademicLevel::query()->first() ?? Academic::level($this->admin)]);
        app(AcademicYears::class)->activate($this->admin, $year);

        return app(EmergencyTerms::class)->current();
    });
    expect($term->source)->toBeIn([EmergencyTerms::SOURCE_SCHOOL_PART, EmergencyTerms::SOURCE_SCHOOL_YEAR])
        ->and($term->startsOn->toDateString() >= '2026-09-01')->toBeTrue()->and($term->endsOn->toDateString() <= '2027-07-31')->toBeTrue();
});

test('AC4 D-31: beyond the balance within the allowance, negative balance, one entry per use, notices and audit; refused past the allowance', function () {
    $this->console->addPlatformTerm($this->platformAdmin, 'Term 1 2026/2027', '2026-09-01', '2027-01-31');
    $this->console->updateSetting($this->platformAdmin, SmsSettings::EMERGENCY_ALLOWANCE, 10, 'Smaller allowance for this test');
    $this->console->allocate($this->platformAdmin, $this->school->id, 'topup', 2, 'TOPUP-AC4-1', null, null, null);

    // Ordinary sends are refused beyond the balance and never queued.
    expect(p18ac4Refusal(false)->reason)->toBe(InsufficientCredits::BALANCE);

    // Emergency: 2 ordinary credits, then 2 from the allowance → −2.
    expect(p18ac4Send(true))->toBe(4)->and(Sms::balance($this->school))->toBe(-2);
    // Each use is its own entry (one per delivery that used the allowance), linked to the sender, the message and the term.
    $uses = LedgerEntry::query()->where('entry_type', EntryType::EmergencyUse->value)->get();
    $term = PlatformTerm::query()->sole();
    expect((int) $uses->sum('quantity'))->toBe(-2)
        ->and($uses->pluck('sender_id')->unique()->all())->toBe([$this->sender->id])
        ->and($uses->pluck('message_ref')->unique())->toHaveCount(1)->and($uses->first()->message_ref)->not->toBeNull()
        ->and($uses->pluck('term_key')->unique()->all())->toBe(['platform_term:'.$term->id]);

    // At or below zero, ordinary sends stay blocked; the allowance is not ordinary balance.
    expect(p18ac4Refusal(false)->reason)->toBe(InsufficientCredits::BALANCE);
    $ledger = app(CreditLedger::class);
    $account = $ledger->schoolAccount($this->school->id);
    expect($ledger->available($account))->toBe(-2);

    // Two more emergency messages use the rest of the allowance (2 + 4 + 4 = 10); the next one is refused.
    p18ac4Send(true);
    p18ac4Send(true);
    expect(Sms::balance($this->school))->toBe(-10)
        ->and(LedgerEntry::query()->where('entry_type', EntryType::EmergencyUse->value)->sum('quantity'))->toEqual(-10)
        ->and(p18ac4Refusal(true)->reason)->toBe(InsufficientCredits::ALLOWANCE)
        ->and($ledger->emergencyStatus($account->refresh(), Identities::in($this->school, fn () => app(EmergencyTerms::class)->current())))
        ->toMatchArray(['allowance' => 10, 'used' => 10, 'remaining' => 0]);

    // Every emergency message notified the school's administrators and AfroLandTech once, raised one alert, and was audited.
    expect(SmsAlert::query()->where('kind', SmsAlert::EMERGENCY)->count())->toBe(3)
        ->and(PlatformRequestRecord::query()->where('type_key', 'sms.platform_alert')->count())->toBe(3)
        ->and(Identities::in($this->school, fn () => RequestRecord::query()->where('type_key', 'sms.emergency_used')->count()))->toBe(3)
        ->and(AuditEvent::query()->where('action', 'sms.emergency_used')->count())->toBe(LedgerEntry::query()->where('entry_type', EntryType::EmergencyUse->value)->count());
});

test('AC4 D-31: the allowance renews next term; the next allocation recovers what it can and the rest carries forward', function () {
    $this->console->addPlatformTerm($this->platformAdmin, 'Term 1 2026/2027', '2026-09-01', '2027-01-31');
    $this->console->addPlatformTerm($this->platformAdmin, 'Term 2 2026/2027', '2027-02-01', '2027-07-31');
    $this->console->updateSetting($this->platformAdmin, SmsSettings::EMERGENCY_ALLOWANCE, 8, 'Smaller allowance for this test');

    p18ac4Send(true);
    p18ac4Send(true);
    expect(Sms::balance($this->school))->toBe(-8)->and(p18ac4Refusal(true)->reason)->toBe(InsufficientCredits::ALLOWANCE);

    // A new term: the allowance renews; the balance stays negative (the allowance is never added to it).
    $this->travelTo('2027-02-10 09:00:00');
    expect(p18ac4Send(true))->toBe(4)->and(Sms::balance($this->school))->toBe(-12)
        ->and(LedgerEntry::query()->where('entry_type', EntryType::EmergencyUse->value)->distinct()->count('term_key'))->toBe(2)
        ->and(p18ac4Refusal(false)->reason)->toBe(InsufficientCredits::BALANCE);

    // Partial recovery: 5 credits recover 5 of the 12; 7 carry forward.
    $this->console->allocate($this->platformAdmin, $this->school->id, 'topup', 5, 'TOPUP-AC4-2', null, null, null);
    $first = LedgerEntry::query()->where('entry_type', EntryType::EmergencyRecovery->value)->sole();
    expect($first->recovered_quantity)->toBe(5)->and($first->reason)->toContain('7 credits carry forward')
        ->and(Sms::balance($this->school))->toBe(-7)
        ->and(app(CreditLedger::class)->unrecoveredEmergency(app(CreditLedger::class)->schoolAccount($this->school->id)->id))->toBe(7)
        ->and(p18ac4Refusal(false)->reason)->toBe(InsufficientCredits::BALANCE);

    // The next allocation recovers the rest; ordinary sending works again.
    $this->console->allocate($this->platformAdmin, $this->school->id, 'plan', 20, 'PLAN-AC4-3', null, null, null);
    expect(LedgerEntry::query()->where('entry_type', EntryType::EmergencyRecovery->value)->orderBy('occurred_at')->orderBy('id')->get()->last()->recovered_quantity)->toBe(7)
        ->and(Sms::balance($this->school))->toBe(13)
        ->and(app(CreditLedger::class)->unrecoveredEmergency(app(CreditLedger::class)->schoolAccount($this->school->id)->id))->toBe(0)
        ->and(p18ac4Send(false, 'Ordinary notice: school reopens on Monday.'))->toBe(4)
        ->and(Sms::balance($this->school))->toBe(9);
});
