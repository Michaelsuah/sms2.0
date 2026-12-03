<?php

declare(strict_types=1);

use App\Modules\Backup\Models\ExportJob;
use App\Modules\PlatformAdmin\Livewire\SchoolDetail;
use App\Modules\Tenancy\Models\TenantStatus;
use App\Modules\Tenancy\Support\ResolutionPurpose;
use App\Modules\Tenancy\Support\TenantDatabaseResolver;
use App\Modules\TenantExport\ExportDownloads;
use App\Modules\TenantExport\Livewire\ExportsPage;
use App\Modules\TenantExport\Models\ExportDownload;
use App\Modules\TenantExport\Models\StructuredExport;
use App\Modules\TenantLifecycle\Livewire\DeletionRequestPage;
use App\Modules\TenantLifecycle\Livewire\DeletionRequestsPage;
use App\Modules\TenantLifecycle\Livewire\LifecyclePage;
use App\Modules\TenantLifecycle\Livewire\School\OffboardingPage;
use App\Modules\TenantLifecycle\Models\DataClassificationRecord;
use App\Modules\TenantLifecycle\Models\DeletionRequest;
use App\Modules\TenantLifecycle\Models\LifecycleNotice;
use App\Modules\TenantLifecycle\Models\RetentionAgreement;
use App\Modules\TenantLifecycle\Notifications\LifecycleNotices;
use App\Modules\TenantLifecycle\Notifications\LifecycleNotifier;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\Fixtures\Identity\Identities;
use Tests\Fixtures\Lifecycle\Lifecycle;

// Prompt 13 screens and commands (task 11; OFF-01–OFF-08, EXP-01–EXP-04): every action is authorized on the server and
// shows refusals as plain messages.

uses(RefreshDatabase::class);

afterEach(function () {
    CarbonImmutable::setTestNow();
    Carbon::setTestNow();
});

test('the lifecycle page runs the cancellation, confirmation and reactivation from the console', function () {
    $tenant = Lifecycle::school('page');
    Livewire::actingAs(Lifecycle::staff(['tenant.lifecycle']), 'platform');

    $page = Livewire::test(LifecyclePage::class, ['code' => $tenant->school_code])->assertOk()->assertSee('120');
    $page->set('category', 'school_request')->set('reason', 'The school asked to leave')->call('requestCancellation')->assertHasNoErrors();
    expect($tenant->refresh()->status)->toBe(TenantStatus::CancellationRequested);

    $page->set('reason', 'Confirmed in writing by the board')->call('confirmCancellation')->assertHasNoErrors();
    expect($tenant->refresh()->status)->toBe(TenantStatus::Suspended);
    $page->assertSee('Inactive');

    $page->set('reason', 'x')->call('reactivate')->assertHasErrors('reason');
    $page->set('reason', 'Contract renewed in writing')->call('reactivate')->assertHasNoErrors();
    expect($tenant->refresh()->status)->toBe(TenantStatus::Active);
});

test('the lifecycle page records an agreement and a different Super Administrator approves it', function () {
    $tenant = Lifecycle::school('agreements');
    Livewire::actingAs(Lifecycle::staff(['tenant.lifecycle']), 'platform');
    Livewire::test(LifecyclePage::class, ['code' => $tenant->school_code])
        ->set('agreementReference', 'AGR-2027-002')->set('agreementSignedOn', '2026-11-30')->set('agreementGrace', '45')->set('agreementRetention', '120')
        ->call('recordAgreement')->assertHasNoErrors();
    $agreement = RetentionAgreement::query()->sole();

    Livewire::actingAs(Lifecycle::superAdmin(), 'platform');
    Livewire::test(LifecyclePage::class, ['code' => $tenant->school_code])->set("decision.{$agreement->id}", 'Signed copy checked')
        ->call('decideAgreement', $agreement->id, true)->assertHasNoErrors();
    expect($agreement->refresh()->status)->toBe('approved');
});

test('the lifecycle page is refused without a lifecycle permission and answers 404 for an unknown school', function () {
    $tenant = Lifecycle::school('refused');
    Livewire::actingAs(Lifecycle::staff(['onboarding.manage']), 'platform');
    Livewire::test(LifecyclePage::class, ['code' => $tenant->school_code])->assertForbidden();

    Livewire::actingAs(Lifecycle::staff(['tenant.lifecycle']), 'platform');
    Livewire::test(LifecyclePage::class, ['code' => '99999999'])->assertNotFound();
    Livewire::test(LifecyclePage::class, ['code' => 'not-a-code'])->assertNotFound();
});

test('a holder of tenant.export cannot change the lifecycle from the page (actions authorize again)', function () {
    $tenant = Lifecycle::school('exportonly');
    Livewire::actingAs(Lifecycle::staff(['tenant.export']), 'platform');
    // The page opens (tenant.export is one of its view permissions); the action is refused by the service: 403.
    Livewire::test(LifecyclePage::class, ['code' => $tenant->school_code])
        ->set('category', 'school_request')->set('reason', 'Trying without the right')->call('requestCancellation')->assertForbidden();
    expect($tenant->refresh()->status)->toBe(TenantStatus::Active);
});

test('the school detail page links to the lifecycle and export screens for their holders only', function () {
    $tenant = Lifecycle::school('links');
    Livewire::actingAs(Lifecycle::staff(['onboarding.manage', 'tenant.lifecycle']), 'platform');
    Livewire::test(SchoolDetail::class, ['code' => $tenant->school_code])
        ->assertSee(route('platform.console.school.lifecycle', ['code' => $tenant->school_code]))
        ->assertDontSee(route('platform.console.school.exports', ['code' => $tenant->school_code]));
});

test('the deletion screens list, submit and decide a request', function () {
    $tenant = Lifecycle::school('screens');
    $request = Lifecycle::pendingDeletion($tenant);
    Livewire::actingAs(Lifecycle::staff(['tenant.lifecycle']), 'platform');
    Livewire::test(DeletionRequestsPage::class)->assertOk()->assertSee($tenant->school_code);
    Livewire::test(DeletionRequestPage::class, ['request' => strtoupper($request->id)])->assertOk()
        ->set('reason', 'Retention ended; no reactivation')->call('submit')->assertHasNoErrors();
    expect($request->refresh()->status)->toBe('awaiting_approval');

    Livewire::actingAs(Lifecycle::superAdmin(), 'platform');
    Livewire::test(DeletionRequestPage::class, ['request' => strtoupper($request->id)])->set('reason', 'Checked the timeline')->call('decide', true)->assertHasNoErrors();
    Livewire::actingAs(Lifecycle::staff(['tenant.approve_deletion']), 'platform');
    Livewire::test(DeletionRequestPage::class, ['request' => strtoupper($request->id)])->set('reason', 'Second check done')->call('decide', false)->assertHasNoErrors();
    expect($request->refresh()->status)->toBe('rejected');

    Livewire::actingAs(Lifecycle::staff(['tenant.lifecycle']), 'platform');
    Livewire::test(DeletionRequestPage::class, ['request' => strtoupper($request->id)])->call('raiseAgain')->assertHasNoErrors();
    expect(DeletionRequest::query()->where('tenant_id', $tenant->id)->where('status', 'raised')->exists())->toBeTrue();

    Livewire::actingAs(Lifecycle::staff(['tenant.export']), 'platform');
    Livewire::test(DeletionRequestsPage::class)->assertForbidden();
});

test('the exports page requests, approves and downloads a manual export', function () {
    $tenant = Lifecycle::school('exportspage');
    $requester = Lifecycle::staff(['tenant.export']);
    Livewire::actingAs($requester, 'platform');
    Livewire::test(ExportsPage::class, ['code' => $tenant->school_code])->assertOk()
        ->set('category', 'backup_verification')->set('reason', 'Verify the restore of this school')->set('expiryDays', '3')
        ->call('requestExport')->assertHasNoErrors();
    $job = ExportJob::query()->where('tenant_id', $tenant->id)->sole();

    Livewire::actingAs(Lifecycle::staff(['tenant.export_approve']), 'platform');
    Livewire::test(ExportsPage::class, ['code' => $tenant->school_code])->set("decision.{$job->id}", 'Ticket checked')->call('approve', $job->id)->assertHasNoErrors();
    expect($job->refresh()->status)->toBe('queued');
    Lifecycle::backupSucceeded($job->id);

    Livewire::actingAs($requester, 'platform');
    $page = Livewire::test(ExportsPage::class, ['code' => $tenant->school_code])->call('requestDownload', $job->id)->assertHasNoErrors();
    $download = ExportDownload::query()->sole();
    @mkdir(ExportDownloads::stagingDir(), 0770, true);
    file_put_contents(ExportDownloads::stagingDir().'/'.$download->id.'.tar', 'bundle');
    $download->forceFill(['status' => 'ready', 'staged_name' => $download->id.'.tar', 'staged_sha256' => hash('sha256', 'bundle'), 'staged_expires_at' => now('UTC')->addDay()])->save();
    $page->call('download', $download->id)->assertRedirectContains('/platform/exports/download/');
    @unlink(ExportDownloads::stagingDir().'/'.$download->id.'.tar');
});

test('the exports page rejects with a reason and refuses people without an export permission', function () {
    $tenant = Lifecycle::school('exportsreject');
    Livewire::actingAs(Lifecycle::staff(['tenant.export']), 'platform');
    Livewire::test(ExportsPage::class, ['code' => $tenant->school_code])
        ->set('category', 'infrastructure_move')->set('reason', 'Move to the new database server')->call('requestExport');
    $job = ExportJob::query()->sole();
    Livewire::actingAs(Lifecycle::staff(['tenant.export_approve']), 'platform');
    Livewire::test(ExportsPage::class, ['code' => $tenant->school_code])->set("decision.{$job->id}", 'Not needed now')->call('reject', $job->id)->assertHasNoErrors();
    expect($job->refresh()->status)->toBe('rejected');

    Livewire::actingAs(Lifecycle::staff(['tenant.lifecycle']), 'platform');
    Livewire::test(ExportsPage::class, ['code' => $tenant->school_code])->assertForbidden();
});

test('the school offboarding page shows notices and the parent template, prepares the export and requests cancellation', function () {
    $tenant = Lifecycle::school('offboarding');
    $admin = Lifecycle::schoolUser($tenant, ['export.data', 'subscription.request_cancellation', 'subscription.view']);

    Identities::in($tenant, function () use ($admin, $tenant) {
        Livewire::actingAs($admin, 'school');
        $page = Livewire::test(OffboardingPage::class)->assertOk()->assertSee('Prepare my export');
        $page->call('requestExport')->assertHasNoErrors();
        expect(StructuredExport::query()->where('tenant_id', $tenant->id)->value('status'))->toBe('ready');

        $page->set('category', 'school_closed')->set('reason', 'The school is closing at the end of the year')->call('requestCancellation')->assertHasNoErrors();
        expect($tenant->refresh()->status)->toBe(TenantStatus::CancellationRequested);
        $page->set('reason', 'The board changed its mind')->call('withdrawCancellation')->assertHasNoErrors();
    });

    // After cancellation the page still opens (Offboarding purpose) and shows the parent notice template.
    Lifecycle::cancel($tenant);
    app(LifecycleNotices::class)->record($tenant->refresh(), 'manual_export', [], 'export_job', 'x', 'legal_hold');
    app(TenantDatabaseResolver::class)->run($tenant, ResolutionPurpose::Offboarding, function () use ($admin, $tenant) {
        Livewire::actingAs($admin, 'school');
        Livewire::test(OffboardingPage::class)->assertOk()->assertSee($tenant->school_code)->assertDontSee('manual_export');
    });
});

test('the school offboarding page refuses a user without any of its permissions', function () {
    $tenant = Lifecycle::school('offboardingrefused');
    $teacher = Lifecycle::schoolUser($tenant, ['attendance.mark']);
    Identities::in($tenant, function () use ($teacher) {
        Livewire::actingAs($teacher, 'school');
        Livewire::test(OffboardingPage::class)->assertForbidden();
    });
});

test('the commands run the scheduler, expiry, classification sync and deletion', function () {
    $tenant = Lifecycle::school('commands');
    Lifecycle::at('2027-01-04 10:00:00');
    Lifecycle::cancel($tenant);
    Lifecycle::at('2027-02-04 10:00:00');

    $this->artisan('lifecycle:tick')->expectsOutputToContain('archived')->assertSuccessful();
    expect($tenant->refresh()->status)->toBe(TenantStatus::Archived);
    $this->artisan('exports:expire')->expectsOutputToContain('Staged downloads expired: 0')->assertSuccessful();
    $this->artisan('lifecycle:sync-classifications')->expectsOutputToContain('Classified objects')->assertSuccessful();
    expect(DataClassificationRecord::query()->where('object', 'table:audit_events')->value('category'))->toBe(2);
    $this->artisan('lifecycle:execute-deletion', ['request' => '01m8wf4kx6t0988ckrk5025q4n'])->expectsOutputToContain('Result: nothing')->assertFailed();
});

test('every recorded notice is handed to the notifier after commit, never a suppressed one', function () {
    $tenant = Lifecycle::school('notifier');
    Lifecycle::cancel($tenant);
    $handed = app(LifecycleNotifier::class)->handed();
    expect(collect($handed)->pluck('stage')->all())->toContain('cancellation_requested', 'cancelled')
        ->and(LifecycleNotice::query()->where('tenant_id', $tenant->id)->count())->toBe(2);
});
