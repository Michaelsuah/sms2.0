<?php

declare(strict_types=1);

use App\Modules\Notifications\Actions\NotificationSettings;
use App\Modules\Notifications\Actions\SmsSending;
use App\Modules\Notifications\Http\Controllers\PushSubscriptionController;
use App\Modules\Notifications\Jobs\ApplyDeliveryReport;
use App\Modules\Notifications\Jobs\SendSchoolDelivery;
use App\Modules\Notifications\Livewire\School\InboxPage;
use App\Modules\Notifications\Livewire\School\NotificationSettingsPage;
use App\Modules\Notifications\Livewire\School\SendSmsPage;
use App\Modules\Notifications\Livewire\School\SmsCreditsPage;
use App\Modules\Notifications\Livewire\School\SmsHistoryPage;
use App\Modules\Notifications\Models\Delivery;
use App\Modules\Notifications\Models\InboxNotification;
use App\Modules\Notifications\Models\PushSubscription;
use App\Modules\Notifications\Models\SmsMessage;
use App\Modules\Notifications\Models\SmsTemplate;
use App\Modules\SmsCredits\Ledger\CreditLedger;
use App\Modules\SmsCredits\Models\LedgerEntry;
use App\Modules\SmsCredits\Models\ProviderMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\Fixtures\Identity\Identities;
use Tests\Fixtures\Notifications\Sms;

// Prompt 18 §11 (TEN-03, TEN-05; SMS-01, NOT-01): message content and history stay in each school's database; ledger
// rows are per school; school A's history, balance, templates and inbox are invisible to B; a job for A can never
// consume B's credits or touch B's deliveries; a delivery report lands only in the school that sent the message.

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->a = Sms::school('p18-iso-a');
    $this->b = Sms::school('p18-iso-b');
    $this->adminA = Sms::admin($this->a);
    $this->adminB = Sms::admin($this->b);
    Sms::allocate($this->a, 20);
    Sms::allocate($this->b, 7);
    $this->outcomeA = Identities::in($this->a, fn () => app(SmsSending::class)->send($this->adminA, Sms::draft('individual', 'Private message of school A about Comfort', ['phone' => '0777000020', 'label' => 'Musu Kollie'])));
    $this->deliveryA = Identities::in($this->a, fn () => Delivery::query()->where('channel', 'sms')->sole());
    $this->templateA = Identities::in($this->a, fn () => app(NotificationSettings::class)->saveSmsTemplate($this->adminA, null, 'A only', 'Text of school A'));
    Identities::in($this->a, fn () => (new InboxNotification)->forceFill(['user_id' => $this->adminA->id, 'type_key' => 'features.notice', 'title' => 'Notice of A', 'body' => 'Body of A'])->save());
});

test('isolation: message content and history tables live only in school databases; the central ledger holds quantities only', function () {
    foreach (['notification_requests', 'notification_deliveries', 'notification_attempts', 'notifications', 'sms_messages', 'sms_recipients', 'notification_templates', 'sms_templates', 'notification_preferences', 'push_subscriptions', 'scheduled_notifications'] as $table) {
        expect(Schema::connection('central')->hasTable($table))->toBeFalse($table);
    }
    expect(json_encode(LedgerEntry::query()->get()))->not->toContain('Private message')->not->toContain('0777000020')->not->toContain('Kollie')
        ->and(json_encode(ProviderMessage::query()->get()))->not->toContain('0777000020');
});

test('isolation: school B sees none of A\'s SMS history, balance, saved texts or notices', function () {
    Identities::in($this->b, function () {
        expect(SmsMessage::query()->count())->toBe(0)->and(Delivery::query()->find($this->deliveryA->id))->toBeNull()
            ->and(SmsTemplate::query()->find($this->templateA->id))->toBeNull()->and(InboxNotification::query()->count())->toBe(0);

        Livewire::actingAs($this->adminB, 'school');
        Livewire::test(SmsHistoryPage::class)->assertDontSee('Private message of school A')->assertDontSee('Musu Kollie');
        Livewire::test(SmsCreditsPage::class)->assertSee('data-balance="7"', false)->assertDontSee('data-balance="19"', false);
        Livewire::test(SendSmsPage::class)->assertDontSee('Private message of school A')->assertDontSee('A only');
        Livewire::test(NotificationSettingsPage::class)->assertDontSee('Text of school A');
        Livewire::test(InboxPage::class)->assertDontSee('Notice of A');
    });
});

test('isolation: an id of A given to B\'s pages and actions is "not found" and changes nothing in A', function () {
    $noticeA = Identities::in($this->a, fn () => InboxNotification::query()->value('id'));
    Identities::in($this->b, function () use ($noticeA) {
        Livewire::actingAs($this->adminB, 'school');
        Livewire::test(SendSmsPage::class)->set('cancelReason', 'Not mine')->call('cancel', (string) $this->outcomeA->smsMessageId)->assertHasErrors('form');
        Livewire::test(SmsHistoryPage::class)->set('opened', (string) $this->outcomeA->smsMessageId)->assertDontSee('Musu Kollie');
        Livewire::test(NotificationSettingsPage::class)->call('retireSmsTemplate', $this->templateA->id)->assertHasErrors('form');
        Livewire::test(InboxPage::class)->call('markRead', $noticeA);
    });

    Identities::in($this->a, function () {
        expect(SmsTemplate::query()->whereKey($this->templateA->id)->whereNull('retired_at')->exists())->toBeTrue()
            ->and(InboxNotification::query()->whereNull('read_at')->count())->toBe(1);
    });
});

test('isolation: a job for school A can never consume B\'s credits or touch B\'s deliveries', function () {
    $balanceB = Sms::balance($this->b);
    // A delivery id of A, run as a job of B: nothing is found in B, nothing is sent, B is not charged.
    $before = count(Sms::fake()->sent());
    dispatch((new SendSchoolDelivery($this->deliveryA->id))->forTenant($this->b));
    expect(count(Sms::fake()->sent()))->toBe($before)->and(Sms::balance($this->b))->toBe($balanceB)
        ->and(LedgerEntry::query()->where('account_id', app(CreditLedger::class)->schoolAccount($this->b->id)->id)->where('entry_type', 'consumption')->count())->toBe(0);

    // A send in A is charged to A only.
    Identities::in($this->a, fn () => app(SmsSending::class)->send($this->adminA, Sms::draft('individual', 'Second message of A', ['phone' => '0777000021'])));
    expect(Sms::balance($this->a))->toBe(18)->and(Sms::balance($this->b))->toBe($balanceB);
});

test('isolation: a delivery report lands in the school that sent the message, never in another one', function () {
    $providerId = (string) ProviderMessage::query()->where('tenant_id', $this->a->id)->value('provider_message_id');
    dispatch((new ApplyDeliveryReport($this->deliveryA->id, true, null))->forTenant($this->b));
    expect(Identities::in($this->a, fn () => Delivery::query()->whereKey($this->deliveryA->id)->value('status')))->toBe('sent');

    config(['alt.sms.webhook_secret' => 'iso-secret']);
    $body = json_encode(['reports' => [['id' => $providerId, 'status' => 'delivered']]]);
    $this->call('POST', '/integrations/sms/fake/reports', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_ALT_SMS_SIGNATURE' => hash_hmac('sha256', $body, 'iso-secret')], $body)->assertOk();
    expect(Identities::in($this->a, fn () => Delivery::query()->whereKey($this->deliveryA->id)->value('status')))->toBe('delivered')
        ->and(Identities::in($this->b, fn () => Delivery::query()->count()))->toBe(0);
});

test('isolation: a push subscription belongs to the signed-in user of the resolved school only', function () {
    Identities::in($this->a, fn () => (new PushSubscription)->forceFill(['user_id' => $this->adminA->id, 'endpoint_hash' => PushSubscriptionController::hash('https://push.example.test/a'),
        'endpoint_encrypted' => 'https://push.example.test/a', 'public_key_encrypted' => 'k', 'auth_token_encrypted' => 'a'])->save());
    expect(Identities::in($this->b, fn () => PushSubscription::query()->count()))->toBe(0);
});
