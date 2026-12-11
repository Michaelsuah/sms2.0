<?php

declare(strict_types=1);

use App\Integrations\Push\PushEndpoints;
use App\Integrations\Push\PushOutcome;
use App\Integrations\Push\PushProvider;
use App\Integrations\Push\PushTarget;
use App\Modules\Authorization\Models\Permission;
use App\Modules\Notifications\Actions\SmsSending;
use App\Modules\Notifications\Catalog\NotificationTypes;
use App\Modules\Notifications\Engine\Channel;
use App\Modules\Notifications\Engine\DeliveryRunner;
use App\Modules\Notifications\Engine\NotificationEngine;
use App\Modules\Notifications\Engine\NotificationRefused;
use App\Modules\Notifications\Engine\NotificationRequest;
use App\Modules\Notifications\Livewire\School\SendSmsPage;
use App\Modules\Notifications\Models\Delivery;
use App\Modules\Notifications\Models\PushSubscription;
use App\Modules\Notifications\Models\SmsMessage;
use App\Modules\Notifications\Recipients\RecipientSpec;
use App\Modules\Notifications\Recipients\SchoolDirectory;
use App\Modules\Notifications\Stores\SchoolStore;
use App\Modules\SmsCredits\Ledger\CreditLedger;
use App\Modules\SmsCredits\Ledger\ReservationRequest;
use App\Modules\SmsCredits\Models\Billing;
use App\Modules\SmsCredits\Models\LedgerEntry;
use App\Modules\SmsCredits\Models\ProviderMessage;
use App\Modules\SmsCredits\Models\Reservation;
use App\Modules\Staff\Actions\StaffRecords;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Fixtures\Identity\Identities;
use Tests\Fixtures\Notifications\Sms;

// Prompt 18 independent reviews (docs/evidence/PROMPT_18/REVIEW_RESOLUTION.md): each fixed finding has a test here.

uses(RefreshDatabase::class);

beforeEach(function () {
    CarbonImmutable::setTestNow('2026-12-10 09:00:00');
    $this->school = Sms::school('p18-review');
    $this->admin = Sms::admin($this->school);
});

afterEach(fn () => CarbonImmutable::setTestNow());

test('B1: a scheduled send that was already dispatched cannot be cancelled, and its credits stay charged', function () {
    Sms::allocate($this->school, 5);
    $outcome = Identities::in($this->school, fn () => app(SmsSending::class)->send($this->admin,
        Sms::draft('individual', 'PTA at 4 pm.', ['phone' => '0777000061', 'scheduledFor' => CarbonImmutable::parse('2026-12-10 15:00:00')])));

    CarbonImmutable::setTestNow('2026-12-10 15:00:30');
    $this->artisan('notifications:dispatch-scheduled')->assertSuccessful();

    Identities::in($this->school, function () use ($outcome) {
        expect(fn () => app(NotificationEngine::class)->cancelScheduled($outcome->requestId, $this->admin->id, 'Too late'))
            ->toThrow(NotificationRefused::class, 'no longer waiting');
    });
    expect(Sms::balance($this->school))->toBe(4)
        ->and(Reservation::query()->sole()->consumed_quantity)->toBe(1)
        ->and(Reservation::query()->sole()->released_quantity)->toBe(0);
});

test('B2: a delivery the provider accepted is charged when the job gives up; one it never accepted is released', function () {
    Sms::allocate($this->school, 5);
    Queue::fake();
    Identities::in($this->school, function () {
        app(SmsSending::class)->send($this->admin, Sms::draft('individual', 'Accepted, then the worker died', ['phone' => '0777000062']));
        app(SmsSending::class)->send($this->admin, Sms::draft('individual', 'Never reached the provider', ['phone' => '0777000063']));
    });

    Identities::in($this->school, function () {
        [$accepted, $lost] = Delivery::query()->where('channel', 'sms')->orderBy('created_at')->orderBy('id')->get()->all();
        Delivery::query()->whereKey([$accepted->id, $lost->id])->update(['status' => 'sending']);
        (new ProviderMessage)->forceFill(['provider' => 'fake', 'provider_message_id' => 'fake-'.Str::ulid(), 'tenant_id' => $this->school->id,
            'delivery_id' => $accepted->id, 'segments' => 1, 'status' => ProviderMessage::ACCEPTED])->save();

        app(DeliveryRunner::class)->giveUp(app(SchoolStore::class), $accepted->id, 'gave_up');
        app(DeliveryRunner::class)->giveUp(app(SchoolStore::class), $lost->id, 'gave_up');
        app(DeliveryRunner::class)->giveUp(app(SchoolStore::class), $accepted->id, 'gave_up'); // a second call changes nothing

        expect($accepted->refresh()->status)->toBe('sent')->and($lost->refresh()->status)->toBe('failed')->and($lost->failure_class)->toBe('pre_acceptance');
    });
    expect(Sms::balance($this->school))->toBe(4)
        ->and(LedgerEntry::query()->where('entry_type', 'consumption')->count())->toBe(1)
        ->and(Reservation::query()->where('status', Reservation::SETTLED)->count())->toBe(2);
});

test('B2/S3: a delivery report that arrives before the worker marked the SMS sent completes it first', function () {
    Sms::allocate($this->school, 5);
    Queue::fake();
    Identities::in($this->school, fn () => app(SmsSending::class)->send($this->admin, Sms::draft('individual', 'Fast report', ['phone' => '0777000064'])));
    Identities::in($this->school, function () {
        $delivery = Delivery::query()->where('channel', 'sms')->sole();
        $delivery->forceFill(['status' => 'sending'])->save();
        (new ProviderMessage)->forceFill(['provider' => 'fake', 'provider_message_id' => 'fake-fast', 'tenant_id' => $this->school->id,
            'delivery_id' => $delivery->id, 'segments' => 1, 'status' => ProviderMessage::ACCEPTED])->save();

        app(DeliveryRunner::class)->applyReport(app(SchoolStore::class), $delivery->id, true, null);
        expect($delivery->refresh()->status)->toBe('delivered');
    });
    expect(Sms::balance($this->school))->toBe(4);
});

test('S2: sms:reconcile releases a reservation left open by a worker that died before the message was recorded', function () {
    Sms::allocate($this->school, 10);
    $ledger = app(CreditLedger::class);
    $reservation = $ledger->reserve(new ReservationRequest($this->school->id, (string) Str::ulid(), Billing::School, 'sms', 6, $this->admin->id, false, null));
    DB::connection('central')->table('sms_reservations')->where('id', $reservation->id)->update(['created_at' => CarbonImmutable::now()->subDays(2)]);
    expect($ledger->available($ledger->schoolAccount($this->school->id)))->toBe(4);

    $this->artisan('sms:reconcile')->expectsOutputToContain('Stale reservations released: 1')->assertSuccessful();
    expect($reservation->refresh()->status)->toBe(Reservation::SETTLED)
        ->and($ledger->available($ledger->schoolAccount($this->school->id)))->toBe(10)
        ->and(Sms::balance($this->school))->toBe(10);
});

test('B3: a send refused for lack of credits can be sent again after a top-up, from the same page', function () {
    Sms::allocate($this->school, 1);
    Identities::in($this->school, function () {
        Livewire::actingAs($this->admin, 'school');
        $page = Livewire::test(SendSmsPage::class)->set('audience', 'individual')->set('phone', '0777000065')
            ->set('message', str_repeat('Long notice about the end-of-term programme. ', 5))->call('send')->assertHasErrors('form');

        Sms::allocate($this->school, 10);
        $page->call('send')->assertHasNoErrors();
        expect(SmsMessage::query()->where('status', 'completed')->count())->toBe(1);
    });
});

test('S1: every recipient without a phone keeps its own "skipped" row', function () {
    Sms::allocate($this->school, 5);
    Identities::in($this->school, function () {
        foreach (['Kebeh', 'Mamie', 'Saye'] as $i => $first) {
            app(StaffRecords::class)->create($this->admin, ['first_name' => $first, 'last_name' => 'Gono', 'sex' => 'female', 'employment_type' => 'full_time',
                'start_date' => '2026-08-15', 'position_title' => 'Cook', ...($i === 0 ? ['phone' => '0777000066'] : [])]);
        }
        $outcome = app(SmsSending::class)->send($this->admin, Sms::draft('staff', 'Staff meeting at 3 pm.'));

        expect($outcome->skipped)->toBe(2)
            ->and(Delivery::query()->where('channel', 'sms')->where('status', 'skipped')->count())->toBe(2)
            ->and(Delivery::query()->where('channel', 'sms')->where('status', 'sent')->count())->toBe(1);
    });
});

test('S4: only school messages can be scheduled', function () {
    $request = new NotificationRequest(NotificationTypes::SMS_PLATFORM_ALERT, [RecipientSpec::group('holders', ['permissions' => ['sms.view']])], 'sms',
        ['title' => 'T', 'message' => 'M'], scheduledFor: CarbonImmutable::parse('2026-12-11 09:00:00'));

    expect(fn () => app(NotificationEngine::class)->send($request))->toThrow(NotificationRefused::class, 'Only school messages can be scheduled');
});

test('H2: a single guardian may be messaged only within the sender\'s class scope', function () {
    Sms::allocate($this->school, 5);
    [$class, $learners] = Sms::classWithGuardians($this->school, $this->admin, 1, 'Grade 10A');
    [$other, $otherLearners] = Sms::classWithGuardians($this->school, $this->admin, 1, 'Grade 10B');
    $sender = Identities::schoolUser($this->school, [], ['p18_scoped_'.Str::lower(Str::random(5)) => null]);
    Identities::in($this->school, function () use ($sender) {
        $sender->roles()->firstOrFail()->permissions()->attach(Permission::query()->where('key', 'sms.send')->value('id'));
    });

    Identities::in($this->school, function () use ($sender, $class, $learners, $otherLearners) {
        $guardian = $learners[0]->guardians()->value('guardians.id');
        $otherGuardian = $otherLearners[0]->guardians()->value('guardians.id');
        expect(app(SchoolDirectory::class)->guardianInSections($guardian, [$class->id]))->toBeTrue()
            ->and(app(SchoolDirectory::class)->guardianInSections($otherGuardian, [$class->id]))->toBeFalse()
            // A sender with no class assignment (and no school-wide scope) cannot reach any single guardian ...
            ->and(fn () => app(SmsSending::class)->send($sender, Sms::draft('guardian', 'Hello', ['target' => $guardian])))->toThrow(AuthorizationException::class)
            // ... while a school-wide administrator can.
            ->and(app(SmsSending::class)->send($this->admin, Sms::draft('guardian', 'Hello', ['target' => $otherGuardian]))->recipients)->toBe(1);
    });
});

test('H1: push subscriptions accept browser push services only: never internal hosts, IP literals, other ports or user information', function (string $endpoint, bool $allowed) {
    expect(PushEndpoints::allowed($endpoint))->toBe($allowed);
})->with([
    ['https://fcm.googleapis.com/fcm/send/abc', true],
    ['https://updates.push.services.mozilla.com/wpush/v2/abc', true],
    ['https://web.push.apple.com/QGx', true],
    ['https://wns2-par02p.notify.windows.com/w/?token=abc', true],
    ['http://fcm.googleapis.com/fcm/send/abc', false],
    ['https://169.254.169.254/latest/meta-data', false],
    ['https://10.0.0.5:8443/x', false],
    ['https://[::1]/x', false],
    ['https://mysql:3306/', false],
    ['https://fcm.googleapis.com:8443/x', false],
    ['https://user:pass@fcm.googleapis.com/x', false],
    ['https://fcm.googleapis.com.evil.example/x', false],
    ['https://evilfcm.googleapis.com.example/x', false],
]);

test('H1: the subscription endpoint refuses an internal URL and stores a push-service one', function () {
    Identities::fullySignedIn($this->admin, $this->school);
    // Keys shaped like a browser's (base64url: a 65-byte P-256 point and a 16-byte secret), generated here so no
    // key-like literal is committed (Gitleaks; .gitleaks.toml second allowlist for the value an earlier commit held).
    $b64url = fn (string $bytes) => rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    $keys = ['p256dh' => $b64url("\x04".random_bytes(64)), 'auth' => $b64url(random_bytes(16))];

    $this->postJson(route('school.push.subscribe'), ['endpoint' => 'https://169.254.169.254/latest', 'keys' => $keys])->assertStatus(422);
    $this->postJson(route('school.push.subscribe'), ['endpoint' => 'https://fcm.googleapis.com/fcm/send/abc', 'keys' => $keys])->assertNoContent();
    expect(Identities::in($this->school, fn () => PushSubscription::query()->count()))->toBe(1);
});

test('M1: message and notice text is encrypted at rest in the school database', function () {
    Sms::allocate($this->school, 5);
    Identities::in($this->school, function () {
        app(SmsSending::class)->send($this->admin, Sms::draft('individual', 'Private: fees reminder for Kpoto.', ['phone' => '0777000067']));
        expect(json_encode(DB::connection('tenant')->table('sms_messages')->get()))->not->toContain('fees reminder')
            ->and(SmsMessage::query()->sole()->body)->toBe('Private: fees reminder for Kpoto.');
    });
});

test('M2/M3: a push carries a generic title and a link only; only an expired subscription is revoked', function () {
    $push = new class implements PushProvider
    {
        /** @var list<array{0: string, 1: string, 2: string|null}> */
        public array $sent = [];

        public function configured(): bool
        {
            return true;
        }

        public function send(PushTarget $target, string $title, ?string $url = null): PushOutcome
        {
            $this->sent[] = [$target->endpoint, $title, $url];

            return str_contains($target->endpoint, 'gone') ? PushOutcome::Expired : (str_contains($target->endpoint, 'busy') ? PushOutcome::Failed : PushOutcome::Sent);
        }
    };
    app()->instance(PushProvider::class, $push);
    app()->forgetInstance(NotificationEngine::class);

    Identities::in($this->school, function () use ($push) {
        foreach (['gone', 'busy', 'ok'] as $name) {
            (new PushSubscription)->forceFill(['user_id' => $this->admin->id, 'endpoint_hash' => hash('sha256', $name),
                'endpoint_encrypted' => "https://fcm.googleapis.com/fcm/send/{$name}", 'public_key_encrypted' => 'k', 'auth_token_encrypted' => 'a'])->save();
        }
        app(NotificationEngine::class)->raise(new NotificationRequest(NotificationTypes::FEATURE_NOTICE, [RecipientSpec::user($this->admin->id)], 'features',
            ['feature' => 'Timetable', 'summary' => 'Private detail: Timetable for Grade 7 changed.'], channels: [Channel::Push]));

        expect($push->sent)->toHaveCount(3)
            ->and(collect($push->sent)->pluck(1)->unique()->all())->toBe(['You have a new notice'])
            ->and(collect($push->sent)->pluck(2)->unique()->all())->toBe(['/notifications'])
            ->and(json_encode($push->sent))->not->toContain('Private detail')->not->toContain('Timetable');

        $revoked = PushSubscription::query()->get()->mapWithKeys(fn (PushSubscription $s) => [$s->endpoint_hash => $s->revoked_at !== null]);
        expect($revoked[hash('sha256', 'gone')])->toBeTrue()
            ->and($revoked[hash('sha256', 'busy')])->toBeFalse()
            ->and($revoked[hash('sha256', 'ok')])->toBeFalse()
            ->and(Delivery::query()->where('channel', 'push')->sole()->status)->toBe('sent');
    });
});
