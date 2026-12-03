<?php

declare(strict_types=1);

use App\Modules\TenantExport\ExportDownloads;
use App\Modules\TenantExport\ManualExports;
use App\Modules\TenantExport\Structured\StructuredExports;
use App\Modules\TenantLifecycle\Actions\LifecycleScheduler;
use App\Modules\TenantLifecycle\Notifications\LifecycleNotices;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Fixtures\Identity\Identities;
use Tests\Fixtures\Lifecycle\Lifecycle;

// Prompt 13 isolation (TEN-06, .claude/rules/10-tenancy.md): every new endpoint and action is tried A-against-B.

uses(RefreshDatabase::class)->group('isolation');

afterEach(function () {
    CarbonImmutable::setTestNow();
    Carbon::setTestNow();
    foreach (glob(ExportDownloads::stagingDir().'/*.tar') ?: [] as $file) {
        unlink($file);
    }
});

test('a school user of A gets 404 for school B\'s structured export over HTTP, and 200 for A\'s own', function () {
    $a = Lifecycle::school('http-a');
    $b = Lifecycle::school('http-b');
    $userA = Lifecycle::schoolUser($a, ['export.data']);
    $userB = Lifecycle::schoolUser($b, ['export.data']);
    $exportA = Identities::in($a, fn () => app(StructuredExports::class)->request($userA));
    $exportB = Identities::in($b, fn () => app(StructuredExports::class)->request($userB));

    Identities::fullySignedIn($userA, $a);
    $this->get(route('school.offboarding.export', ['export' => $exportB->id]))->assertNotFound();
    $this->get(route('school.offboarding.export', ['export' => $exportA->id]))->assertOk()->assertHeader('Content-Type', 'application/zip');
});

test('the offboarding page of A shows only A\'s notices', function () {
    $a = Lifecycle::school('notice-a');
    $b = Lifecycle::school('notice-b');
    app(LifecycleNotices::class)->record($b, 'cancellation_requested', ['category' => 'other-school-marker']);
    app(LifecycleNotices::class)->record($a, 'cancellation_withdrawn');
    $userA = Lifecycle::schoolUser($a, ['subscription.view']);

    Identities::fullySignedIn($userA, $a);
    $this->get(route('school.offboarding'))->assertOk()->assertSee('Cancellation withdrawn')->assertDontSee('Cancellation requested')->assertDontSee($b->school_code);
});

test('an archived school reaches only its offboarding page, never its other modules', function () {
    $a = Lifecycle::school('archived');
    $admin = Identities::schoolUser($a, [], ['school_administrator' => null]);
    $cancelled = Lifecycle::at('2027-01-04 10:00:00');
    Lifecycle::cancel($a);
    Lifecycle::at($cancelled->addDays(31));
    app(LifecycleScheduler::class)->tick();
    expect($a->refresh()->status->value)->toBe('archived');

    Identities::fullySignedIn($admin, $a);
    $this->get(route('school.offboarding'))->assertOk();
    $this->get(route('school.profile'))->assertForbidden();
});

test('a platform download link works only for the person it was issued to', function () {
    $tenant = Lifecycle::school('link');
    $requester = Lifecycle::staff(['tenant.export']);
    $job = app(ManualExports::class)->request($requester, $tenant, 'backup_verification', 'Verify the restore of this school', false, 7);
    app(ManualExports::class)->approve(Lifecycle::staff(['tenant.export_approve']), $job, 'Incident ticket checked');
    Lifecycle::backupSucceeded($job->id);
    $download = app(ExportDownloads::class)->request($requester, $job->refresh());
    @mkdir(ExportDownloads::stagingDir(), 0770, true);
    file_put_contents(ExportDownloads::stagingDir().'/'.$download->id.'.tar', 'bundle');
    $download->forceFill(['status' => 'ready', 'staged_name' => $download->id.'.tar', 'staged_sha256' => hash('sha256', 'bundle'), 'staged_expires_at' => now('UTC')->addDay()])->save();
    $url = app(ExportDownloads::class)->issueLink($requester, $download->refresh());

    Identities::fullySignedIn(Lifecycle::staff(['tenant.export']), null);
    $this->get($url)->assertNotFound();
    expect($download->refresh()->status)->toBe('ready');

    Identities::fullySignedIn($requester, null);
    $this->get($url)->assertOk();
    $this->get($url)->assertNotFound();
    expect($download->refresh()->status)->toBe('downloaded');
});
