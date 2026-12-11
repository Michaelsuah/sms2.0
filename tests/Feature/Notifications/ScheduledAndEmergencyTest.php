<?php

declare(strict_types=1);

use App\Modules\Notifications\Actions\SmsSending;
use App\Modules\Notifications\Models\Delivery;
use App\Modules\Notifications\Models\Platform\PlatformRequestRecord;
use App\Modules\Notifications\Models\RequestRecord;
use App\Modules\Notifications\Models\SmsMessage;
use App\Modules\SmsCredits\Admin\SmsCreditAdministration;
use App\Modules\SmsCredits\Ledger\CreditLedger;
use App\Modules\SmsCredits\Ledger\InsufficientCredits;
use App\Modules\SmsCredits\Models\LedgerEntry;
use App\Modules\SmsCredits\Models\Reservation;
use App\Modules\SmsCredits\Models\SmsAlert;
use App\Support\Audit\AuditEvent;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Fixtures\Identity\Identities;
use Tests\Fixtures\Notifications\Sms;

// §12.3 scheduled SMS (D18-5: reserved when scheduled, released on cancel) and Emergency SMS (D-31, SMS-03).

uses(RefreshDatabase::class);

beforeEach(function () {
    CarbonImmutable::setTestNow('2026-12-10 09:00:00');
    $this->school = Sms::school('p18-sched');
    $this->admin = Sms::admin($this->school);
});

afterEach(fn () => CarbonImmutable::setTestNow());

test('D18-5: a scheduled SMS reserves its credits at once, is sent when its time comes, and a cancelled one releases them', function () {
    Sms::allocate($this->school, 10);
    $sending = fn () => app(SmsSending::class);
    $later = CarbonImmutable::parse('2026-12-10 15:00:00');

    $outcome = Identities::in($this->school, fn () => $sending()->send($this->admin, Sms::draft('individual', 'Reminder: PTA meeting today at 4 pm.', ['phone' => '0777000010', 'scheduledFor' => $later])));
    expect($outcome->scheduled)->toBeTrue()
        ->and(Sms::fake()->sent())->toBe([])
        ->and(Reservation::query()->sole()->scheduled_for?->toDateTimeString())->toBe('2026-12-10 15:00:00');
    $available = fn () => app(CreditLedger::class)->available(app(CreditLedger::class)->schoolAccount($this->school->id));
    expect($available())->toBe(9);

    $this->artisan('notifications:dispatch-scheduled')->expectsOutputToContain('queued: 0')->assertSuccessful();
    CarbonImmutable::setTestNow('2026-12-10 15:00:30');
    $this->artisan('notifications:dispatch-scheduled')->expectsOutputToContain('queued: 1')->assertSuccessful();
    expect(Sms::fake()->last()['to'])->toBe('+231777000010')->and(Sms::balance($this->school))->toBe(9);

    $second = Identities::in($this->school, fn () => $sending()->send($this->admin, Sms::draft('individual', 'Second reminder.', ['phone' => '0777000011', 'scheduledFor' => CarbonImmutable::parse('2026-12-11 08:00:00')])));
    expect($available())->toBe(8);
    Identities::in($this->school, fn () => $sending()->cancel($this->admin, (string) $second->smsMessageId, 'Meeting moved'));
    expect($available())->toBe(9)->and(Sms::balance($this->school))->toBe(9)
        ->and(Identities::in($this->school, fn () => SmsMessage::query()->whereKey($second->smsMessageId)->value('status')))->toBe('cancelled')
        ->and(Identities::in($this->school, fn () => Delivery::query()->where('status', 'cancelled')->count()))->toBe(1);
    CarbonImmutable::setTestNow('2026-12-11 08:01:00');
    $this->artisan('notifications:dispatch-scheduled')->expectsOutputToContain('queued: 0')->assertSuccessful();
});

test('D-31: an Emergency SMS needs the segregated permission and the Emergency SMS feature', function () {
    Identities::in($this->school, function () {
        expect(fn () => app(SmsSending::class)->send($this->admin, Sms::draft('individual', 'Flood: school closed today.', ['phone' => '0777000012', 'emergency' => true])))
            ->toThrow(AuthorizationException::class);
    });
});

test('D-31: beyond the balance an Emergency SMS uses the term allowance, goes negative, is audited and notifies the school and AfroLandTech', function () {
    Sms::allocate($this->school, 1);
    // The fixture year is still a draft, so the D18-1 fallback applies: AfroLandTech's own platform term.
    app(SmsCreditAdministration::class)->addPlatformTerm(Sms::platformAdmin(), 'Term 1 2026/2027', '2026-09-01', '2027-01-31');
    $sender = Sms::emergencySender($this->school);
    [$class] = Sms::classWithGuardians($this->school, $this->admin, 3);

    Identities::in($this->school, function () use ($class) {
        expect(fn () => app(SmsSending::class)->send($this->admin, Sms::draft('class', 'Ordinary notice', ['target' => $class->id])))->toThrow(InsufficientCredits::class);
    });
    $outcome = Identities::in($this->school, fn () => app(SmsSending::class)->send($sender, Sms::draft('class', 'Flood: school closed today. Collect your children.', ['target' => $class->id, 'emergency' => true])));

    expect($outcome->smsCost)->toBe(3)->and(Sms::balance($this->school))->toBe(-2)
        ->and((int) LedgerEntry::query()->where('entry_type', 'emergency_use')->sum('quantity'))->toBe(-2)
        ->and(LedgerEntry::query()->where('entry_type', 'emergency_use')->first()->sender_id)->toBe($sender->id)
        ->and(LedgerEntry::query()->where('entry_type', 'emergency_use')->first()->term_key)->not->toBeNull()
        ->and(SmsAlert::query()->where('kind', SmsAlert::EMERGENCY)->count())->toBe(1)
        ->and(AuditEvent::query()->where('action', 'sms.emergency_used')->count())->toBe(LedgerEntry::query()->where('entry_type', 'emergency_use')->count()) // one audit per use
        ->and(Identities::in($this->school, fn () => RequestRecord::query()->where('type_key', 'sms.emergency_used')->count()))->toBe(1)
        ->and(PlatformRequestRecord::query()->where('type_key', 'sms.platform_alert')->count())->toBe(1);

    // Non-emergency sends stay blocked while the balance is at or below zero.
    Identities::in($this->school, function () {
        expect(fn () => app(SmsSending::class)->send($this->admin, Sms::draft('individual', 'Ordinary', ['phone' => '0777000013'])))->toThrow(InsufficientCredits::class);
    });
});
