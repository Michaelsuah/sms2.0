<?php

declare(strict_types=1);

use App\Modules\FeatureManagement\Activation\ActivationService;
use App\Modules\FeatureManagement\Activation\FeatureChangeRefused;
use App\Modules\FeatureManagement\Models\TenantFeatureStateChange;
use App\Modules\FeatureManagement\Notices\FeatureNotice;
use App\Modules\FeatureManagement\Notices\FeatureNoticeChannel;
use App\Modules\FeatureManagement\Notices\SendFeatureNotice;
use App\Modules\FeatureManagement\Runtime\FeatureState;
use App\Modules\FeatureManagement\Runtime\RuntimeFeatureGate;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\Audit\AuditEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Fixtures\FeatureManagement\Features;
use Tests\Fixtures\FeatureManagement\SampleLoanPolicy;
use Tests\Fixtures\FeatureManagement\SampleModule;
use Tests\Fixtures\Identity\Identities;

// AC3 (FEA-04, §8.7.4, §12.6, D-66): deactivation never deletes data; there is an impact preview (pending items,
// dependent modules, affected users); pending items are completed, cancelled with a reason or carried into Read-only;
// the school's administrators are notified (queued); everything is audited; reactivation restores full use.

uses(RefreshDatabase::class);

beforeEach(function () {
    SampleModule::registerPendingItems();
    $this->admin = Features::platformUser();
    $this->school = Features::sampleSchool('ac3');
    Features::activate($this->admin, $this->school);
    $this->librarian = Identities::schoolUser($this->school, [], ['librarian' => null]);

    Identities::in($this->school, function () {
        foreach (range(1, 5) as $i) {
            SampleModule::add('Returned book '.$i);
        }
        $this->pending = SampleModule::add('Book on request', 'pending');
    });
});

function loansIn(Tenant $school): int
{
    return Identities::in($school, fn () => SampleModule::count());
}

test('AC3: the impact preview shows pending items, dependent modules and affected users, built inside the school', function () {
    $service = app(ActivationService::class);
    $id = $service->requestPreview($this->admin, $this->school, 'library', FeatureState::Inactive);
    $preview = $service->preview($this->school, $id);

    expect($preview)->not->toBeNull()
        ->and(array_keys($preview->pendingItems))->toBe(['sample_loan:'.$this->pending])
        ->and($preview->pendingItems['sample_loan:'.$this->pending]['label'])->toStartWith('Pending loan request')
        ->and($preview->affectedUsers)->toBe(1)
        ->and($preview->activeDependents)->toBe([])
        ->and($preview->features)->toBe(['library']);
});

test('AC3: an active dependent module is shown and blocks the change until it is changed first', function () {
    Features::enable($this->school, 'live_classes');
    $service = app(ActivationService::class);
    $id = $service->requestPreview($this->admin, $this->school, 'learning', FeatureState::Inactive);

    expect($service->preview($this->school, $id)->activeDependents)->toBe(['live_classes' => 'Live Virtual Classroom'])
        ->and(fn () => $service->deactivate($this->admin, $this->school, 'learning', FeatureState::Inactive, 'Not used', $id, []))
        ->toThrow(FeatureChangeRefused::class, 'must be changed first');
});

test('AC3: a pending item without a decision blocks the deactivation; nothing is silently dropped', function () {
    expect(fn () => Features::deactivate($this->admin, $this->school, FeatureState::Inactive))
        ->toThrow(FeatureChangeRefused::class, 'Each pending item must be completed');

    // Carrying into Read-only is not possible for an Inactive target.
    expect(fn () => Features::deactivate($this->admin, $this->school, FeatureState::Inactive, ['sample_loan:'.$this->pending => ['action' => 'carry']]))
        ->toThrow(FeatureChangeRefused::class);
});

test('AC3: deactivation to Inactive keeps every row (count before = after); a cancelled item is cancelled with its reason, not deleted', function () {
    $before = loansIn($this->school);

    Features::deactivate($this->admin, $this->school, FeatureState::Inactive, ['sample_loan:'.$this->pending => ['action' => 'cancel', 'reason' => 'Library closed for the term']]);

    expect(loansIn($this->school))->toBe($before)
        ->and(Identities::in($this->school, fn () => SampleModule::db()->table(SampleModule::TABLE)->where('id', $this->pending)->first()))
        ->status->toBe('cancelled')->cancel_reason->toBe('Library closed for the term');

    $change = TenantFeatureStateChange::query()->where('tenant_id', $this->school->id)->where('event', 'changed')->where('to_state', 'inactive')->sole();
    expect($change->from_state)->toBe(FeatureState::Active)
        ->and($change->impact['pending_items'])->toBe(1)
        ->and($change->impact['affected_users'])->toBe(1)
        ->and($change->resolutions['sample_loan:'.$this->pending]['action'])->toBe('cancelled');
});

test('AC3: carrying into Read-only keeps the pending item as it is', function () {
    Features::deactivate($this->admin, $this->school, FeatureState::ReadOnly, ['sample_loan:'.$this->pending => ['action' => 'carry']]);

    expect(Identities::in($this->school, fn () => SampleModule::db()->table(SampleModule::TABLE)->where('id', $this->pending)->value('status')))->toBe('pending')
        ->and(TenantFeatureStateChange::query()->where('to_state', 'read_only')->where('event', 'changed')->sole()->resolutions['sample_loan:'.$this->pending]['action'])->toBe('carried');
});

test('AC3: a pending item added after the preview blocks the queued change (recorded in the history)', function () {
    $service = app(ActivationService::class);
    $id = $service->requestPreview($this->admin, $this->school, 'library', FeatureState::Inactive);
    Identities::in($this->school, fn () => SampleModule::add('Late request', 'pending'));

    $service->deactivate($this->admin, $this->school, 'library', FeatureState::Inactive, 'Closing', $id,
        ['sample_loan:'.$this->pending => ['action' => 'cancel', 'reason' => 'Closed']]);

    expect(TenantFeatureStateChange::query()->where('event', 'blocked')->sole()->reason)->toContain('1 pending item(s) have no decision')
        ->and(app(RuntimeFeatureGate::class)->stateFor($this->school, 'library'))->toBe(FeatureState::Active);
});

test('AC3: the school administrators are notified: the notice is queued with a plain-language summary', function () {
    Queue::fake([SendFeatureNotice::class]);
    Features::deactivate($this->admin, $this->school, FeatureState::ReadOnly, ['sample_loan:'.$this->pending => ['action' => 'carry']]);

    Queue::assertPushed(SendFeatureNotice::class, fn (SendFeatureNotice $job) => $job->tenantId() === $this->school->id);
});

test('AC3: the notice job delivers through the channel and records the summary in the history', function () {
    $sent = [];
    app()->instance(FeatureNoticeChannel::class, new class($sent) implements FeatureNoticeChannel
    {
        public function __construct(private array &$sent) {}

        public function send(Tenant $tenant, FeatureNotice $notice): void
        {
            $this->sent[] = [$tenant->key, $notice->summary()];
        }
    });

    Features::deactivate($this->admin, $this->school, FeatureState::Inactive, ['sample_loan:'.$this->pending => ['action' => 'cancel', 'reason' => 'Closed']]);

    expect($sent)->toHaveCount(1)
        ->and($sent[0][0])->toBe($this->school->key)
        ->and($sent[0][1])->toContain('Library Management')->toContain('nothing has been deleted')
        ->and(TenantFeatureStateChange::query()->where('event', 'notice_sent')->where('to_state', 'inactive')->sole()->notice_summary)->toContain('switched off');
});

test('AC3: every change is audited in the platform log with the school key', function () {
    Features::deactivate($this->admin, $this->school, FeatureState::Inactive, ['sample_loan:'.$this->pending => ['action' => 'cancel', 'reason' => 'Closed']]);

    $actions = AuditEvent::query()->where('tenant_key', $this->school->key)->pluck('action')->all();
    expect($actions)->toContain('features.override_granted', 'features.changed');
    expect(AuditEvent::query()->where('action', 'features.changed')->where('actor_id', $this->admin->id)->count())->toBe(2);
});

test('AC3: reactivation restores full use of the preserved data (§8.7.4)', function () {
    Features::deactivate($this->admin, $this->school, FeatureState::Inactive, ['sample_loan:'.$this->pending => ['action' => 'cancel', 'reason' => 'Closed']]);
    $allowed = fn () => Identities::in($this->school, fn () => [app(SampleLoanPolicy::class)->view($this->librarian), app(SampleLoanPolicy::class)->manage($this->librarian)]);
    expect($allowed())->toBe([false, false]);

    app(ActivationService::class)->activate($this->admin, $this->school, 'library', 'Library reopened');

    expect($allowed())->toBe([true, true])
        ->and(loansIn($this->school))->toBe(6)
        ->and(Identities::in($this->school, fn () => SampleModule::db()->table(SampleModule::TABLE)->where('title', 'Returned book 3')->exists()))->toBeTrue();
});
