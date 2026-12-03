<?php

declare(strict_types=1);

use App\Modules\Backup\Models\ExportJob;
use App\Modules\Identity\Support\AuthGuard;
use App\Modules\Identity\Support\SchoolScope;
use App\Modules\TenantExport\ExportDownloads;
use App\Modules\TenantExport\ManualExports;
use App\Modules\TenantExport\Models\StructuredExport;
use App\Modules\TenantExport\Structured\StructuredExportJob;
use App\Modules\TenantExport\Structured\StructuredExports;
use App\Modules\TenantLifecycle\Actions\LifecycleRefused;
use App\Modules\TenantLifecycle\Actions\LifecycleScheduler;
use App\Modules\TenantLifecycle\Actions\TenantLifecycle;
use App\Modules\TenantLifecycle\Classification\DataClassifications;
use App\Modules\TenantLifecycle\Deletion\DeletionWorkflow;
use App\Modules\TenantLifecycle\Deletion\ExecuteTenantDeletion;
use App\Modules\TenantLifecycle\Models\DeletionAuditEntry;
use App\Modules\TenantLifecycle\Models\DeletionRequest;
use App\Modules\TenantLifecycle\Models\LifecycleNotice;
use App\Support\Audit\AuditActor;
use App\Support\Audit\AuditSubject;
use App\Support\Files\FileStore;
use App\Support\Files\StoredFile;
use App\Support\Publication\Publication;
use App\Support\Publication\Publisher;
use App\Support\Reporting\Writers\CsvWriter;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\Identity\Identities;
use Tests\Fixtures\Lifecycle\Lifecycle;

// Regression tests for the Prompt 13 independent reviews (docs/reviews/prompt-13-*.md; docs/evidence/PROMPT_13/
// REVIEW_RESOLUTION.md). OFF-02, OFF-04, OFF-05, OFF-06, EXP-01; §9.10.1, §9.10.5, §9.10.7, §9.10.8, §15.6, §19.1.

uses(RefreshDatabase::class);

afterEach(function () {
    CarbonImmutable::setTestNow();
    Carbon::setTestNow();
    LifecycleNotice::flushEventListeners();
});

/** A school with data and files whose deletion request has both approvals; the backup is not yet recorded. */
function p13ApprovedDeletion(string $label): array
{
    $tenant = Lifecycle::school($label);
    Identities::schoolUser($tenant, ['name' => 'Comfort Kollie']);
    Identities::in($tenant, fn () => app(FileStore::class)->put('report card scan', new StoredFile('documents', 'txt', 'audit.view', 'standard')));
    $request = Lifecycle::pendingDeletion($tenant);
    $request = app(DeletionWorkflow::class)->submit(Lifecycle::staff(), $request, 'Retention period ended; no reactivation');
    app(DeletionWorkflow::class)->decide(Lifecycle::superAdmin(), $request, true, 'Retention ended for this school');
    app(DeletionWorkflow::class)->decide(Lifecycle::staff(['tenant.approve_deletion']), $request, true, 'Second approval given here');

    return [$tenant->refresh(), $request->refresh()];
}

test('C13-1 / A-1: a deletion interrupted after the purge started stays executing, keeps its inventory and resumes with the real counts', function () {
    // Treat users and files as verified here so the interruption happens after real rows and files were removed (Q-134).
    config(['data_classification.table:users.retention_verified' => true, 'data_classification.files:school.retention_verified' => true]);
    [$tenant, $request] = p13ApprovedDeletion('resume');
    Lifecycle::backupSucceeded($request->pre_deletion_export_id);
    $backupId = $request->pre_deletion_export_id;

    // The final step (the "deleted" notice) fails once, after the rows and files were removed.
    LifecycleNotice::creating(function (LifecycleNotice $notice) {
        if ($notice->stage === 'deleted') {
            throw new RuntimeException('notice store unavailable');
        }
    });
    expect(app(ExecuteTenantDeletion::class)($request->id))->toBe(ExecuteTenantDeletion::INTERRUPTED);

    $request->refresh();
    expect($request->status)->toBe('executing')
        ->and($request->purge_started_at)->not->toBeNull()
        ->and($request->inventory['table:users']['rows'])->toBeGreaterThan(0)
        ->and($request->inventory['files:school']['files'])->toBe(1)
        ->and($request->error)->toContain('runs it again')
        ->and($request->account_locked_at)->not->toBeNull()
        ->and(DeletionAuditEntry::query()->where('deletion_request_id', $request->id)->count())->toBe(0)
        ->and($tenant->refresh()->status->value)->toBe('pending_deletion');

    // A new request can never be submitted and the backup reference never changes.
    expect(fn () => app(DeletionWorkflow::class)->raiseAgain(Lifecycle::staff(), $tenant))->not->toThrow(Throwable::class);
    expect(DeletionRequest::query()->where('tenant_id', $tenant->id)->count())->toBe(1);

    // The scheduler dispatches it again (sync queue in tests): it completes with the counts taken before the purge.
    LifecycleNotice::flushEventListeners();
    app(LifecycleScheduler::class)->tick();
    $request->refresh();
    $users = DeletionAuditEntry::query()->where('deletion_request_id', $request->id)->where('object', 'table:users')->sole();
    $files = DeletionAuditEntry::query()->where('deletion_request_id', $request->id)->where('object', 'files:school')->sole();
    expect($request->status)->toBe('completed')
        ->and($request->pre_deletion_export_id)->toBe($backupId)
        ->and($tenant->refresh()->pre_deletion_export_id)->toBe($backupId)
        ->and($users->rows_before)->toBe($request->inventory['table:users']['rows'])->and($users->rows_after)->toBe(0)
        ->and($files->files_removed)->toBe(1)
        ->and($tenant->status->value)->toBe('deleted');
});

test('C13-1: a refusal before the purge starts fails the request and removes nothing', function () {
    [$tenant, $request] = p13ApprovedDeletion('refuse');
    DB::connection('central')->table('export_jobs')->where('id', $request->pre_deletion_export_id)->update(['status' => 'failed']);

    expect(app(ExecuteTenantDeletion::class)($request->id))->toBe('failed')
        ->and($request->refresh()->status)->toBe('failed')
        ->and($request->purge_started_at)->toBeNull()
        ->and($request->inventory)->toBeNull();
});

test('C13-2: a second execution of the same request while one runs returns at once', function () {
    [, $request] = p13ApprovedDeletion('busy');
    Lifecycle::backupSucceeded($request->pre_deletion_export_id);
    $lock = Cache::lock(ExecuteTenantDeletion::lockKey($request->id), 60);
    $lock->get();

    expect(app(ExecuteTenantDeletion::class)($request->id))->toBe(ExecuteTenantDeletion::BUSY)
        ->and($request->refresh()->status)->toBe('approved')
        ->and($request->purge_started_at)->toBeNull();
    $lock->release();
});

test('C13-6: a pre-deletion backup older than the configured age is taken again before the deletion runs', function () {
    [$tenant, $request] = p13ApprovedDeletion('stale');
    $old = $request->pre_deletion_export_id;
    Lifecycle::backupSucceeded($old);
    Lifecycle::at(CarbonImmutable::now('UTC')->addHours((int) config('alt.lifecycle.pre_deletion_backup_max_age_hours') + 1));

    expect(app(ExecuteTenantDeletion::class)($request->id))->toBe(ExecuteTenantDeletion::WAITING);
    $fresh = $request->refresh()->pre_deletion_export_id;
    expect($fresh)->not->toBe($old)->and($tenant->refresh()->pre_deletion_export_id)->toBe($fresh)
        ->and(DB::connection('central')->table('export_jobs')->where('id', $fresh)->value('trigger'))->toBe('pre_deletion');

    Lifecycle::backupSucceeded($fresh);
    expect(app(ExecuteTenantDeletion::class)($request->id))->toBe('completed');
});

test('C13-3: Pending Deletion is never raised before the final warning was sent', function () {
    $tenant = Lifecycle::school('nowarn');
    $cancelled = Lifecycle::at('2027-01-04 10:00:00');
    Lifecycle::cancel($tenant);
    LifecycleNotice::creating(function (LifecycleNotice $notice) {
        if ($notice->stage === 'final_warning') {
            throw new RuntimeException('notice store unavailable');
        }
    });
    Lifecycle::at($cancelled->addDays(120));
    app(LifecycleScheduler::class)->tick();

    expect($tenant->refresh()->status->value)->toBe('archived')
        ->and($tenant->final_warning_sent_at)->toBeNull()
        ->and(DeletionRequest::query()->where('tenant_id', $tenant->id)->exists())->toBeFalse();

    LifecycleNotice::flushEventListeners();
    app(LifecycleScheduler::class)->tick();
    expect($tenant->refresh()->status->value)->toBe('pending_deletion')->and($tenant->final_warning_sent_at)->not->toBeNull();
});

test('C13-4: publishing for a suspended school keeps the new version suspended; reactivation restores one version per type', function () {
    $tenant = Lifecycle::school('pubsusp');
    Lifecycle::cancel($tenant);
    $subject = AuditSubject::of('school', (string) $tenant->school_code);
    app(Publisher::class)->publish('school_profile', $subject, ['name' => 'Updated while cancelled'], AuditActor::fromUser(Lifecycle::staff([])));

    $rows = fn (string $status) => Publication::query()->where('subject_id', $tenant->school_code)->where('type', 'school_profile')->where('status', $status)->get();
    expect($rows('published'))->toHaveCount(0)->and($rows('suspended'))->toHaveCount(1)
        ->and($rows('suspended')->first()->payload)->toBe(['name' => 'Updated while cancelled']);

    app(TenantLifecycle::class)->reactivate(Lifecycle::staff(), $tenant->refresh(), 'Contract renewed in writing');
    expect($rows('published'))->toHaveCount(1)->and($rows('published')->first()->payload)->toBe(['name' => 'Updated while cancelled'])
        ->and(Lifecycle::publications($tenant))->toBe(['school_profile' => 'published', 'school_website' => 'published']);
});

test('C13-5: a lost structured export never blocks a new request; a failed job marks its row failed', function () {
    $tenant = Lifecycle::school('stuck');
    $user = Lifecycle::schoolUser($tenant, ['export.data']);
    $stuck = new StructuredExport;
    $stuck->forceFill(['tenant_id' => $tenant->id, 'requested_by' => (string) $user->getAuthIdentifier(), 'offer_stage' => 'on_request',
        'status' => 'running', 'requested_at' => CarbonImmutable::now('UTC')->subMinutes(StructuredExports::STALE_MINUTES + 5)])->save();

    $export = Identities::in($tenant, fn () => app(StructuredExports::class)->request($user));
    expect($stuck->refresh()->status)->toBe('failed')->and($export->refresh()->status)->toBe('ready');

    $queued = new StructuredExport;
    $queued->forceFill(['tenant_id' => $tenant->id, 'requested_by' => (string) $user->getAuthIdentifier(), 'offer_stage' => 'on_request',
        'status' => 'queued', 'requested_at' => CarbonImmutable::now('UTC')])->save();
    (new StructuredExportJob($queued->id))->failed(new RuntimeException('worker died'));
    expect($queued->refresh()->status)->toBe('failed');
});

test('A-3: staff can sign in to an Archived school; students and parents cannot', function () {
    $tenant = Lifecycle::school('archsign');
    $cancelled = Lifecycle::at('2027-01-04 10:00:00');
    Lifecycle::cancel($tenant);
    Lifecycle::at($cancelled->addDays(31));
    app(LifecycleScheduler::class)->tick();
    expect($tenant->refresh()->status->value)->toBe('archived');

    $scope = app(SchoolScope::class);
    expect($scope->tenantForCode((string) $tenant->school_code, AuthGuard::School)?->id)->toBe($tenant->id)
        ->and($scope->tenantForCode((string) $tenant->school_code, AuthGuard::Student))->toBeNull()
        ->and($scope->tenantForCode((string) $tenant->school_code, AuthGuard::Parent))->toBeNull();
});

test('A-4: a manual export without a set expiry follows the backup retention policy; a set one stays within the bound', function () {
    $tenant = Lifecycle::school('noexpiry');
    $job = app(ManualExports::class)->request(Lifecycle::staff(['tenant.export']), $tenant, 'backup_verification', 'Verify the restore of this school', false, null);
    expect($job->expires_at)->toBeNull();

    $max = (int) config('alt.tenant_export.manual_max_expiry_days');
    expect(fn () => app(ManualExports::class)->request(Lifecycle::staff(['tenant.export']), $tenant, 'backup_verification', 'Verify the restore of this school', false, $max + 1))
        ->toThrow(LifecycleRefused::class);
});

test('A-5: a retained file class inside a purged folder stops the deletion before anything is removed', function () {
    [, $request] = p13ApprovedDeletion('overlap');
    Lifecycle::backupSucceeded($request->pre_deletion_export_id);
    config(['data_classification.files:school.retention_verified' => true]);
    config(['data_classification.files:issued_documents' => ['category' => 2, 'module' => 'documents', 'path' => 'documents', 'description' => 'Test only']]);

    expect(app(ExecuteTenantDeletion::class)($request->id))->toBe('failed')
        ->and($request->refresh()->error)->toContain('lies inside')
        ->and($request->purge_started_at)->toBeNull();
});

test('A-10: academic records stay protected in every environment except local and testing while EV-01 is open', function () {
    $classifications = app(DataClassifications::class);
    expect($classifications->academicDeletionBlocked())->toBeFalse();

    foreach (['production', 'staging', 'prod', 'qa'] as $environment) {
        app()->detectEnvironment(fn () => $environment);
        expect($classifications->academicDeletionBlocked())->toBeTrue("blocked in {$environment}");
    }
    app()->detectEnvironment(fn () => 'testing');
});

test('S13-1: only the requester of an approved manual export can download it; never a scheduled or pre-deletion backup, never a deleted school', function () {
    $tenant = Lifecycle::school('dlrule');
    $requester = Lifecycle::staff(['tenant.export']);
    $other = Lifecycle::staff(['tenant.export']);
    $downloads = app(ExportDownloads::class);

    // An approved manual export: the requester may ask; another export holder may not.
    $job = app(ManualExports::class)->request($requester, $tenant, 'backup_verification', 'Verify the restore of this school', false, 7);
    app(ManualExports::class)->approve(Lifecycle::staff(['tenant.export_approve']), $job, 'Incident ticket checked');
    Lifecycle::backupSucceeded($job->id);
    expect(fn () => $downloads->request($other, $job->refresh()))->toThrow(LifecycleRefused::class);
    expect($downloads->request($requester, $job->refresh())->status)->toBe('requested');

    // A pre-deletion (non-manual) backup is never downloadable, whoever asks.
    $request = Lifecycle::pendingDeletion($tenant);
    $request = app(DeletionWorkflow::class)->submit(Lifecycle::staff(), $request, 'Retention period ended; no reactivation');
    Lifecycle::backupSucceeded($request->pre_deletion_export_id);
    $preDeletion = ExportJob::query()->findOrFail($request->pre_deletion_export_id);
    expect(fn () => $downloads->request($requester, $preDeletion))->toThrow(LifecycleRefused::class);

    // A deleted school: even the approved manual export is refused.
    DB::connection('central')->table('tenants')->where('id', $tenant->id)->update(['status' => 'deleted']);
    expect(fn () => $downloads->requireDownloadable($requester, $job->refresh()))->toThrow(LifecycleRefused::class, 'deleted school');
});

test('S13-2: a school withdraws only its own cancellation and never records a platform-only category', function () {
    $tenant = Lifecycle::school('s132');
    $user = Lifecycle::schoolUser($tenant, ['subscription.request_cancellation']);
    $lifecycle = app(TenantLifecycle::class);

    expect(fn () => Identities::in($tenant, fn () => $lifecycle->requestCancellation($user, $tenant, 'non_payment', 'We cannot pay this term')))
        ->toThrow(LifecycleRefused::class, 'category');

    $lifecycle->requestCancellation(Lifecycle::staff(), $tenant, 'contract_end', 'Service agreement ends this month');
    expect(fn () => Identities::in($tenant, fn () => $lifecycle->withdrawCancellation($user, $tenant->refresh(), 'We want to stay on')))
        ->toThrow(LifecycleRefused::class, 'started by AfroLandTech');
    expect($tenant->refresh()->status->value)->toBe('cancellation_requested');

    $lifecycle->withdrawCancellation(Lifecycle::staff(), $tenant, 'Agreement renewed');
    Identities::in($tenant, fn () => $lifecycle->requestCancellation($user, $tenant->refresh(), 'school_closed', 'The school merges with another'));
    Identities::in($tenant, fn () => $lifecycle->withdrawCancellation($user, $tenant->refresh(), 'The merger was called off'));
    expect($tenant->refresh()->status->value)->toBe('active');
});

test('S13-10: formula characters after leading spaces are neutralised', function () {
    expect(CsvWriter::cell(' =HYPERLINK("x")'))->toBe("' =HYPERLINK(\"x\")")
        ->and(CsvWriter::cell("\t=1"))->toBe("'\t=1")
        ->and(CsvWriter::cell('Kollie'))->toBe('Kollie');
});

test('S13-5: a staged bundle of a failed download is deleted by the expiry run', function () {
    $tenant = Lifecycle::school('s135');
    $requester = Lifecycle::staff(['tenant.export']);
    $job = app(ManualExports::class)->request($requester, $tenant, 'backup_verification', 'Verify the restore of this school', false, 7);
    app(ManualExports::class)->approve(Lifecycle::staff(['tenant.export_approve']), $job, 'Incident ticket checked');
    Lifecycle::backupSucceeded($job->id);
    $download = app(ExportDownloads::class)->request($requester, $job->refresh());
    @mkdir(ExportDownloads::stagingDir(), 0770, true);
    $path = ExportDownloads::stagingDir().'/'.$download->id.'.tar';
    file_put_contents($path, 'damaged bundle');
    $download->forceFill(['status' => 'failed', 'staged_name' => $download->id.'.tar', 'error' => 'checksum mismatch'])->save();

    app(ExportDownloads::class)->expire();
    expect(is_file($path))->toBeFalse()->and($download->refresh()->staged_name)->toBeNull();
});

test('S13-14: a suppressed (legal hold) export notice never appears on the school\'s offboarding page over HTTP', function () {
    $tenant = Lifecycle::school('s1314');
    $job = app(ManualExports::class)->request(Lifecycle::staff(['tenant.export']), $tenant, 'legal_hold', 'Court order reference LH-2027-04', false, null);
    app(ManualExports::class)->approve(Lifecycle::staff(['tenant.export_approve']), $job, 'Court order checked');
    expect(LifecycleNotice::query()->where('tenant_id', $tenant->id)->where('external_delivery', 'suppressed')->count())->toBe(1);

    Identities::fullySignedIn(Lifecycle::schoolUser($tenant, ['subscription.view']), $tenant);
    $this->get(route('school.offboarding'))->assertOk()->assertDontSee('LH-2027-04')->assertDontSee('Legal hold')->assertDontSee('legal_hold');
});

test('lifecycle:tick --as-of moves the clock for one local run only, and is refused outside local and testing', function () {
    $tenant = Lifecycle::school('asof');
    $cancelled = Lifecycle::at('2027-01-04 10:00:00');
    Lifecycle::cancel($tenant);
    CarbonImmutable::setTestNow();
    Carbon::setTestNow();

    $this->artisan('lifecycle:tick', ['--as-of' => $cancelled->addDays(31)->format('Y-m-d H:i')])->assertSuccessful();
    expect($tenant->refresh()->status->value)->toBe('archived')->and(CarbonImmutable::hasTestNow())->toBeFalse();

    app()->detectEnvironment(fn () => 'production');
    $this->artisan('lifecycle:tick', ['--as-of' => '2027-06-01 10:00'])->assertFailed();
    app()->detectEnvironment(fn () => 'testing');
});
