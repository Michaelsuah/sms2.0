<?php

declare(strict_types=1);

use App\Integrations\Sms\FakeSmsProvider;
use App\Modules\Authorization\Models\Permission;
use App\Modules\Notifications\Actions\NotificationSettings;
use App\Modules\Notifications\Actions\SchoolSmsCredits;
use App\Modules\Notifications\Actions\SmsSending;
use App\Modules\Notifications\Jobs\SendSchoolDelivery;
use App\Modules\Notifications\Livewire\School\SendSmsPage;
use App\Modules\Notifications\Livewire\School\SmsHistoryPage;
use App\Modules\Notifications\Models\Delivery;
use App\Modules\Notifications\Models\DeliveryAttempt;
use App\Modules\Notifications\Models\SmsMessage;
use App\Modules\Notifications\Models\SmsRecipient;
use App\Modules\SmsCredits\Admin\SmsCreditAdministration;
use App\Modules\SmsCredits\Models\Reservation;
use App\Modules\Staff\Actions\StaffRecords;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Fixtures\Identity\Identities;
use Tests\Fixtures\Notifications\Sms;
use Tests\Fixtures\SchoolRecords\Records;

// Prompt 18 AC2 (§12.3 SMS capabilities; prompt task 4; SMS-05, COM-04, COM-05): individual, bulk, class, grade/level,
// parent/teacher/staff/school-wide, emergency, scheduled, templates, queues, tracking, failed handling, history, usage
// tracking and reporting of volume, cost and delivery rate by module and date. Bulk and school-wide sending need their
// own permission (§12.5 school view). Everything runs through the real actions and pages of a provisioned school.

uses(RefreshDatabase::class);

beforeEach(function () {
    CarbonImmutable::setTestNow('2026-12-10 10:00:00');
    $this->school = Sms::school('p18-ac2');
    $this->admin = Sms::admin($this->school);
});

afterEach(fn () => CarbonImmutable::setTestNow());

test('AC2 §12.3: individual, guardian, class, level, parents, teachers, staff and school-wide audiences each reach the right people', function () {
    Sms::allocate($this->school, 200);
    [$classA, $learnersA] = Sms::classWithGuardians($this->school, $this->admin, 3, 'Grade 10A');
    Sms::classWithGuardians($this->school, $this->admin, 2, 'Grade 10B');
    Records::teacher($this->school, $this->admin);
    Identities::in($this->school, fn () => app(StaffRecords::class)->create($this->admin, ['first_name' => 'Jartu', 'last_name' => 'Sumo', 'sex' => 'female',
        'employment_type' => 'full_time', 'start_date' => '2026-08-15', 'phone' => '0886123457', 'position_title' => 'Bursar']));
    $guardian = Identities::in($this->school, fn () => $learnersA[0]->guardians()->value('guardians.id'));

    $send = fn (string $audience, array $options = []) => Identities::in($this->school,
        fn () => app(SmsSending::class)->send($this->admin, Sms::draft($audience, 'Notice for '.$audience, $options)));

    $counts = [
        'individual' => $send('individual', ['phone' => '0777000021', 'label' => 'Musu Kollie'])->recipients,
        'guardian' => $send('guardian', ['target' => $guardian])->recipients,
        'class' => $send('class', ['target' => $classA->id])->recipients,
        'level' => $send('level', ['target' => $classA->class_level_id])->recipients,
        'parents' => $send('parents')->recipients,
        'teachers' => $send('teachers')->recipients,
        'staff' => $send('staff')->recipients,
        'school' => $send('school')->recipients,
    ];

    // Grade 10A and 10B are both Grade 10: the level reaches 5 guardians. The teacher and Jartu Sumo are staff.
    expect($counts)->toBe(['individual' => 1, 'guardian' => 1, 'class' => 3, 'level' => 5, 'parents' => 5, 'teachers' => 1, 'staff' => 2, 'school' => 7]);
    Identities::in($this->school, function () {
        expect(SmsMessage::query()->orderBy('created_at')->orderBy('id')->pluck('audience')->all())
            ->toBe(['individual', 'individual', 'class', 'level', 'parents', 'teachers', 'staff', 'school'])
            ->and(SmsMessage::query()->where('status', 'completed')->count())->toBe(8)
            ->and(SmsRecipient::query()->count())->toBe(25);
    });
    expect(Sms::balance($this->school))->toBe(175)->and(count(Sms::fake()->sent()))->toBe(25);
});

test('AC2 §12.3: people who share a phone number get one SMS, and only that one is charged', function () {
    Sms::allocate($this->school, 10);
    Records::teacher($this->school, $this->admin);                                  // staff phone 0777123456
    Identities::in($this->school, fn () => Records::staff($this->admin, 'Musu', 'Flomo')); // the same phone

    $preview = Identities::in($this->school, fn () => app(SmsSending::class)->preview($this->admin, Sms::draft('staff', 'Staff meeting at 3 pm.')));
    $outcome = Identities::in($this->school, fn () => app(SmsSending::class)->send($this->admin, Sms::draft('staff', 'Staff meeting at 3 pm.')));

    expect($preview->cost)->toBe(1)->and($outcome->smsCost)->toBe(1)->and(count(Sms::fake()->sent()))->toBe(1)
        ->and(Sms::balance($this->school))->toBe(9)
        ->and(Reservation::query()->sole()->status)->toBe(Reservation::SETTLED);
});

test('AC2 §12.5: bulk and school-wide sending need sms.send_bulk; sending at all needs sms.send', function () {
    Sms::allocate($this->school, 20);
    $sender = Identities::schoolUser($this->school, [], ['p18_sender_'.Str::lower(Str::random(5)) => null]);
    Identities::in($this->school, function () use ($sender) {
        $sender->roles()->firstOrFail()->permissions()->attach(Permission::query()->where('key', 'sms.send')->value('id'));
    });
    $nobody = Identities::schoolUser($this->school, [], ['p18_none_'.Str::lower(Str::random(5)) => null]);

    Identities::in($this->school, function () use ($sender, $nobody) {
        $sending = app(SmsSending::class);
        expect($sending->audiences($sender))->toBe(['individual', 'guardian', 'class'])
            ->and($sending->send($sender, Sms::draft('individual', 'One to one', ['phone' => '0777000022']))->recipients)->toBe(1);
        foreach (['level', 'parents', 'teachers', 'staff', 'school'] as $audience) {
            expect(fn () => $sending->send($sender, Sms::draft($audience, 'To everyone', ['target' => $audience === 'level' ? (string) Str::ulid() : null])))
                ->toThrow(AuthorizationException::class);
        }
        expect(fn () => $sending->send($nobody, Sms::draft('individual', 'Hello', ['phone' => '0777000023'])))->toThrow(AuthorizationException::class)
            ->and(SmsMessage::query()->count())->toBe(1);
    });
});

test('AC2 §12.3 queues: ordinary SMS go to the notifications queue, Emergency SMS to the priority queue; a scheduled SMS waits for its time', function () {
    Sms::allocate($this->school, 20);
    app(SmsCreditAdministration::class)->addPlatformTerm(Sms::platformAdmin(), 'Term 1 2026/2027', '2026-09-01', '2027-01-31');
    $sender = Sms::emergencySender($this->school);
    Queue::fake();

    Identities::in($this->school, function () use ($sender) {
        app(SmsSending::class)->send($sender, Sms::draft('individual', 'Ordinary', ['phone' => '0777000024']));
        app(SmsSending::class)->send($sender, Sms::draft('individual', 'Flood: school closed today.', ['phone' => '0777000025', 'emergency' => true]));
        app(SmsSending::class)->send($sender, Sms::draft('individual', 'PTA at 4 pm.', ['phone' => '0777000026', 'scheduledFor' => CarbonImmutable::parse('2026-12-10 15:00:00')]));
    });

    Queue::assertPushedOn('notifications', SendSchoolDelivery::class);
    Queue::assertPushedOn('notifications-priority', SendSchoolDelivery::class);
    Queue::assertPushed(SendSchoolDelivery::class, 2);
    expect(Identities::in($this->school, fn () => SmsMessage::query()->where('status', 'scheduled')->value('scheduled_for')?->toDateTimeString()))->toBe('2026-12-10 15:00:00')
        ->and(Reservation::query()->whereNotNull('scheduled_for')->sole()->reserved_quantity)->toBe(1);

    CarbonImmutable::setTestNow('2026-12-10 15:00:30');
    $this->artisan('notifications:dispatch-scheduled')->expectsOutputToContain('Scheduled sends queued: 1')->assertSuccessful();
    Queue::assertPushed(SendSchoolDelivery::class, 3);
});

test('AC2 §12.3: templates, tracking per recipient and attempt, failed handling, history, usage and reporting by module and date', function () {
    Sms::allocate($this->school, 20);
    config(['alt.sms.webhook_secret' => 'ac2-secret']);
    Sms::fake()->reject('+231777000032');

    // Templates: a saved message fills the composer.
    $template = Identities::in($this->school, fn () => app(NotificationSettings::class)->saveSmsTemplate($this->admin, null, 'Report cards', 'Report cards are ready for collection on Friday.'));
    Identities::in($this->school, function () use ($template) {
        Livewire::actingAs($this->admin, 'school');
        Livewire::test(SendSmsPage::class)->set('template', $template->id)->assertSet('message', 'Report cards are ready for collection on Friday.');
    });

    $first = Identities::in($this->school, fn () => app(SmsSending::class)->send($this->admin, Sms::draft('individual', $template->body, ['phone' => '0777000031', 'label' => 'Musu Kollie'])));
    $second = Identities::in($this->school, fn () => app(SmsSending::class)->send($this->admin, Sms::draft('individual', $template->body, ['phone' => '0777000032', 'label' => 'Kebeh Flomo'])));

    // Tracking: a signed delivery report marks the first message delivered.
    $accepted = array_values(array_filter(Sms::fake()->sent(), fn (array $m) => $m['to'] === '+231777000031'));
    expect($accepted)->toHaveCount(1);
    $body = json_encode(['reports' => [['id' => $accepted[0]['id'], 'status' => 'delivered']]]);
    $this->call('POST', '/integrations/sms/fake/reports', [], [], [], ['CONTENT_TYPE' => 'application/json',
        'HTTP_'.str_replace('-', '_', strtoupper(FakeSmsProvider::SIGNATURE_HEADER)) => hash_hmac('sha256', $body, 'ac2-secret')], $body)->assertOk()->assertJson(['applied' => 1]);

    Identities::in($this->school, function () use ($first, $second) {
        $delivered = Delivery::query()->where('sms_message_id', $first->smsMessageId)->sole();
        $failed = Delivery::query()->where('sms_message_id', $second->smsMessageId)->sole();
        expect($delivered->status)->toBe('delivered')->and($delivered->queued_at)->not->toBeNull()->and($delivered->sent_at)->not->toBeNull()
            ->and($delivered->delivered_at)->not->toBeNull()
            ->and(DeliveryAttempt::query()->where('delivery_id', $delivered->id)->orderBy('occurred_at')->pluck('outcome')->all())->toBe(['accepted', 'delivered'])
            // Failed handling: refused before acceptance, never charged, kept with its reason for the sender.
            ->and($failed->status)->toBe('failed')->and($failed->failure_class)->toBe('pre_acceptance')->and($failed->failed_at)->not->toBeNull()
            ->and($failed->failure_reason)->not->toBeNull()
            ->and(DeliveryAttempt::query()->where('delivery_id', $failed->id)->pluck('outcome')->all())->toBe(['rejected']);

        // History and reporting (volume, credits, delivery rate) by module and by day, on the history page.
        Livewire::actingAs($this->admin, 'school');
        $page = Livewire::test(SmsHistoryPage::class)->set('opened', $second->smsMessageId)->assertSee('Kebeh Flomo');
        $report = $page->viewData('report')->map(fn ($r) => (array) $r)->all();
        expect($report)->toHaveCount(1)
            ->and($report[0])->toMatchArray(['module' => 'sms', 'messages' => 2, 'recipients' => 2, 'credits' => 1, 'delivered' => 1, 'accepted' => 1, 'failed' => 1])
            ->and($page->viewData('daily')->map(fn ($r) => [$r->day, (int) $r->messages, (int) $r->credits])->all())->toBe([['2026-12-10', 2, 1]])
            ->and($page->viewData('recipients')->pluck('status')->all())->toBe(['failed']);

        // Usage tracking for the school: by module, user and date (charged credits only, D-30).
        $usage = app(SchoolSmsCredits::class);
        $from = CarbonImmutable::parse('2026-12-01');
        $to = CarbonImmutable::parse('2026-12-31');
        expect($usage->usage('module', $from, $to))->toBe([['key' => 'sms', 'credits' => 1]])
            ->and($usage->usage('user', $from, $to))->toBe([['key' => $this->admin->name, 'credits' => 1]])
            ->and($usage->usage('date', $from, $to))->toBe([['key' => '2026-12-10', 'credits' => 1]]);
    });
    expect(Sms::balance($this->school))->toBe(19);
});
