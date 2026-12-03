<?php

declare(strict_types=1);

use App\Modules\Backup\Models\ExportJob;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\TenantExport\ExportDownloads;
use App\Modules\TenantExport\ManualExports;
use App\Modules\TenantExport\Models\ExportDownload;
use App\Modules\TenantExport\Models\StructuredExport;
use App\Modules\TenantExport\RawExportRelease;
use App\Modules\TenantExport\Structured\StructuredExports;
use App\Modules\TenantLifecycle\Actions\LifecycleRefused;
use App\Modules\TenantLifecycle\Models\LifecycleNotice;
use App\Support\Audit\AuditEvent;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Fixtures\Identity\Identities;
use Tests\Fixtures\Lifecycle\Lifecycle;

// AC4 (EXP-01–EXP-04, OFF-05; §19.1, §9.10.5; D-45, D-46, D-47, D13-1): manual exports need a reason and a second
// person; the school is told within one business day unless a legal hold or security investigation suppresses it; the
// download is encrypted, checksummed, single-use and expiring; raw export to a school is disabled; history is kept.
// The agent side (one school per artefact, encryption to the public key, checksums, expiry in the repository) is
// proven by tests/backup/run.sh section 2b.

uses(RefreshDatabase::class);

afterEach(function () {
    CarbonImmutable::setTestNow();
    Carbon::setTestNow();
    foreach (glob(ExportDownloads::stagingDir().'/*.tar') ?: [] as $file) {
        unlink($file);
    }
});

function p13ManualExport(Tenant $tenant, string $category = 'backup_verification'): array
{
    $requester = Lifecycle::staff(['tenant.export']);
    $job = app(ManualExports::class)->request($requester, $tenant, $category, 'Verify the restore of this school after the incident', false, 7);

    return [$job, $requester];
}

/** What the backup agent does on `alt-backup downloads` (proven against the real agent in tests/backup/run.sh). */
function p13Stage(ExportDownload $download, string $bytes = 'encrypted bundle bytes'): void
{
    @mkdir(ExportDownloads::stagingDir(), 0770, true);
    file_put_contents(ExportDownloads::stagingDir().'/'.$download->id.'.tar', $bytes);
    $download->forceFill(['status' => 'ready', 'staged_name' => $download->id.'.tar', 'staged_bytes' => strlen($bytes), 'staged_sha256' => hash('sha256', $bytes),
        'recipient_key_fingerprint' => str_repeat('a', 64), 'ready_at' => now('UTC'), 'staged_expires_at' => now('UTC')->addHours(24)])->save();
}

test('AC4 (D-45): a manual export needs a category, a reason and an expiry, and waits for a second person', function () {
    $tenant = Lifecycle::school('manual');
    $exports = app(ManualExports::class);
    $requester = Lifecycle::staff(['tenant.export', 'tenant.export_approve']);

    expect(fn () => $exports->request($requester, $tenant, 'nonsense', 'Verify the restore of this school', false, 7))->toThrow(LifecycleRefused::class)
        ->and(fn () => $exports->request($requester, $tenant, 'backup_verification', 'short', false, 7))->toThrow(LifecycleRefused::class)
        ->and(fn () => $exports->request($requester, $tenant, 'backup_verification', 'Verify the restore of this school', false, 30))->toThrow(LifecycleRefused::class)
        ->and(fn () => $exports->request(Lifecycle::staff(['tenant.lifecycle']), $tenant, 'backup_verification', 'Verify the restore of this school', false, 7))->toThrow(AuthorizationException::class);

    $job = $exports->request($requester, $tenant, 'backup_verification', 'Verify the restore of this school after the incident', true, 7);
    expect($job->status)->toBe('pending_approval')->and($job->trigger->value)->toBe('manual')->and($job->tenant_id)->toBe($tenant->id)
        ->and($job->expires_at)->not->toBeNull();

    // The requester can never approve, even holding the approval permission (audited, security event).
    expect(fn () => $exports->approve($requester, $job, 'Approving my own export'))->toThrow(LifecycleRefused::class, 'you requested')
        ->and(AuditEvent::query()->where('action', 'approval.self_approval_refused')->exists())->toBeTrue()
        ->and($job->refresh()->status)->toBe('pending_approval');

    $approver = Lifecycle::staff(['tenant.export_approve']);
    $exports->approve($approver, $job, 'Incident ticket checked');
    $job->refresh();
    expect($job->status)->toBe('queued')->and($job->approved_by)->toBe($approver->id)->and($job->approved_by)->not->toBe($job->requested_by)
        ->and($job->approval_request_id)->not->toBeNull();
});

test('AC4 (D-46): the school is notified within one business day; a legal hold or investigation suppresses it', function () {
    $tenant = Lifecycle::school('notice');
    Lifecycle::at('2027-01-08 15:00:00'); // a Friday
    [$job] = p13ManualExport($tenant);
    app(ManualExports::class)->approve(Lifecycle::staff(['tenant.export_approve']), $job, 'Incident ticket checked');

    $notice = LifecycleNotice::query()->where('tenant_id', $tenant->id)->where('stage', 'manual_export')->firstOrFail();
    expect($notice->external_delivery)->toBe('pending_engine')->and($notice->subject_id)->toBe($job->id)
        ->and($notice->due_by->toDateTimeString())->toBe('2027-01-11 15:00:00'); // Monday: the next business day

    foreach (['legal_hold', 'security_investigation'] as $category) {
        [$held] = p13ManualExport($tenant, $category);
        app(ManualExports::class)->approve(Lifecycle::staff(['tenant.export_approve']), $held, 'Counsel instruction on file');
        $suppressed = LifecycleNotice::query()->where('subject_id', $held->id)->firstOrFail();
        expect($held->refresh()->notice_suppressed)->toBeTrue()->and($suppressed->external_delivery)->toBe('suppressed')
            ->and($suppressed->suppressed_reason)->toBe($category);
    }
});

test('AC4 (D13-1): the download link is the requester\'s only, single-use, expiring, and checked against its checksum', function () {
    $tenant = Lifecycle::school('download');
    [$job, $requester] = p13ManualExport($tenant);
    app(ManualExports::class)->approve(Lifecycle::staff(['tenant.export_approve']), $job, 'Incident ticket checked');
    $downloads = app(ExportDownloads::class);

    expect(fn () => $downloads->request($requester, $job->refresh()))->toThrow(LifecycleRefused::class, 'finished');
    Lifecycle::backupSucceeded($job->id);
    $download = $downloads->request($requester, $job->refresh());
    expect(fn () => $downloads->issueLink($requester, $download))->toThrow(LifecycleRefused::class, 'not ready');
    p13Stage($download);

    expect(fn () => $downloads->issueLink(Lifecycle::staff(['tenant.export']), $download->refresh()))->toThrow(LifecycleRefused::class, 'person who requested');
    $url = $downloads->issueLink($requester, $download->refresh());
    $token = basename((string) parse_url($url, PHP_URL_PATH));
    expect($download->refresh()->token_hash)->toBe(hash('sha256', $token))
        ->and((int) round(CarbonImmutable::now()->diffInMinutes($download->link_expires_at)))->toBe(15);

    // Someone else holding the link cannot use it; a wrong token is refused; the right one works exactly once.
    expect(fn () => $downloads->consume(Lifecycle::staff(['tenant.export']), $download->id, $token, null))->toThrow(LifecycleRefused::class)
        ->and(fn () => $downloads->consume($requester, $download->id, 'wrong-token', null))->toThrow(LifecycleRefused::class);
    $path = $downloads->consume($requester, $download->id, $token, null);
    expect(file_get_contents($path))->toBe('encrypted bundle bytes')
        ->and(fn () => $downloads->consume($requester, $download->id, $token, null))->toThrow(LifecycleRefused::class)
        ->and($download->refresh()->status)->toBe('downloaded')
        ->and(AuditEvent::query()->where('action', 'tenant_export.downloaded')->exists())->toBeTrue();
});

test('AC4 (D13-1): an expired link and a tampered staged copy are refused; expiry deletes the staged copy', function () {
    $tenant = Lifecycle::school('expiry');
    [$job, $requester] = p13ManualExport($tenant);
    app(ManualExports::class)->approve(Lifecycle::staff(['tenant.export_approve']), $job, 'Incident ticket checked');
    Lifecycle::backupSucceeded($job->id);
    $downloads = app(ExportDownloads::class);

    $late = $downloads->request($requester, $job->refresh());
    p13Stage($late);
    $token = basename((string) parse_url($downloads->issueLink($requester, $late->refresh()), PHP_URL_PATH));
    Lifecycle::at(CarbonImmutable::now()->addMinutes(16));
    expect(fn () => $downloads->consume($requester, $late->id, $token, null))->toThrow(LifecycleRefused::class);

    Lifecycle::at(CarbonImmutable::now()->addDay());
    $downloads->expire();
    expect($late->refresh()->status)->toBe('expired')->and(is_file(ExportDownloads::stagingDir().'/'.$late->id.'.tar'))->toBeFalse();

    $tampered = $downloads->request($requester, $job->refresh());
    p13Stage($tampered);
    file_put_contents(ExportDownloads::stagingDir().'/'.$tampered->id.'.tar', 'something else');
    $token = basename((string) parse_url($downloads->issueLink($requester, $tampered->refresh()), PHP_URL_PATH));
    expect(fn () => $downloads->consume($requester, $tampered->id, $token, null))->toThrow(LifecycleRefused::class, 'damaged')
        ->and($tampered->refresh()->status)->toBe('failed');
});

test('AC4 (D-47): raw database export to a school is disabled; an attempt is refused and audited', function () {
    $tenant = Lifecycle::school('raw');
    $release = app(RawExportRelease::class);

    expect($release->enabled())->toBeFalse()
        ->and(fn () => $release->release(Lifecycle::superAdmin(['tenant.export']), $tenant, 'School asked for its SQL dump'))->toThrow(LifecycleRefused::class)
        ->and(AuditEvent::query()->where('action', 'tenant_export.raw_release_refused')->exists())->toBeTrue();
});

test('AC4 (§9.10.5): the school\'s structured export is one ZIP of CSV files with checksums, made in its own storage', function () {
    $tenant = Lifecycle::school('structured');
    Identities::schoolUser($tenant, ['name' => '=HYPERLINK("http://evil")']);
    $user = Lifecycle::schoolUser($tenant, ['export.data']);
    $outsider = Lifecycle::schoolUser($tenant, ['audit.view']);
    $exports = app(StructuredExports::class);

    expect(fn () => Identities::in($tenant, fn () => $exports->request($outsider)))->toThrow(AuthorizationException::class);
    $export = Identities::in($tenant, fn () => $exports->request($user));
    $export = StructuredExport::query()->findOrFail($export->id);
    expect($export->status)->toBe('ready')->and($export->checksum_sha256)->toMatch('/^[0-9a-f]{64}$/')->and($export->datasets)->toHaveKey('users');

    [$zipBytes] = Identities::in($tenant, fn () => $exports->download($user, $export->id));
    $tmp = tempnam(sys_get_temp_dir(), 'p13zip');
    file_put_contents($tmp, $zipBytes);
    $zip = new ZipArchive;
    $zip->open($tmp);
    $manifest = json_decode((string) $zip->getFromName('manifest.json'), true);
    $users = (string) $zip->getFromName('users.csv');
    $zip->close();
    unlink($tmp);

    expect(hash('sha256', $zipBytes))->toBe($export->checksum_sha256)
        ->and($manifest['school_code'])->toBe($tenant->school_code)
        ->and(collect($manifest['files'])->firstWhere('file', 'users.csv')['sha256'])->toBe(hash('sha256', $users))
        ->and($users)->toContain("'=HYPERLINK")->not->toContain(',=HYPERLINK')
        ->and($export->refresh()->downloads)->toBe(1);
});

test('AC4 (§19.1): the export history keeps every export with its trigger, people, status and checksum', function () {
    $tenant = Lifecycle::school('history');
    [$job, $requester] = p13ManualExport($tenant);
    $approver = Lifecycle::staff(['tenant.export_approve']);
    app(ManualExports::class)->approve($approver, $job, 'Incident ticket checked');
    Lifecycle::backupSucceeded($job->id);

    $row = ExportJob::query()->findOrFail($job->id);
    expect($row->requested_by)->toBe($requester->id)->and($row->approved_by)->toBe($approver->id)->and($row->reason)->not->toBeEmpty()
        ->and($row->checksum_sha256)->toMatch('/^[0-9a-f]{64}$/')->and($row->storage_ref)->not->toBeEmpty()->and($row->status)->toBe('succeeded');
});
