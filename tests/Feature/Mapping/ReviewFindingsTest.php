<?php

declare(strict_types=1);

use App\Modules\Identity\Models\CentralUser;
use App\Modules\Mapping\Actions\LocationInput;
use App\Modules\Mapping\Actions\LocationRefused;
use App\Modules\Mapping\Actions\SchoolLocations;
use App\Modules\Mapping\Geo\GeoCache;
use App\Modules\Mapping\Geo\GeoFilters;
use App\Modules\Mapping\Geo\PlatformSchoolGeo;
use App\Modules\Mapping\Models\CaptureMethod;
use App\Modules\Mapping\Models\LocationStatus;
use App\Modules\Mapping\Models\MapRelease;
use App\Modules\Mapping\Releases\MapReleases;
use App\Support\Audit\AuditEvent;
use App\Support\Files\FileObject;
use App\Support\Files\FileStore;
use App\Support\Files\PhotoSanitizer;
use App\Support\Files\UnreadablePhoto;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\Fixtures\Identity\Identities;
use Tests\Fixtures\Mapping\Maps;
use Tests\Fixtures\Onboarding\Onboarding;

// Prompt 14 independent review findings (code-reviewer, security-engineer, chief-architect): each fix has a regression
// test here. MAP-01 (§8.8.2, Table 13, D-60), MAP-02 (§8.8.3, D-62), EV-13 (§26.2).

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->district = Onboarding::district('Montserrado', 'Greater Monrovia');
    $this->locations = app(SchoolLocations::class);
});

test('withdrawing or expiring the only capture of a school with no verified location shows it as "No location", not as waiting', function () {
    $names = fn (string $status) => app(PlatformSchoolGeo::class, ['on' => CarbonImmutable::now('UTC')])
        ->rows(new GeoFilters(verification: $status), false)->pluck('name')->all();
    $withdrawn = Maps::school($this->district, 'Paynesville Community School', verify: false);
    $capture = Maps::pending($withdrawn['profile']);
    $maker = CentralUser::query()->findOrFail($capture->captured_by);
    $this->locations->withdraw($maker, $capture, 'Captured for the wrong campus');

    expect($withdrawn['profile']->refresh()->latitude)->toBeNull()
        ->and($names('none'))->toContain('Paynesville Community School')
        ->and($names('pending'))->not->toContain('Paynesville Community School');

    $expired = Maps::school($this->district, 'Bensonville Junior High', verify: false);
    expect($names('pending'))->toContain('Bensonville Junior High');
    $this->travel((int) config('alt.mapping.verification_ttl_days') + 1)->days();
    $this->artisan('mapping:expire')->assertSuccessful();

    expect($expired['profile']->refresh()->latitude)->toBeNull()
        ->and($names('none'))->toContain('Bensonville Junior High')->and($names('pending'))->toBe([]);
});

test('a decision on a stale copy of a capture that was already decided is refused under the lock', function () {
    $school = Maps::school($this->district, 'Brewerville Public School');
    $stale = $this->locations->capture(Maps::staff(['onboarding.manage']), $school['profile'], new LocationInput('6.41', '-10.79', CaptureMethod::Pin));
    $this->locations->reject(Maps::staff(['location.verify']), $stale->replicate()->setRawAttributes($stale->getAttributes(), true), 'Pin on the market, not the school');

    expect($stale->status)->toBe(LocationStatus::Pending)
        ->and(fn () => $this->locations->verify(Maps::staff(['location.verify']), $stale, 'Looks right to me'))->toThrow(LocationRefused::class)
        ->and($school['profile']->refresh()->latitude)->toBe('6.995600')->and($stale->refresh()->status)->toBe(LocationStatus::Rejected);
});

test('the map cache version moves only after the central transaction commits, never on rollback', function () {
    $version = fn () => (int) Cache::get('mapping:geo:version', 0);
    $before = $version();

    DB::connection('central')->beginTransaction();
    app(GeoCache::class)->bump();
    expect($version())->toBe($before);
    DB::connection('central')->rollBack();
    expect($version())->toBe($before);

    DB::connection('central')->transaction(fn () => app(GeoCache::class)->bump());
    expect($version())->toBe($before + 1);
});

test('EV-13: the boundary check is a literal false in the configuration; no environment variable turns it on', function () {
    $config = (string) file_get_contents(config_path('alt.php'));

    expect(config('alt.mapping.boundary.authoritative'))->toBeFalse()
        ->and($config)->toContain("'authoritative' => false,")->not->toContain('ALT_MAP_BOUNDARY_AUTHORITATIVE');
});

describe('releases', function () {
    beforeEach(function () {
        $this->root = sys_get_temp_dir().'/alt-maps-rf-'.Str::lower(Str::random(10));
        File::ensureDirectoryExists($this->root);
        config(['alt.mapping.tiles.releases_path' => $this->root]);
        $this->releases = app(MapReleases::class);
    });

    afterEach(function () {
        File::deleteDirectory($this->root);
    });

    /** @param array<string, string> $files */
    $write = function (string $root, string $version, array $files = ['config.json' => '{}', 'liberia.mbtiles' => 'tiles']): string {
        $dir = $root.'/'.$version;
        File::ensureDirectoryExists($dir);
        $listed = [];
        foreach ($files as $name => $bytes) {
            File::ensureDirectoryExists(dirname($dir.'/'.$name));
            file_put_contents($dir.'/'.$name, $bytes);
            $listed[$name] = ['sha256' => hash('sha256', $bytes), 'size' => strlen($bytes)];
        }
        file_put_contents($dir.'/RELEASE.json', json_encode([
            'version' => $version, 'environment' => 'development', 'source' => 'Fictional test extract', 'source_date' => '2026-12-01',
            'tool' => 'test', 'attribution' => '© OpenStreetMap contributors', 'licence_notes' => 'Test data only',
            'backup_requirement' => 'Rebuildable', 'files' => $listed,
        ], JSON_UNESCAPED_SLASHES));

        return $dir;
    };

    test('a release holding a link to a file is refused', function () use ($write) {
        $dir = $write($this->root, 'dev-link-file');
        file_put_contents($this->root.'/outside.txt', 'secret');
        symlink($this->root.'/outside.txt', $dir.'/extra.txt');

        expect(fn () => $this->releases->register('dev-link-file'))->toThrow(LocationRefused::class, 'link');
    });

    test('a release holding a linked directory is refused, so unlisted files cannot hide behind it', function () use ($write) {
        $dir = $write($this->root, 'dev-link-dir');
        File::ensureDirectoryExists($this->root.'/elsewhere');
        file_put_contents($this->root.'/elsewhere/unlisted.pbf', 'x');
        symlink($this->root.'/elsewhere', $dir.'/fonts');

        expect(fn () => $this->releases->register('dev-link-dir'))->toThrow(LocationRefused::class, 'link');
    });

    test('a listed file that is a link is refused even when its checksum matches', function () use ($write) {
        $dir = $write($this->root, 'dev-listed-link');
        rename($dir.'/liberia.mbtiles', $this->root.'/real.mbtiles');
        symlink($this->root.'/real.mbtiles', $dir.'/liberia.mbtiles');

        expect(fn () => $this->releases->verify('dev-listed-link'))->toThrow(LocationRefused::class);
    });

    test('manifest paths with empty, dot or backslash segments are refused', function (string $path) use ($write) {
        $dir = $write($this->root, 'dev-bad-path');
        $manifest = json_decode((string) file_get_contents($dir.'/RELEASE.json'), true);
        $manifest['files'][$path] = ['sha256' => hash('sha256', ''), 'size' => 0];
        file_put_contents($dir.'/RELEASE.json', json_encode($manifest, JSON_UNESCAPED_SLASHES));

        expect(fn () => $this->releases->verify('dev-bad-path'))->toThrow(LocationRefused::class, 'bad path');
    })->with(['fonts//a.pbf', './config.json', 'fonts/../config.json', 'fonts\\a.pbf', '/etc/passwd']);

    test('activation switches storage/maps/active to the new release in one step and leaves no temporary link', function () use ($write) {
        $write($this->root, 'dev-one');
        $write($this->root, 'dev-two');
        $this->releases->register('dev-one');
        $this->releases->register('dev-two');

        $this->releases->activate('dev-one');
        expect(readlink($this->root.'/active'))->toBe('dev-one');
        $this->releases->activate('dev-two');

        expect(readlink($this->root.'/active'))->toBe('dev-two')
            ->and(glob($this->root.'/.active-*'))->toBe([])
            ->and(MapRelease::query()->where('version', 'dev-two')->value('status'))->toBe('active')
            ->and(MapRelease::query()->where('version', 'dev-one')->value('status'))->toBe('retired');
    });

    test('if the link cannot be switched, the registry is not changed', function () use ($write) {
        $write($this->root, 'dev-three');
        $this->releases->register('dev-three');
        File::ensureDirectoryExists($this->root.'/active'); // a real directory where the link belongs

        expect(fn () => $this->releases->activate('dev-three'))->toThrow(LocationRefused::class)
            ->and(MapRelease::query()->where('version', 'dev-three')->value('status'))->toBe('registered');
    });
});

test('the tile proxy denies by default, drops a forged X-Forwarded-Host, never allows shared caching and keeps the security headers', function () {
    $conf = (string) file_get_contents(base_path('docker/nginx/locations/tiles.conf'));

    expect($conf)->toContain('location /tiles/ { return 404; }')
        ->toContain('proxy_set_header X-Forwarded-Host "";')
        ->toContain('add_header Cache-Control "private, max-age=3600" always;')->not->toContain('"public')
        ->toContain('add_header X-Frame-Options SAMEORIGIN always;')
        ->toContain('add_header Referrer-Policy strict-origin-when-cross-origin always;');
});

test('the tile server front page and viewers are off in the release configuration and the test fixture', function () {
    $config = json_decode((string) file_get_contents(base_path('infra/maps/config.json')), true);

    expect($config['options']['frontPage'])->toBeFalse()
        ->and((string) file_get_contents(base_path('infra/maps/make-fixture-release.py')))->toContain('"frontPage": False');
});

/** A real JPEG with an EXIF segment (APP1) carrying a fake device name, inserted after SOI. */
function p14JpegWithExif(): string
{
    $image = imagecreatetruecolor(8, 8);
    ob_start();
    imagejpeg($image);
    $jpeg = (string) ob_get_clean();
    $exif = "Exif\0\0".'FAKE-PHONE-MODEL-1234';

    return substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2);
}

test('a correction photo is stored without its metadata, and only a verifier sees it (audited)', function () {
    $school = Maps::school($this->district, 'Kakata Central High');
    $admin = Identities::schoolUser($school['tenant'], [], ['school_administrator' => null]);
    $capture = Identities::in($school['tenant'], fn () => $this->locations->proposeCorrection(
        $admin, new LocationInput('6.53', '-10.35', CaptureMethod::Device, '8.0'), 'The gate moved to the main road', p14JpegWithExif(), 'jpg'));
    $stored = app(FileStore::class)->contents(FileObject::query()->findOrFail($capture->photo_file_id));

    expect($stored)->not->toContain('Exif')->not->toContain('FAKE-PHONE-MODEL')->and(imagecreatefromstring($stored))->toBeInstanceOf(GdImage::class);

    Identities::fullySignedIn(Maps::staff(['map.view']));
    $this->get(route('platform.map.location.photo', $capture->id))->assertForbidden();

    Identities::fullySignedIn(Maps::staff(['location.verify']));
    $this->get(route('platform.map.location.photo', $capture->id))->assertOk()
        ->assertHeader('Content-Type', 'image/jpeg')->assertHeader('Cache-Control', 'no-store, private')->assertHeader('X-Content-Type-Options', 'nosniff');
    $this->get(route('platform.map.location.photo', (string) Str::ulid()))->assertNotFound();

    expect(AuditEvent::query()->where('action', 'mapping.location.photo_viewed')->count())->toBe(1);
});

test('WebP photos lose their EXIF and XMP chunks and the matching VP8X flags; broken files are refused', function () {
    $chunk = fn (string $id, string $data) => $id.pack('V', strlen($data)).$data.(strlen($data) % 2 ? "\0" : '');
    $body = $chunk('VP8X', chr(0x08 | 0x04 | 0x10)."\0\0\0".str_repeat("\0", 6)).$chunk('VP8L', 'pixel').$chunk('EXIF', 'GPS-6.53,-10.35').$chunk('XMP ', '<x:xmpmeta/>');
    $webp = 'RIFF'.pack('V', 4 + strlen($body)).'WEBP'.$body;

    $clean = app(PhotoSanitizer::class)->clean($webp, 'webp');

    expect($clean)->not->toContain('EXIF')->not->toContain('GPS-')->not->toContain('xmpmeta')->toContain('VP8L')
        ->and(ord($clean[20]) & 0x0C)->toBe(0)->and(ord($clean[20]) & 0x10)->toBe(0x10)
        ->and(unpack('V', substr($clean, 4, 4))[1])->toBe(strlen($clean) - 8)
        ->and(fn () => app(PhotoSanitizer::class)->clean('RIFF1234WEBPVP8X', 'webp'))->toThrow(UnreadablePhoto::class)
        ->and(fn () => app(PhotoSanitizer::class)->clean('not a jpeg', 'jpg'))->toThrow(UnreadablePhoto::class);
});
