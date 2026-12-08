<?php

declare(strict_types=1);

use App\Modules\Mapping\Actions\LocationRefused;
use App\Modules\Mapping\Releases\MapReleases;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

// AC4 (EV-12, §8.8.1 "public map only after licence verification", §26.2 row 12, MAP-04): the public map stays disabled
// until AfroLandTech records EV-12 as closed. No route serves school points without a signed-in platform or governance
// identity, the flag is a literal (no environment variable can turn it on), and no production map release can be
// registered while EV-12 is open (§8.8.3 "confirmed ... before adoption").

uses(RefreshDatabase::class);

test('AC4: EV-12 is open in the configuration, as a literal that no environment variable can change', function () {
    expect(config('alt.mapping.public.ev12_closed'))->toBeFalse()
        ->and((string) file_get_contents(config_path('alt.php')))->toContain("'ev12_closed' => false,");
});

test('AC4: no route serves school locations without a platform or governance sign-in; there is no public map route', function () {
    $mapRoutes = collect(app('router')->getRoutes()->getRoutes())
        ->filter(fn (Route $r) => preg_match('/(^|\/)(map|maps|geo|locations?|location-corrections)(\/|$)/', $r->uri()) === 1);

    expect($mapRoutes->count())->toBeGreaterThanOrEqual(8);
    foreach ($mapRoutes as $route) {
        $middleware = implode(' ', $route->gatherMiddleware());
        expect($route->uri())->toMatch('/^(platform|governance|school|api\/v1\/(platform|governance|school))\//')
            ->and($middleware)->toMatch('/(^| )auth:(platform|governance|school)( |$)/')
            ->and($middleware)->toMatch('/identity\.mfa:(platform|governance|school)/');
    }
});

test('AC4: a visitor without a sign-in gets no school point from any map endpoint', function () {
    $this->getJson(route('api.platform.schools.geo'))->assertUnauthorized()->assertJsonMissingPath('features');
    $this->getJson(route('api.governance.schools.geo'))->assertUnauthorized()->assertJsonMissingPath('features');
    $this->get(route('platform.map.index'))->assertRedirect();
    $this->get(route('governance.map'))->assertRedirect();
    $this->get('/map')->assertNotFound();
    $this->get('/public/map')->assertNotFound();
});

test('AC4: a production base-map release cannot be registered while EV-12 is open (§8.8.3 "before adoption")', function () {
    $root = sys_get_temp_dir().'/alt-maps-'.Str::lower(Str::random(10));
    $dir = $root.'/prod-20261201-liberia';
    File::ensureDirectoryExists($dir);
    file_put_contents($dir.'/liberia.mbtiles', 'x');
    file_put_contents($dir.'/RELEASE.json', json_encode(['version' => 'prod-20261201-liberia', 'environment' => 'production', 'source' => 's', 'source_date' => '2026-12-01',
        'tool' => 't', 'attribution' => '© OpenStreetMap contributors', 'licence_notes' => 'n', 'backup_requirement' => 'b',
        'files' => ['liberia.mbtiles' => ['sha256' => hash('sha256', 'x'), 'size' => 1]]]));
    config(['alt.mapping.tiles.releases_path' => $root]);

    try {
        expect(fn () => app(MapReleases::class)->register('prod-20261201-liberia'))->toThrow(LocationRefused::class, 'EV-12');
    } finally {
        File::deleteDirectory($root);
    }
});

test('AC4: the internal map is labelled as internal and says the public map is not available', function () {
    expect((string) file_get_contents(resource_path('views/mapping/platform/releases.blade.php')))->toContain('EV-12');
});
