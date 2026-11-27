<?php

declare(strict_types=1);

use App\Modules\Identity\Models\CentralUser as User;
use App\Support\Audit\AuditEvent;
use App\Support\Files\FileLifecycle;
use App\Support\Files\FileObject;
use App\Support\Files\FileStore;
use App\Support\Files\StoredFile;
use App\Support\Files\TenantFileObject;
use App\Support\Tenancy\CurrentTenant;
use App\Support\Tenancy\TenantKey;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Fixtures\Foundation\FixedTenant;

// AC3: FileStore with signed URLs works, and no binary DB columns exist (§10.11.4, §18.3, SEC-10).

uses(RefreshDatabase::class);

beforeEach(fn () => Storage::fake('local'));

function storeCentral(): FileObject
{
    $file = app(FileStore::class)->put('%PDF-1.4 fixture', new StoredFile('reports', 'pdf', 'reports.download', 'export', 'user', '1'));
    assert($file instanceof FileObject);

    return $file;
}

test('a central file is stored under central/{module}/{yyyy}/{mm}/{ulid}.{ext} with full metadata', function () {
    Carbon::setTestNow('2026-11-26 10:00:00');
    $file = storeCentral();
    $stored = FileObject::query()->findOrFail($file->id);

    expect($stored->path)->toBe("central/reports/2026/11/{$file->id}.pdf")
        ->and(Storage::disk('local')->get($stored->path))->toBe('%PDF-1.4 fixture')
        ->and($stored->checksum_sha256)->toBe(hash('sha256', '%PDF-1.4 fixture'))
        ->and($stored->size_bytes)->toBe(16)
        ->and($stored->mime_type)->toBe('application/pdf')
        ->and($stored->permissions_key)->toBe('reports.download')
        ->and($stored->retention_class)->toBe('export')
        ->and($stored->owner_type)->toBe('user')
        ->and($stored->lifecycle_state)->toBe(FileLifecycle::Active);
});

test('the signed link downloads the file for the user it was issued to, and the download is audited', function () {
    $user = User::factory()->create();
    $file = storeCentral();
    $url = app(FileStore::class)->temporaryUrl($file, $user);

    $this->actingAs($user)->get($url)
        ->assertOk()
        ->assertHeader('Content-Disposition', 'attachment; filename="'.$file->id.'.pdf"')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertSee('%PDF-1.4 fixture', false);

    $audit = AuditEvent::query()->where('action', 'file.downloaded')->sole();
    expect($audit->sensitive_read)->toBeTrue()->and($audit->subject_id)->toBe($file->id);
});

test('the link carries the scope and expires in 5 minutes by default', function () {
    Carbon::setTestNow('2026-11-26 10:00:00');
    $url = app(FileStore::class)->temporaryUrl(storeCentral(), User::factory()->create());
    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

    expect($url)->toContain('/files/central/')
        ->and((int) $query['expires'])->toBe(Carbon::parse('2026-11-26 10:05:00')->getTimestamp());
});

test('a link is refused for another user, after expiry, when tampered or without signing in', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $file = storeCentral();
    $url = app(FileStore::class)->temporaryUrl($file, $owner);

    $this->get($url)->assertNotFound();
    $this->actingAs($other)->get($url)->assertNotFound();
    $this->actingAs($owner)->get(str_replace('/'.$owner->id.'?', '/'.$other->id.'?', $url))->assertForbidden();

    Carbon::setTestNow(now()->addSeconds(301));
    $this->actingAs($owner)->get($url)->assertForbidden();
});

test('an archived or deleted file is not served', function () {
    $user = User::factory()->create();
    $file = storeCentral();
    $url = app(FileStore::class)->temporaryUrl($file, $user);
    DB::table('file_objects')->where('id', $file->id)->update(['lifecycle_state' => FileLifecycle::Archived->value]);

    $this->actingAs($user)->get($url)->assertNotFound();
});

test('a link longer than the 5-minute maximum is refused', function () {
    expect(fn () => app(FileStore::class)->temporaryUrl(storeCentral(), User::factory()->create(), 301))
        ->toThrow(InvalidArgumentException::class);
});

test('a school file needs the resolved school: storing, reading and linking fail closed without it', function () {
    $file = (new TenantFileObject)->forceFill(['id' => '01JD0000000000000000000000', 'path' => 'demo1/reports/2026/11/01JD0000000000000000000000.pdf']);

    expect(fn () => app(FileStore::class)->put('x', new StoredFile('reports', 'pdf', 'k', 'export'), new TenantKey('demo1')))
        ->toThrow(LogicException::class)
        ->and(fn () => app(FileStore::class)->temporaryUrl($file, User::factory()->create()))
        ->toThrow(LogicException::class);
});

test('a school link carries the school key and is refused inside another school', function () {
    $user = User::factory()->create();
    $file = (new TenantFileObject)->forceFill(['id' => '01JD0000000000000000000000', 'path' => 'demo1/reports/2026/11/01JD0000000000000000000000.pdf']);

    app()->instance(CurrentTenant::class, new FixedTenant(new TenantKey('demo1')));
    $url = app(FileStore::class)->temporaryUrl($file, $user);
    expect($url)->toContain('/files/demo1/01JD0000000000000000000000/');

    // The same signed link, used while another school is resolved, does not reach any file.
    app()->instance(CurrentTenant::class, new FixedTenant(new TenantKey('demo2')));
    $this->actingAs($user)->get($url)->assertNotFound();
    expect(fn () => app(FileStore::class)->temporaryUrl($file, $user))->toThrow(LogicException::class);
});

test('inside a resolved school, put() stores a school file by default; a platform file must be declared', function () {
    app()->instance(CurrentTenant::class, new FixedTenant(new TenantKey('demo1')));
    $store = app(FileStore::class);

    // The school database is not migrated until Prompt 05, so the school save fails; it must never fall back to
    // the central table or a central path.
    expect(fn () => $store->put('x', new StoredFile('reports', 'pdf', 'k', 'export')))->toThrow(QueryException::class)
        ->and(FileObject::query()->count())->toBe(0)
        ->and(Storage::disk('local')->allFiles('central'))->toBe([])
        ->and(Storage::disk('local')->allFiles('demo1'))->toBe([]);

    $platform = $store->put('%PDF-1.4 fixture', new StoredFile('reports', 'pdf', 'k', 'export'), platformFile: true);
    expect($platform->path)->toStartWith('central/');
});

test('a public disk is refused for private files', function () {
    config(['alt.files.disk' => 'public']);

    expect(fn () => storeCentral())->toThrow(LogicException::class, 'public');
});

test('downloads carry a sandbox Content-Security-Policy', function () {
    $user = User::factory()->create();
    $url = app(FileStore::class)->temporaryUrl(storeCentral(), $user);

    $this->actingAs($user)->get($url)->assertHeader('Content-Security-Policy', "sandbox; default-src 'none'");
});

test('Laravel\'s own local-disk file route is off, so private files have no other way out', function () {
    expect(config('filesystems.disks.local.serve'))->toBeFalse()
        ->and(collect(app('router')->getRoutes()->getRoutes())->map->getName()->filter()->all())->not->toContain('storage.local');
});

test('no binary or blob column exists in the central database (live schema)', function () {
    $columns = DB::select(
        "select table_name, column_name, data_type from information_schema.columns
         where table_schema = database() and data_type in ('binary','varbinary','tinyblob','blob','mediumblob','longblob')"
    );

    expect($columns)->toBe([]);
});
