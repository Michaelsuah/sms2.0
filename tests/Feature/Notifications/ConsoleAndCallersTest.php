<?php

declare(strict_types=1);

use App\Modules\FeatureManagement\Notices\FeatureNotice;
use App\Modules\FeatureManagement\Notices\FeatureNoticeChannel;
use App\Modules\FeatureManagement\Runtime\FeatureState;
use App\Modules\LearnerIdentity\Models\IdentityReviewItem;
use App\Modules\LearnerIdentity\Notifications\IdentityReviewNotifier;
use App\Modules\Notifications\Actions\SmsSending;
use App\Modules\Notifications\Adapters\EngineOnboardingNotifier;
use App\Modules\Notifications\Catalog\NotificationTypes;
use App\Modules\Notifications\Engine\NotificationEngine;
use App\Modules\Notifications\Engine\NotificationRequest;
use App\Modules\Notifications\Livewire\Platform\SmsCreditsConsole;
use App\Modules\Notifications\Models\Delivery;
use App\Modules\Notifications\Models\InboxNotification;
use App\Modules\Notifications\Models\Platform\PlatformDelivery;
use App\Modules\Notifications\Models\Platform\PlatformInboxNotification;
use App\Modules\Notifications\Recipients\RecipientSpec;
use App\Modules\SmsCredits\Admin\SmsCreditAdministration;
use App\Modules\SmsCredits\Admin\SmsCreditReports;
use App\Modules\SmsCredits\Api\SmsAccounts;
use App\Modules\SmsCredits\Ledger\CreditLedger;
use App\Modules\SmsCredits\Ledger\LedgerRefused;
use App\Modules\SmsCredits\Models\LedgerEntry;
use App\Modules\SmsCredits\Models\SmsAlert;
use App\Modules\TenantLifecycle\Models\LifecycleNotice;
use App\Modules\TenantLifecycle\Notifications\LifecycleNotifier;
use App\Support\Audit\AuditEvent;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Tests\Fixtures\Identity\Identities;
use Tests\Fixtures\Notifications\Sms;

// §12.5 platform console (SMS-04, SMS-05, D-32, D18-4), §12.6 platform-originated notices (D18-2) and the callers of
// Prompts 06, 08, 12, 13 and 16 now raised through the engine (NOT-01).

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->school = Sms::school('p18-console');
    $this->admin = Sms::admin($this->school);
    $this->operator = Sms::platformAdmin();
});

test('D18-4: a school whose first credits are not entered is listed; an allocation records the agreed amount by hand and clears it', function () {
    app(SmsAccounts::class)->openForNewSchool($this->school->id);
    $reports = app(SmsCreditReports::class);
    expect(collect($reports->balances(['pending' => true])->items())->pluck('tenant_id')->all())->toContain($this->school->id);

    $result = app(SmsCreditAdministration::class)->allocate($this->operator, $this->school->id, 'plan', 500, 'AGR-2026-014', '1500.50', 'LRD', 'First term');
    $entry = LedgerEntry::query()->findOrFail($result['allocation']);
    expect($entry->quantity)->toBe(500)->and((string) $entry->agreed_amount)->toBe('1500.5000')->and($entry->agreed_currency)->toBe('LRD')
        ->and($entry->reference)->toBe('AGR-2026-014')
        ->and(collect($reports->balances(['pending' => true])->items())->pluck('tenant_id')->all())->not->toContain($this->school->id)
        ->and(AuditEvent::query()->where('action', 'sms.credits_allocated')->count())->toBe(1);

    expect(fn () => app(SmsCreditAdministration::class)->allocate($this->operator, $this->school->id, 'topup', 10, 'X1', '12.3456789', 'LRD', null))->toThrow(LedgerRefused::class)
        ->and(fn () => app(SmsCreditAdministration::class)->allocate($this->operator, $this->school->id, 'topup', 10, 'X1', '10', 'EUR', null))->toThrow(LedgerRefused::class);
});

test('only sms.allocate may change credits; sms.view sees the console; corrections need a reason', function () {
    $viewer = Sms::platformAdmin(['sms.view']);
    expect(app(SmsCreditAdministration::class)->canView($viewer))->toBeTrue()
        ->and(fn () => app(SmsCreditAdministration::class)->allocate($viewer, $this->school->id, 'topup', 10, 'REF-1', null, null, null))->toThrow(AuthorizationException::class)
        ->and(fn () => app(SmsCreditAdministration::class)->adjust($this->operator, $this->school->id, 5, 'no'))->toThrow(LedgerRefused::class);

    Livewire::actingAs($viewer, 'platform');
    Livewire::test(SmsCreditsConsole::class)->set('picked', $this->school->id)->set('quantity', '10')->set('reference', 'REF-1')->call('allocate')->assertHasErrors('form');
    expect(Sms::balance($this->school))->toBe(0);

    Livewire::actingAs($this->operator, 'platform');
    Livewire::test(SmsCreditsConsole::class)->set('picked', $this->school->id)->set('quantity', '25')->set('reference', 'REF-2')->call('allocate')->assertHasNoErrors()
        ->set('adjustment', '-5')->set('reason', 'Duplicate allocation of 2 Dec')->call('adjust')->assertHasNoErrors();
    expect(Sms::balance($this->school))->toBe(20);
});

test('reconciliation against capacity bought; settings and platform terms are audited', function () {
    $admin = app(SmsCreditAdministration::class);
    $admin->recordCapacityPurchase($this->operator, 10000, 'orange', '2026-12-01', 'ORANGE-INV-77', '25000', 'USD', null);
    $admin->allocate($this->operator, $this->school->id, 'plan', 3000, 'AGR-1', null, null, null);
    $admin->allocate($this->operator, SmsCreditAdministration::PLATFORM, 'topup', 1000, 'PLAT-1', null, null, null);

    $r = app(SmsCreditReports::class)->reconciliation();
    expect($r['purchased'])->toBe(10000)->and($r['allocated_schools'])->toBe(3000)->and($r['allocated_platform'])->toBe(1000)->and($r['unallocated'])->toBe(6000);

    $admin->updateSetting($this->operator, 'emergency_allowance_credits', 400, 'Board decision of 9 Dec');
    $admin->addPlatformTerm($this->operator, 'Term 1 2026/27', '2026-09-01', '2026-12-20');
    expect(fn () => $admin->addPlatformTerm($this->operator, 'Overlap', '2026-12-01', '2027-01-31'))->toThrow(LedgerRefused::class)
        ->and(AuditEvent::query()->whereIn('action', ['sms.capacity_recorded', 'sms.setting_changed', 'sms.platform_term_added'])->count())->toBe(3)
        ->and(DB::connection('central')->table('sms_capacity_purchases')->value('agreed_amount'))->toBe('25000.0000');
});

test('D18-2: platform notices to an applicant are charged to the platform account; SMS is refused while it is empty, email still goes', function () {
    $engine = app(NotificationEngine::class);
    $request = fn (string $key) => new NotificationRequest(NotificationTypes::ONBOARDING_STATUS, [RecipientSpec::contact('Musu Kollie', 'applicant@example.test', '0777000030')], 'onboarding',
        ['reference' => 'ONB-TEST0001', 'message' => EngineOnboardingNotifier::message('received', 'Hope Academy')], idempotencyKey: $key);

    $engine->raise($request('onb-1'));
    expect(PlatformDelivery::query()->where('channel', 'sms')->value('status'))->toBe('failed')
        ->and(PlatformDelivery::query()->where('channel', 'sms')->value('failure_reason'))->toBe('insufficient_credits')
        ->and(PlatformDelivery::query()->where('channel', 'email')->value('status'))->toBe('sent');

    Sms::allocatePlatform(5);
    $engine->raise($request('onb-2'));
    $ledger = app(CreditLedger::class);
    expect($ledger->balance($ledger->platformAccount()))->toBe(4)->and(Sms::fake()->last()['to'])->toBe('+231777000030')
        ->and(Sms::balance($this->school))->toBe(0);
});

test('callers: identity reviewers, lifecycle and feature notices arrive through the engine, in-app and by email', function () {
    $reviewer = Sms::platformAdmin(['learner_identity.review']);
    app(IdentityReviewNotifier::class)->possibleDuplicate(
        (new IdentityReviewItem)->forceFill(['id' => '01J0000000000000000000REV1']));
    expect(PlatformInboxNotification::query()->where('user_id', $reviewer->id)->where('type_key', 'identity.review_requested')->count())->toBe(1);

    $notice = (new LifecycleNotice)->forceFill(['tenant_id' => $this->school->id, 'stage' => 'suspended', 'audience' => LifecycleNotice::AUDIENCE, 'export_offered' => false,
        'external_delivery' => 'pending_engine', 'due_by' => now(), 'recorded_at' => now()]);
    $notice->save();
    app(LifecycleNotifier::class)->deliver($notice);
    expect(Identities::in($this->school, fn () => InboxNotification::query()->where('user_id', $this->admin->id)->where('type_key', 'lifecycle.notice')->value('title')))
        ->toBe('Your school\'s access is suspended')
        ->and(Identities::in($this->school, fn () => Delivery::query()->where('channel', 'email')->where('recipient_id', $this->admin->id)->exists()))->toBe($this->admin->email !== null)
        ->and(app(LifecycleNotifier::class)->handed())->toContain(['notice' => $notice->id, 'stage' => 'suspended']);

    Identities::in($this->school, function () {
        app(FeatureNoticeChannel::class)->send($this->school, new FeatureNotice(
            '01J0000000000000000000HIS1', 'timetable', 'Timetable', null, FeatureState::Active, now()->toImmutable(), 'Pilot'));
        expect(InboxNotification::query()->where('user_id', $this->admin->id)->where('type_key', 'features.notice')->value('title'))->toBe('Timetable: a change for your school');
    });
});

test('sms:reconcile fails stuck SMS deliveries (releasing their credits), checks balances and raises unusual-use alerts once a day', function () {
    Sms::allocate($this->school, 300);
    // A delivery whose job never ran (a lost queue message): it stays queued with its credits held.
    $queue = Queue::getFacadeRoot();
    Queue::fake();
    Identities::in($this->school, fn () => app(SmsSending::class)->send($this->admin, Sms::draft('individual', 'Stuck', ['phone' => '0777000040'])));
    Queue::swap($queue);
    Identities::in($this->school, fn () => Delivery::query()->where('channel', 'sms')->update(['updated_at' => now()->subDays(2)]));
    $this->artisan('sms:reconcile')->expectsOutputToContain('Stuck SMS deliveries failed (credits released): 1')->assertSuccessful();
    expect(Identities::in($this->school, fn () => Delivery::query()->where('channel', 'sms')->value('status')))->toBe('failed')
        ->and(Sms::balance($this->school))->toBe(300)
        ->and(app(CreditLedger::class)->available(app(CreditLedger::class)->schoolAccount($this->school->id)))->toBe(300);

    [$class] = Sms::classWithGuardians($this->school, $this->admin, 3);
    for ($i = 0; $i < 40; $i++) {
        Identities::in($this->school, fn () => app(SmsSending::class)->send($this->admin, Sms::draft('class', 'Notice '.$i, ['target' => $class->id])));
        RateLimiter::clear('sms-send:'.$this->school->id);
    }
    $this->artisan('sms:reconcile')->expectsOutputToContain('Unusual-consumption alerts: 1')->assertSuccessful();
    $this->artisan('sms:reconcile')->expectsOutputToContain('Unusual-consumption alerts: 0')->assertSuccessful();
    expect(SmsAlert::query()->where('kind', SmsAlert::UNUSUAL)->count())->toBe(1);
});
