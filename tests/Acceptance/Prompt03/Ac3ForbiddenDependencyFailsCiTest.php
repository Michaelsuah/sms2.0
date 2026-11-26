<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;

// Prompt 03 AC3: a pull request adding a forbidden dependency fails CI (D-06). The failing PR run on GitHub is the
// recorded evidence. This test proves the mechanism end to end: it runs the real check against a copy of the
// repository's package.json with jquery added, and requires it to fail, and requires CI to run that check.

test('AC3: the dependency policy check fails when jquery is added to package.json', function () {
    $dir = sys_get_temp_dir().'/ac3-'.bin2hex(random_bytes(4));
    mkdir("{$dir}/tests/Unit/Engineering", 0777, true);
    $manifest = json_decode((string) file_get_contents(base_path('package.json')), true, flags: JSON_THROW_ON_ERROR);
    $manifest['dependencies']['jquery'] = '^3.7.1';
    file_put_contents("{$dir}/package.json", json_encode($manifest));
    copy(base_path('package-lock.json'), "{$dir}/package-lock.json");
    copy(base_path('tests/Unit/Engineering/ForbiddenFrontendDependenciesTest.php'), "{$dir}/tests/Unit/Engineering/ForbiddenFrontendDependenciesTest.php");

    try {
        // The check resolves package.json three directories above itself, so the copy reads the modified manifest.
        $process = new Process([base_path('vendor/bin/pest'), "{$dir}/tests/Unit/Engineering/ForbiddenFrontendDependenciesTest.php", '--colors=never'], base_path());
        $process->run();

        expect($process->getExitCode())->not->toBe(0)
            ->and($process->getOutput())->toContain('package.json has no forbidden frontend dependency')
            ->and($process->getOutput())->toContain('dependencies: jquery');
    } finally {
        File::deleteDirectory($dir);
    }
});

test('AC3: CI runs the dependency policy check on every pull request', function () {
    expect((string) file_get_contents(base_path('.github/workflows/ci.yml')))
        ->toContain('Forbidden frontend dependencies (D-06)')
        ->toContain('run: make deps-policy');
});
