<?php

declare(strict_types=1);

use App\Modules\Identity\Models\CentralRole;
use App\Modules\Tenancy\Models\TenantStatus;
use App\Modules\TenantLifecycle\Actions\LifecycleRefused;
use App\Modules\TenantLifecycle\Actions\LifecycleScheduler;
use App\Modules\TenantLifecycle\Actions\RetentionAgreements;
use App\Modules\TenantLifecycle\Actions\TenantLifecycle;
use App\Modules\TenantLifecycle\Models\DeletionRequest;
use App\Modules\TenantLifecycle\Models\LifecycleNotice;
use App\Modules\TenantLifecycle\Public\PublicPresence;
use App\Modules\TenantLifecycle\Timeline\LifecycleTimings;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Fixtures\Identity\Identities;
use Tests\Fixtures\Lifecycle\Lifecycle;

// AC1 (OFF-01, OFF-02, OFF-03; §9.10.1 Table 19, §9.10.2, §33.6; D-20, D-22, D-24, D-25): the lifecycle with the D-20
// timings as configuration. Deletion = Cancelled + 30 + 90 = day 120 (never 134); final warning at day 106.

uses(RefreshDatabase::class);

afterEach(function () {
    CarbonImmutable::setTestNow();
    Carbon::setTestNow();
});

test('AC1: the D-20 timings are configuration, and the total is 120 days, never 134', function () {
    $timings = LifecycleTimings::platformDefault();

    expect(config('alt.lifecycle.grace_days'))->toBe(30)->and(config('alt.lifecycle.retention_days'))->toBe(90)
        ->and(config('alt.lifecycle.final_warning_days'))->toBe(14)
        ->and($timings->totalDays())->toBe(120)->not->toBe(134);

    $cancelled = CarbonImmutable::parse('2027-01-04 10:00:00', 'UTC');
    expect((int) $cancelled->diffInDays($timings->scheduledDeletionAt($cancelled)))->toBe(120)
        ->and((int) $cancelled->diffInDays($timings->finalWarningAt($cancelled)))->toBe(106)
        ->and((int) $cancelled->diffInDays($timings->graceEndsAt($cancelled)))->toBe(30);

    // Changing the configuration changes the timeline (nothing is hard-coded).
    config(['alt.lifecycle.grace_days' => 10, 'alt.lifecycle.retention_days' => 50]);
    expect(LifecycleTimings::platformDefault()->totalDays())->toBe(60);
});

test('AC1 (§33.6 frozen time): deletion = Cancelled + 120 days, warning on day 106, offline and Inactive at Cancelled', function () {
    $tenant = Lifecycle::school('timeline');
    $cancelledAt = Lifecycle::at('2027-01-04 10:00:00');
    $staff = Lifecycle::staff();
    $lifecycle = app(TenantLifecycle::class);
    $scheduler = app(LifecycleScheduler::class);

    // Cancellation Requested keeps normal access and the public pages.
    $lifecycle->requestCancellation($staff, $tenant, 'school_request', 'The school asked to leave the platform');
    expect($tenant->refresh()->status)->toBe(TenantStatus::CancellationRequested)
        ->and($tenant->status->allowsNormalAccess())->toBeTrue()
        ->and(app(PublicPresence::class)->state($tenant->school_code)['website'])->toBe(PublicPresence::ONLINE);

    // Cancelled: access suspended; website offline and directory Inactive at once (D-22).
    $lifecycle->confirmCancellation($staff, $tenant, 'Cancellation confirmed by the school in writing');
    $tenant->refresh();
    expect($tenant->status)->toBe(TenantStatus::Suspended)
        ->and($tenant->cancelled_at->equalTo($cancelledAt))->toBeTrue()
        ->and((int) $cancelledAt->diffInDays($tenant->scheduled_deletion_at))->toBe(120)
        ->and((int) $cancelledAt->diffInDays($tenant->final_warning_at))->toBe(106)
        ->and((int) $cancelledAt->diffInDays($tenant->grace_ends_at))->toBe(30)
        ->and(app(PublicPresence::class)->state($tenant->school_code))->toBe(['website' => PublicPresence::HOLDING, 'directory' => PublicPresence::INACTIVE, 'label' => PublicPresence::INACTIVE_LABEL])
        ->and(Lifecycle::publications($tenant))->toBe(['school_profile' => 'suspended', 'school_website' => 'suspended']);

    // Day 29: still in grace. Day 30: Archived.
    Lifecycle::at($cancelledAt->addDays(29));
    $scheduler->tick();
    expect($tenant->refresh()->status)->toBe(TenantStatus::Suspended);
    Lifecycle::at($cancelledAt->addDays(30));
    $scheduler->tick();
    expect($tenant->refresh()->status)->toBe(TenantStatus::Archived)->and($tenant->archive_status)->toBe('archived');

    // Day 105: no warning yet. Day 106: the final warning, and the deletion date does not move.
    Lifecycle::at($cancelledAt->addDays(105)->addHours(23));
    $scheduler->tick();
    expect($tenant->refresh()->final_warning_sent_at)->toBeNull();
    Lifecycle::at($cancelledAt->addDays(106));
    $scheduler->tick();
    $tenant->refresh();
    expect($tenant->final_warning_sent_at)->not->toBeNull()
        ->and((int) $cancelledAt->diffInDays($tenant->scheduled_deletion_at))->toBe(120)
        ->and(LifecycleNotice::query()->where('tenant_id', $tenant->id)->where('stage', 'final_warning')->where('export_offered', true)->exists())->toBeTrue();

    // A second tick sends no second warning.
    $scheduler->tick();
    expect(LifecycleNotice::query()->where('tenant_id', $tenant->id)->where('stage', 'final_warning')->count())->toBe(1);

    // Day 119: still archived. Day 120: Pending Deletion and a deletion REQUEST, never a deletion.
    Lifecycle::at($cancelledAt->addDays(119));
    $scheduler->tick();
    expect($tenant->refresh()->status)->toBe(TenantStatus::Archived);
    Lifecycle::at($cancelledAt->addDays(120));
    $scheduler->tick();
    expect($tenant->refresh()->status)->toBe(TenantStatus::PendingDeletion)
        ->and(DeletionRequest::query()->where('tenant_id', $tenant->id)->value('status'))->toBe('raised')
        ->and($tenant->deletion_completed_at)->toBeNull();

    // D-24: the school was told at each stage; the export was offered at request, cancellation and final warning.
    $stages = LifecycleNotice::query()->where('tenant_id', $tenant->id)->orderBy('recorded_at')->pluck('stage')->all();
    expect($stages)->toBe(['cancellation_requested', 'cancelled', 'archived', 'final_warning', 'pending_deletion'])
        ->and(LifecycleNotice::query()->where('tenant_id', $tenant->id)->where('export_offered', true)->pluck('stage')->all())
        ->toEqualCanonicalizing(['cancellation_requested', 'cancelled', 'final_warning']);
});

test('AC1: the timeline is frozen at cancellation; later configuration changes never move it', function () {
    $tenant = Lifecycle::school('frozen');
    $cancelledAt = Lifecycle::at('2027-02-01 08:00:00');
    Lifecycle::cancel($tenant);

    config(['alt.lifecycle.grace_days' => 5, 'alt.lifecycle.retention_days' => 5]);
    Lifecycle::at($cancelledAt->addDays(11));
    app(LifecycleScheduler::class)->tick();

    $tenant->refresh();
    expect($tenant->status)->toBe(TenantStatus::Suspended)->and($tenant->grace_days)->toBe(30)->and($tenant->retention_days)->toBe(90)
        ->and((int) $cancelledAt->diffInDays($tenant->scheduled_deletion_at))->toBe(120);
});

test('AC1 (D-25): an approved retention agreement sets this school\'s periods; it needs a different Super Administrator', function () {
    $tenant = Lifecycle::school('agreement');
    $cancelledAt = Lifecycle::at('2027-03-01 09:00:00');
    $staff = Lifecycle::staff();
    $super = Lifecycle::superAdmin(['tenant.lifecycle']);
    $agreements = app(RetentionAgreements::class);

    $agreement = $agreements->record($super, $tenant, 'AGR-2027-014', $cancelledAt->subDays(3), 60, 180);
    expect(fn () => $agreements->decide($super, $agreement, true, 'Signed agreement checked'))->toThrow(LifecycleRefused::class)
        ->and(fn () => $agreements->decide($staff, $agreement, true, 'Signed agreement checked'))->toThrow(AuthorizationException::class);
    $agreements->decide(Lifecycle::superAdmin(), $agreement, true, 'Signed agreement checked');

    Lifecycle::cancel($tenant, $staff);
    $tenant->refresh();
    expect((int) $cancelledAt->diffInDays($tenant->scheduled_deletion_at))->toBe(240)
        ->and((int) $cancelledAt->diffInDays($tenant->final_warning_at))->toBe(226)
        ->and($tenant->retention_agreement_id)->toBe($agreement->id);
});

test('AC1 (D-23): reactivation before the warning is direct and restores everything; after it, two people are needed', function () {
    $tenant = Lifecycle::school('reactivate');
    $cancelledAt = Lifecycle::at('2027-04-01 09:00:00');
    $staff = Lifecycle::staff();
    $lifecycle = app(TenantLifecycle::class);
    Lifecycle::cancel($tenant, $staff);

    // During retention, before the warning: direct reactivation clears the deletion date and restores the public pages.
    Lifecycle::at($cancelledAt->addDays(40));
    app(LifecycleScheduler::class)->tick();
    expect($tenant->refresh()->status)->toBe(TenantStatus::Archived);
    $lifecycle->reactivate($staff, $tenant, 'Contract renewed and payment received');
    $tenant->refresh();
    expect($tenant->status)->toBe(TenantStatus::Active)->and($tenant->scheduled_deletion_at)->toBeNull()->and($tenant->cancelled_at)->toBeNull()
        ->and(Lifecycle::publications($tenant))->toBe(['school_profile' => 'published', 'school_website' => 'published'])
        ->and(app(PublicPresence::class)->state($tenant->school_code)['directory'])->toBe(PublicPresence::LISTED);

    // Cancelled again; after the final warning starts, direct reactivation is refused.
    $again = Lifecycle::at($cancelledAt->addDays(41));
    Lifecycle::cancel($tenant, $staff);
    Lifecycle::at($again->addDays(107));
    app(LifecycleScheduler::class)->tick();
    expect(fn () => $lifecycle->reactivate($staff, $tenant->refresh(), 'Payment arrived late'))->toThrow(LifecycleRefused::class, 'final deletion warning');

    // D13-2: requested with a settlement reference, approved by a DIFFERENT Platform Super Administrator.
    $request = $lifecycle->requestLateReactivation($staff, $tenant, 'Payment arrived late', 'MM-RCPT-88231');
    expect(fn () => $lifecycle->decideLateReactivation(Lifecycle::staff(['tenant.lifecycle']), $request, true, 'Settlement verified'))
        ->toThrow(AuthorizationException::class);
    $requesterAsSuper = $staff;
    $requesterAsSuper->roles()->attach(CentralRole::query()->where('key', 'platform_super_administrator')->value('id'));
    expect(fn () => $lifecycle->decideLateReactivation($requesterAsSuper, $request, true, 'Settlement verified'))->toThrow(LifecycleRefused::class, 'you requested');

    $lifecycle->decideLateReactivation(Lifecycle::superAdmin(), $request, true, 'Settlement verified with the bursar');
    expect($tenant->refresh()->status)->toBe(TenantStatus::Active)->and($tenant->scheduled_deletion_at)->toBeNull()
        ->and(Lifecycle::publications($tenant))->toBe(['school_profile' => 'published', 'school_website' => 'published']);
});

test('AC1 (D-23): after the scheduled deletion time, reactivation is no longer possible', function () {
    $tenant = Lifecycle::school('toolate');
    $cancelledAt = Lifecycle::at('2027-05-03 09:00:00');
    $staff = Lifecycle::staff();
    $lifecycle = app(TenantLifecycle::class);
    Lifecycle::cancel($tenant, $staff);
    Lifecycle::at($cancelledAt->addDays(110));
    app(LifecycleScheduler::class)->tick();
    $request = $lifecycle->requestLateReactivation($staff, $tenant->refresh(), 'Payment arrived late', 'MM-RCPT-90001');

    Lifecycle::at($cancelledAt->addDays(120));
    app(LifecycleScheduler::class)->tick();
    expect($request->refresh()->status)->toBe('expired')->and($tenant->refresh()->status)->toBe(TenantStatus::PendingDeletion)
        ->and(fn () => $lifecycle->decideLateReactivation(Lifecycle::superAdmin(), $request, true, 'Settlement verified'))->toThrow(LifecycleRefused::class)
        ->and(fn () => $lifecycle->reactivate($staff, $tenant, 'Too late'))->toThrow(LifecycleRefused::class);
});

test('AC1 (D13-3): a school user with subscription.request_cancellation can request and withdraw; others cannot', function () {
    $tenant = Lifecycle::school('schoolside');
    $lifecycle = app(TenantLifecycle::class);
    $holder = Lifecycle::schoolUser($tenant, ['subscription.request_cancellation']);
    $other = Lifecycle::schoolUser($tenant, ['subscription.view', 'audit.view']);

    // Inside the school's resolved context, as on the offboarding page (school permissions live in the school database).
    $in = fn (Closure $work) => Identities::in($tenant, $work);

    expect(fn () => $in(fn () => $lifecycle->requestCancellation($other, $tenant, 'school_request', 'We are closing the school')))->toThrow(AuthorizationException::class)
        ->and(fn () => $in(fn () => $lifecycle->requestCancellation($holder, $tenant, 'school_request', 'We are closing', CarbonImmutable::now()->addDay())))->toThrow(LifecycleRefused::class);

    // A holder in ANOTHER school cannot act on this one.
    $elsewhere = Lifecycle::school('otherschool');
    $foreign = Lifecycle::schoolUser($elsewhere, ['subscription.request_cancellation']);
    expect(fn () => Identities::in($elsewhere, fn () => $lifecycle->requestCancellation($foreign, $tenant, 'school_request', 'Not my school at all')))->toThrow(AuthorizationException::class);

    $in(fn () => $lifecycle->requestCancellation($holder, $tenant, 'school_closed', 'We are closing the school'));
    expect($tenant->refresh()->status)->toBe(TenantStatus::CancellationRequested)->and($tenant->cancellation_requested_by)->toStartWith('school:');
    $in(fn () => $lifecycle->withdrawCancellation($holder, $tenant, 'The board decided to stay'));
    expect($tenant->refresh()->status)->toBe(TenantStatus::Active)->and($tenant->cancellation_requested_at)->toBeNull();
});
