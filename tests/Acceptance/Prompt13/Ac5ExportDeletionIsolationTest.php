<?php

declare(strict_types=1);

use App\Modules\Tenancy\Models\Tenant;
use App\Modules\TenantExport\ManualExports;
use App\Modules\TenantExport\Structured\StructuredExports;
use App\Modules\TenantLifecycle\Actions\LifecycleRefused;
use App\Modules\TenantLifecycle\Deletion\DeletionWorkflow;
use App\Modules\TenantLifecycle\Deletion\ExecuteTenantDeletion;
use App\Support\Files\FileStore;
use App\Support\Files\StoredFile;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Fixtures\Identity\Identities;
use Tests\Fixtures\Lifecycle\Lifecycle;

// AC5 (TEN-06, OFF-04, EXP-01; §9.2, §19.1, §9.10.8): exporting or deleting one school never reads or changes another.
// Proof: the per-table checksums and the files of schools A and C are identical before and after B is exported and
// deleted; B's exports hold only B's data; nobody in A reaches B's export.

uses(RefreshDatabase::class)->group('isolation');

afterEach(function () {
    CarbonImmutable::setTestNow();
    Carbon::setTestNow();
});

/** CHECKSUM TABLE of every table of the school's database, read through the provisioning account. */
function p13Checksums(Tenant $tenant): array
{
    $db = $tenant->database()->firstOrFail()->database;
    $tables = DB::connection('provisioner')->select('SELECT TABLE_NAME AS t FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? ORDER BY TABLE_NAME', [$db]);
    $sums = [];
    foreach ($tables as $row) {
        $result = DB::connection('provisioner')->selectOne('CHECKSUM TABLE `'.$db.'`.`'.$row->t.'`');
        $sums[$row->t] = (string) $result->Checksum;
    }

    return $sums;
}

function p13Files(Tenant $tenant): array
{
    $disk = Storage::disk((string) config('alt.files.disk'));
    $files = [];
    foreach ($disk->allFiles($tenant->tenantKey()->value) as $path) {
        $files[$path] = hash('sha256', (string) $disk->get($path));
    }
    ksort($files);

    return $files;
}

function p13Populate(Tenant $tenant, string $name): void
{
    Identities::schoolUser($tenant, ['name' => $name]);
    Identities::in($tenant, fn () => app(FileStore::class)->put('file of '.$name, new StoredFile('documents', 'txt', 'audit.view', 'standard')));
}

test('AC5: exporting and deleting school B leaves schools A and C byte-for-byte unchanged', function () {
    $a = Lifecycle::school('iso-a');
    $c = Lifecycle::school('iso-c');
    $b = Lifecycle::school('iso-b');
    p13Populate($a, 'Musu Kamara');
    p13Populate($b, 'Jallah Flomo');
    p13Populate($c, 'Garmai Sirleaf');
    $before = ['a' => p13Checksums($a), 'c' => p13Checksums($c), 'fa' => p13Files($a), 'fc' => p13Files($c), 'b' => p13Checksums($b)];

    // Structured export of B: B's data only.
    $user = Lifecycle::schoolUser($b, ['export.data']);
    $export = Identities::in($b, fn () => app(StructuredExports::class)->request($user));
    [$zipBytes] = Identities::in($b, fn () => app(StructuredExports::class)->download($user, $export->id));
    $tmp = tempnam(sys_get_temp_dir(), 'p13iso');
    file_put_contents($tmp, $zipBytes);
    $zip = new ZipArchive;
    $zip->open($tmp);
    $users = (string) $zip->getFromName('users.csv');
    $zip->close();
    unlink($tmp);
    expect($users)->toContain('Jallah Flomo')->not->toContain('Musu Kamara')->not->toContain('Garmai Sirleaf');

    // A manual export of B names B alone.
    $job = app(ManualExports::class)->request(Lifecycle::staff(['tenant.export']), $b, 'backup_verification', 'Verify the restore of this school', false, 7);
    expect($job->tenant_id)->toBe($b->id);

    // Deletion of B (B's own files, including its export, are listed just before it).
    $before['fb'] = p13Files($b);
    $request = Lifecycle::pendingDeletion($b);
    $request = app(DeletionWorkflow::class)->submit(Lifecycle::staff(), $request, 'Retention period ended; no reactivation');
    app(DeletionWorkflow::class)->decide(Lifecycle::superAdmin(), $request, true, 'Retention ended for school B');
    app(DeletionWorkflow::class)->decide(Lifecycle::staff(['tenant.approve_deletion']), $request, true, 'Second approval for school B');
    Lifecycle::backupSucceeded($request->pre_deletion_export_id);
    expect(app(ExecuteTenantDeletion::class)($request->id))->toBe('completed');

    expect(p13Checksums($a))->toBe($before['a'])->and(p13Checksums($c))->toBe($before['c'])
        ->and(p13Files($a))->toBe($before['fa'])->and(p13Files($c))->toBe($before['fc'])
        // B itself was changed: its verified Category 1 table is emptied; its unverified files are kept (Q-134).
        ->and(p13Checksums($b)['permissions'])->not->toBe($before['b']['permissions'])
        ->and(p13Files($b))->toBe($before['fb'])
        ->and($a->refresh()->status->value)->toBe('active')->and($c->refresh()->status->value)->toBe('active');
});

test('AC5: a user of school A can never download school B\'s structured export', function () {
    $a = Lifecycle::school('dl-a');
    $b = Lifecycle::school('dl-b');
    $userB = Lifecycle::schoolUser($b, ['export.data']);
    $userA = Lifecycle::schoolUser($a, ['export.data']);
    $export = Identities::in($b, fn () => app(StructuredExports::class)->request($userB));

    // In A's context with B's export id: not found for A.
    expect(fn () => Identities::in($a, fn () => app(StructuredExports::class)->download($userA, $export->id)))->toThrow(LifecycleRefused::class)
        // B's user signed into A's context (wrong membership): refused.
        ->and(fn () => Identities::in($a, fn () => app(StructuredExports::class)->download($userB, $export->id)))->toThrow(AuthorizationException::class);
});

test('AC5: the deletion job opens only the school it was approved for', function () {
    $a = Lifecycle::school('del-a');
    $b = Lifecycle::school('del-b');
    $request = Lifecycle::pendingDeletion($b);
    $request = app(DeletionWorkflow::class)->submit(Lifecycle::staff(), $request, 'Retention period ended; no reactivation');

    // Pointing the approved request at another school is caught: A is not Pending Deletion.
    DB::connection('central')->table('deletion_requests')->where('id', $request->id)->update(['tenant_id' => $a->id]);
    $before = p13Checksums($a);
    app(DeletionWorkflow::class)->decide(Lifecycle::superAdmin(), $request->refresh(), true, 'Retention ended for this one');
    app(DeletionWorkflow::class)->decide(Lifecycle::staff(['tenant.approve_deletion']), $request->refresh(), true, 'Second approval given here');
    Lifecycle::backupSucceeded($request->pre_deletion_export_id);

    // The queued job already ran at the second approval (sync queue in tests); run it again from the CLI as well.
    app(ExecuteTenantDeletion::class)($request->id);
    expect($request->refresh()->status)->toBe('failed')->and($request->error)->toContain('no longer allow')
        ->and(p13Checksums($a))->toBe($before)->and($a->refresh()->status->value)->toBe('active');
});
