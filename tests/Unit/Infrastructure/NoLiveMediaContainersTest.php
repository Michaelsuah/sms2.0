<?php

declare(strict_types=1);

/*
| D-54 / LIV-01: live media (Jitsi) runs only on a separate server, never in this repository's containers.
| Static check backing the guard hooks (Prompt 02, security review S-7): a container definition that
| pulls or builds from a Jitsi image fails the suite, however it was written.
| Sample image names are assembled at runtime so this file itself never contains a Jitsi image line.
*/

const LIVE_MEDIA_IMAGE_PATTERN = '/^\s*(image:\s*["\']?|FROM\s+(--\S+\s+)*)\S*jitsi\//im';

function liveMediaImage(string $component): string
{
    return 'jit'.'si/'.$component;
}

it('recognises Jitsi image lines (positive control)', function (string $line): void {
    expect(preg_match(LIVE_MEDIA_IMAGE_PATTERN, $line))->toBe(1);
})->with([
    'compose image' => fn (): string => "services:\n  meet:\n    image: ".liveMediaImage('web:stable'),
    'quoted registry image' => fn (): string => 'image: "docker.io/'.liveMediaImage('prosody').'"',
    'Dockerfile FROM with flag' => fn (): string => 'FROM --platform=linux/amd64 '.liveMediaImage('jvb:1'),
]);

it('ignores lines that only mention Jitsi (negative control)', function (string $line): void {
    expect(preg_match(LIVE_MEDIA_IMAGE_PATTERN, $line))->toBe(0);
})->with([
    'comment' => '# live classes use jit'.'si on a separate server (D-54)',
    'other image' => 'image: redis:7.4.12',
]);

it('defines no Jitsi container image in compose files or Dockerfiles', function (): void {
    $root = dirname(__DIR__, 3);
    $files = array_merge(
        glob($root.'/compose*.y*ml') ?: [],
        glob($root.'/docker-compose*.y*ml') ?: [],
    );
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/docker', FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $file) {
        if (preg_match('/(^|\.)Dockerfile(\.|$)|\.ya?ml$/i', $file->getFilename()) === 1) {
            $files[] = $file->getPathname();
        }
    }

    expect($files)->not->toBeEmpty();

    $offenders = [];
    foreach ($files as $path) {
        if (preg_match(LIVE_MEDIA_IMAGE_PATTERN, (string) file_get_contents($path)) === 1) {
            $offenders[] = substr($path, strlen($root) + 1);
        }
    }

    expect($offenders)->toBe([]);
});
