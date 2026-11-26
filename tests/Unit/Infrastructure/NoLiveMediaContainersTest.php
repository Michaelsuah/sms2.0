<?php

declare(strict_types=1);

/*
| D-54 / LIV-01: live media (Jitsi) runs only on a separate server, never in this repository's containers.
| Static check backing the guard hooks (Prompt 02, security review S-7): a container definition that
| pulls or builds from a Jitsi image fails the suite, however it was written.
*/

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
        $text = (string) file_get_contents($path);
        if (preg_match('/^\s*(image:\s*["\']?|FROM\s+(--\S+\s+)*)\S*jitsi\//im', $text) === 1) {
            $offenders[] = substr($path, strlen($root) + 1);
        }
    }

    expect($offenders)->toBe([]);
});
