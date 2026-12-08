<?php

declare(strict_types=1);

use Symfony\Component\Yaml\Yaml;

// AC2 (MAP-05, §8.8.3, §8.8.5 "no tenant database or sensitive record is reachable through the tile service", §18.8,
// §19.2.2): the tile container is isolated and limited. These checks read the Compose and Nginx configuration the stack
// runs with; tests/infra/tiles.sh proves the same properties on the running container (no route to MySQL or Redis,
// read-only file systems, health, GET-only proxy) and measures its resources; Trivy scans the configuration (make scan).

beforeEach(function () {
    $this->compose = Yaml::parseFile(base_path('compose.yaml'));
    $this->tiles = $this->compose['services']['tiles'];
});

// D14-5 (AfroLandTech, 3 December 2026): the container runs our own image, built FROM the upstream image pinned by
// version and digest, with its HIGH/CRITICAL findings removed so that it passes the Trivy gate. The pin is checked on
// the Dockerfile's only FROM line with the same strictness as before; Compose must build that Dockerfile.
test('AC2: the tile server image is pinned by version and digest', function () {
    $dockerfile = (string) file_get_contents(base_path('docker/tiles/Dockerfile'));
    preg_match_all('/^FROM\s+(\S+)/m', $dockerfile, $from);

    expect($from[1])->toHaveCount(1)
        ->and($from[1][0])->toMatch('/^maptiler\/tileserver-gl-light:v\d+\.\d+\.\d+@sha256:[0-9a-f]{64}$/')
        ->and($this->tiles['build'])->toBe(['context' => 'docker/tiles'])
        ->and($this->tiles['image'])->toBe('sms20-tiles:dev');
});

test('AC2: the tile image keeps the non-root user and removes the package managers that are not used at runtime', function () {
    $dockerfile = (string) file_get_contents(base_path('docker/tiles/Dockerfile'));
    preg_match_all('/^USER\s+(\S+)/m', $dockerfile, $users);

    expect(end($users[1]))->toBe('node')
        ->and($dockerfile)->toContain('/usr/lib/node_modules/npm')->toContain('/usr/lib/node_modules/corepack')
        ->toContain('"$app/tar"')->not->toContain('ENTRYPOINT')->not->toContain('CMD');
});

test('AC2: the tile container joins only the internal tile network, which holds nothing but the tile server and Nginx', function () {
    expect($this->tiles['networks'])->toBe(['tiles'])
        ->and($this->compose['networks']['tiles']['internal'])->toBeTrue()
        ->and($this->tiles)->not->toHaveKey('ports')->not->toHaveKey('expose');

    $members = collect($this->compose['services'])->filter(fn ($s) => in_array('tiles', (array) ($s['networks'] ?? []), true) || array_key_exists('tiles', (array) ($s['networks'] ?? [])))->keys()->sort()->values()->all();
    expect($members)->toBe(['tiles', 'web']);

    foreach (['mysql', 'redis', 'app', 'queue', 'scheduler'] as $service) {
        if (isset($this->compose['services'][$service])) {
            expect((array) ($this->compose['services'][$service]['networks'] ?? []))->not->toContain('tiles');
        }
    }
});

test('AC2: no secrets, no database settings, no Docker socket; only the active release, read-only', function () {
    expect($this->tiles)->not->toHaveKey('secrets')->not->toHaveKey('env_file')->not->toHaveKey('environment')
        ->and($this->tiles['volumes'])->toBe(['./storage/maps/active:/data:ro'])
        ->and(json_encode($this->tiles))->not->toContain('docker.sock')->not->toContain('DB_')->not->toContain('mysql');
});

test('AC2: unprivileged, read-only root file system, no capabilities, no privilege escalation', function () {
    expect($this->tiles['user'])->toMatch('/^[1-9]\d*:[1-9]\d*$/')
        ->and($this->tiles['read_only'])->toBeTrue()
        ->and($this->tiles['cap_drop'])->toBe(['ALL'])
        ->and($this->tiles['security_opt'])->toContain('no-new-privileges:true')
        ->and($this->tiles)->not->toHaveKey('privileged')->not->toHaveKey('cap_add');
});

test('AC2: CPU, memory and process limits, a health check, log rotation and a restart policy', function () {
    $limits = $this->tiles['deploy']['resources']['limits'];

    expect($limits['cpus'])->toBe('0.5')->and($limits['memory'])->toBe('512M')->and($limits['pids'])->toBe(128)
        ->and($this->tiles['healthcheck']['test'])->toContain('CMD')
        ->and($this->tiles['logging']['options'])->toBe(['max-size' => '10m', 'max-file' => '3'])
        ->and($this->tiles['restart'])->toBe('unless-stopped');
});

test('AC2: browsers reach the tile server only through Nginx, read-only (GET and HEAD)', function () {
    $location = (string) file_get_contents(base_path('docker/nginx/locations/tiles.conf'));

    expect($location)->toContain('location /tiles/ {')->toContain('limit_except GET HEAD { deny all; }')
        ->toContain('proxy_pass http://$tiles_upstream;')->toContain('X-Content-Type-Options nosniff')
        ->and(file_exists(base_path('docker/nginx/locations/tiles.conf.disabled')))->toBeFalse();
});

test('AC2: the tile server serves only our style and data: no remote icons, no inline images, no other styles', function () {
    $config = json_decode((string) file_get_contents(base_path('infra/maps/config.json')), true);

    expect($config['options']['serveAllStyles'])->toBeFalse()->and($config['options']['serveAllFonts'])->toBeFalse()
        ->and($config['options']['allowRemoteMarkerIcons'])->toBeFalse()->and($config['options']['allowInlineMarkerImages'])->toBeFalse()
        ->and(array_keys($config['styles']))->toBe(['alt-base'])->and($config['styles']['alt-base']['serve_rendered'])->toBeFalse();
});
