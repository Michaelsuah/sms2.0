<?php

declare(strict_types=1);

use App\Modules\Mapping\Actions\LocationRefused;
use App\Modules\Mapping\Models\MapRelease;
use App\Modules\Mapping\Releases\MapReleases;
use App\Support\Audit\AuditEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;

// AC3 (MAP-05, D-62, §8.8.3, §18.8): tile releases are versioned and checksummed, prepared off-server. The application
// registers a release only when every file matches the manifest and nothing unlisted is present; activation checks
// again, keeps the previous release as the rollback target, and a production release waits for EV-12.

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->root = sys_get_temp_dir().'/alt-maps-'.Str::lower(Str::random(10));
    File::ensureDirectoryExists($this->root);
    config(['alt.mapping.tiles.releases_path' => $this->root]);
    $this->releases = app(MapReleases::class);
});

afterEach(function () {
    File::deleteDirectory($this->root);
});

/** Writes a release directory with its manifest, as infra/maps/make-manifest.py does. */
function p14Release(string $root, string $version, string $environment = 'development', array $overrides = []): string
{
    $dir = $root.'/'.$version;
    File::ensureDirectoryExists($dir.'/fonts/Noto Sans Regular');
    $files = ['config.json' => '{"options":{}}', 'liberia.mbtiles' => random_bytes(2048), 'alt-base.json' => '{"version":8}', 'fonts/Noto Sans Regular/0-255.pbf' => random_bytes(64)];
    $listed = [];
    foreach ($files as $name => $bytes) {
        file_put_contents($dir.'/'.$name, $bytes);
        $listed[$name] = ['sha256' => hash('sha256', $bytes), 'size' => strlen($bytes)];
    }
    $manifest = [
        'version' => $version, 'environment' => $environment, 'source' => 'Fictional test extract', 'source_date' => '2026-12-01',
        'tool' => 'test fixture', 'attribution' => '© OpenStreetMap contributors', 'licence_notes' => 'Test data only',
        'backup_requirement' => 'Rebuildable; keep the previous release', 'files' => $listed, ...$overrides,
    ];
    file_put_contents($dir.'/RELEASE.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

    return $dir;
}

test('AC3: a release is registered with its version, provenance, size and the SHA-256 of its manifest', function () {
    $dir = p14Release($this->root, 'dev-20261201-test');

    $release = $this->releases->register('dev-20261201-test');

    expect($release->version)->toBe('dev-20261201-test')->and($release->environment)->toBe('development')
        ->and($release->sha256)->toBe(hash_file('sha256', $dir.'/RELEASE.json'))
        ->and($release->size_bytes)->toBe(2048 + 64 + strlen('{"options":{}}') + strlen('{"version":8}'))
        ->and($release->files)->toHaveCount(4)->and($release->status)->toBe('registered')
        ->and($release->source_date->toDateString())->toBe('2026-12-01')
        ->and(AuditEvent::query()->where('action', 'mapping.release.registered')->exists())->toBeTrue()
        ->and(fn () => $this->releases->register('dev-20261201-test'))->toThrow(LocationRefused::class, 'already registered');
});

test('AC3: a changed, missing or unlisted file, or a bad manifest, is refused', function (Closure $spoil, string $message) {
    $dir = p14Release($this->root, 'dev-20261202-test');
    $spoil($dir);

    expect(fn () => $this->releases->register('dev-20261202-test'))->toThrow(LocationRefused::class, $message)
        ->and(MapRelease::query()->count())->toBe(0);
})->with([
    'tampered tile file' => [fn (string $d) => file_put_contents($d.'/liberia.mbtiles', 'tampered'), 'mismatch'],
    'missing file' => [fn (string $d) => unlink($d.'/alt-base.json'), 'mismatch'],
    'unlisted extra file' => [fn (string $d) => file_put_contents($d.'/extra.js', 'alert(1)'), 'not listed'],
    'no manifest' => [fn (string $d) => unlink($d.'/RELEASE.json'), 'No RELEASE.json'],
    'version differs from directory' => [fn (string $d) => file_put_contents($d.'/RELEASE.json', str_replace('dev-20261202-test', 'dev-other', (string) file_get_contents($d.'/RELEASE.json'))), 'must match'],
    'path traversal in manifest' => [function (string $d) {
        $m = json_decode((string) file_get_contents($d.'/RELEASE.json'), true);
        $m['files']['../../.env'] = ['sha256' => str_repeat('0', 64), 'size' => 1];
        file_put_contents($d.'/RELEASE.json', json_encode($m));
    }, 'bad path'],
]);

test('AC3: a bad version name is refused before any file is read', function () {
    expect(fn () => $this->releases->register('../etc'))->toThrow(LocationRefused::class, 'lower-case')
        ->and(fn () => $this->releases->activate('Active'))->toThrow(LocationRefused::class, 'lower-case');
});

test('AC3: activation re-checks the files, points "active" at the release and keeps the previous one as the rollback target', function () {
    p14Release($this->root, 'dev-20261201-one');
    p14Release($this->root, 'dev-20261208-two');
    $this->releases->register('dev-20261201-one');
    $this->releases->register('dev-20261208-two');

    $this->releases->activate('dev-20261201-one');
    $two = $this->releases->activate('dev-20261208-two');
    expect(readlink($this->root.'/active'))->toBe('dev-20261208-two')
        ->and($two->previous_version)->toBe('dev-20261201-one')
        ->and(MapRelease::query()->where('version', 'dev-20261201-one')->value('status'))->toBe('retired');

    // Rollback: activate the previous release again.
    $this->artisan('maps:release', ['version' => 'dev-20261201-one', '--activate-only' => true])->assertSuccessful();
    expect(readlink($this->root.'/active'))->toBe('dev-20261201-one')
        ->and(MapRelease::query()->where('status', 'active')->pluck('version')->all())->toBe(['dev-20261201-one']);
});

test('AC3: files changed after registration are refused at activation', function () {
    $dir = p14Release($this->root, 'dev-20261203-test');
    $this->releases->register('dev-20261203-test');
    file_put_contents($dir.'/liberia.mbtiles', 'swapped after review');

    expect(fn () => $this->releases->activate('dev-20261203-test'))->toThrow(LocationRefused::class)
        ->and(is_link($this->root.'/active'))->toBeFalse();
});

test('AC3: a development release is never activated in production', function () {
    p14Release($this->root, 'dev-20261204-test');
    $this->releases->register('dev-20261204-test');
    app()->instance('env', 'production');

    try {
        expect(fn () => $this->releases->activate('dev-20261204-test'))->toThrow(LocationRefused::class, 'never activated in production');
    } finally {
        app()->instance('env', 'testing');
    }
});

test('AC3: the console command registers and activates a release, and reports a refusal', function () {
    p14Release($this->root, 'dev-20261205-test');

    $this->artisan('maps:release', ['version' => 'dev-20261205-test', '--activate' => true])->assertSuccessful();
    expect(MapRelease::query()->where('version', 'dev-20261205-test')->value('status'))->toBe('active');

    $this->artisan('maps:release', ['version' => 'dev-missing-test'])->assertFailed();
});

test('AC3: tiles are prepared off-server: the build script refuses to run on the production server', function () {
    $result = Process::env(['ALT_PRODUCTION_HOST' => '1'])->run(['bash', base_path('infra/maps/build-dev-release.sh'), '261201']);

    expect($result->exitCode())->toBe(1)->and($result->errorOutput())->toContain('never built on the production server');
});
