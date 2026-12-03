<?php

declare(strict_types=1);

use App\Modules\Tenancy\Models\TenantStatus;
use App\Modules\TenantLifecycle\Actions\LifecycleScheduler;
use App\Modules\TenantLifecycle\Actions\TenantLifecycle;
use App\Modules\TenantLifecycle\Models\LifecycleNotice;
use App\Modules\TenantLifecycle\Public\PublicPresence;
use App\Support\Audit\AuditEvent;
use App\Support\Publication\Publication;
use App\Support\Publication\PublicationReader;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Fixtures\Lifecycle\Lifecycle;

// AC2 (OFF-02, OFF-07; §9.10.1, §15.6; D-22, D-23): when Cancelled takes effect the website goes offline and the
// directory listing becomes Inactive IN THE SAME TRANSACTION; reactivation restores both exactly as approved.

uses(RefreshDatabase::class);

afterEach(function () {
    CarbonImmutable::setTestNow();
    Carbon::setTestNow();
    LifecycleNotice::flushEventListeners();
});

test('AC2: cancellation, public deactivation, timeline, audit and notice commit together', function () {
    $tenant = Lifecycle::school('together');
    Lifecycle::cancel($tenant);
    $tenant->refresh();

    expect($tenant->status)->toBe(TenantStatus::Suspended)->and($tenant->website_status)->toBe(PublicPresence::HOLDING)
        ->and($tenant->directory_status)->toBe(PublicPresence::INACTIVE)->and($tenant->public_status_changed_at)->not->toBeNull()
        ->and(app(PublicationReader::class)->find('school_website', 'school', $tenant->school_code))->toBeNull()
        ->and(app(PublicationReader::class)->find('school_profile', 'school', $tenant->school_code))->toBeNull()
        ->and(AuditEvent::query()->where('action', 'tenant.public_deactivated')->exists())->toBeTrue()
        ->and(AuditEvent::query()->where('action', 'tenant.cancelled')->exists())->toBeTrue();
});

test('AC2: if any part fails, nothing changes: the school stays Cancellation Requested and its pages stay public', function () {
    $tenant = Lifecycle::school('rollback');
    $staff = Lifecycle::staff();
    $lifecycle = app(TenantLifecycle::class);
    $lifecycle->requestCancellation($staff, $tenant, 'school_request', 'The school asked to leave the platform');

    // The last step of the transaction (the cancellation notice) fails.
    LifecycleNotice::creating(function (LifecycleNotice $notice) {
        if ($notice->stage === 'cancelled') {
            throw new RuntimeException('notice store unavailable');
        }
    });

    expect(fn () => $lifecycle->confirmCancellation($staff, $tenant->refresh(), 'Cancellation confirmed in writing'))->toThrow(RuntimeException::class);

    $tenant->refresh();
    expect($tenant->status)->toBe(TenantStatus::CancellationRequested)->and($tenant->cancelled_at)->toBeNull()
        ->and($tenant->scheduled_deletion_at)->toBeNull()
        ->and($tenant->website_status)->toBe(PublicPresence::ONLINE)->and($tenant->directory_status)->toBe(PublicPresence::LISTED)
        ->and(Lifecycle::publications($tenant))->toBe(['school_profile' => 'published', 'school_website' => 'published'])
        ->and(AuditEvent::query()->where('action', 'tenant.public_deactivated')->exists())->toBeFalse();
});

test('AC2: the scheduler applies a dated cancellation the same way, in one transaction per school', function () {
    $tenant = Lifecycle::school('dated');
    $other = Lifecycle::school('untouched');
    $now = Lifecycle::at('2027-06-01 09:00:00');
    app(TenantLifecycle::class)->requestCancellation(Lifecycle::staff(), $tenant, 'contract_end', 'Service agreement ends this month', $now->addDays(10));

    Lifecycle::at($now->addDays(9));
    app(LifecycleScheduler::class)->tick();
    expect($tenant->refresh()->status)->toBe(TenantStatus::CancellationRequested)->and($tenant->website_status)->toBe(PublicPresence::ONLINE);

    Lifecycle::at($now->addDays(10));
    app(LifecycleScheduler::class)->tick();
    expect($tenant->refresh()->status)->toBe(TenantStatus::Suspended)->and($tenant->directory_status)->toBe(PublicPresence::INACTIVE)
        ->and(Lifecycle::publications($tenant))->toBe(['school_profile' => 'suspended', 'school_website' => 'suspended'])
        ->and(Lifecycle::publications($other))->toBe(['school_profile' => 'published', 'school_website' => 'published']);
});

test('AC2 (D-23): reactivation restores the approved profile and website unchanged', function () {
    $tenant = Lifecycle::school('restore');
    $before = Publication::query()->where('subject_id', $tenant->school_code)->orderBy('type')->get(['id', 'type', 'payload'])->toArray();
    $staff = Lifecycle::staff();
    Lifecycle::cancel($tenant, $staff);

    app(TenantLifecycle::class)->reactivate($staff, $tenant->refresh(), 'Contract renewed in writing');

    $after = Publication::query()->where('subject_id', $tenant->school_code)->where('status', 'published')->orderBy('type')->get(['id', 'type', 'payload'])->toArray();
    expect($after)->toBe($before)
        ->and(app(PublicPresence::class)->state($tenant->school_code))->toBe(['website' => PublicPresence::ONLINE, 'directory' => PublicPresence::LISTED, 'label' => null])
        ->and(AuditEvent::query()->where('action', 'tenant.public_restored')->exists())->toBeTrue();
});

test('AC2: an unknown school code gets the same neutral public answer as a cancelled one', function () {
    expect(app(PublicPresence::class)->state('99999999'))->toBe(['website' => PublicPresence::HOLDING, 'directory' => PublicPresence::INACTIVE, 'label' => PublicPresence::INACTIVE_LABEL]);
});
