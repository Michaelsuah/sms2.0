<?php

declare(strict_types=1);
use Illuminate\Filesystem\Filesystem;

// Prompt 03 task 2: scripts/coverage-gate.php enforces the minimums in tests/coverage-thresholds.json.

/**
 * @param  array<string, array{int, int}>  $files  report entries: path => [statements, covered]
 * @param  list<string>  $sourceFiles  PHP files that exist in the (temporary) source tree
 */
function runCoverageGate(array $files, array $sourceFiles = []): array
{
    $dir = sys_get_temp_dir().'/coverage-gate-'.bin2hex(random_bytes(4));
    mkdir($dir);
    foreach ($sourceFiles as $sourceFile) {
        @mkdir(dirname("{$dir}/src/{$sourceFile}"), 0777, true);
        file_put_contents("{$dir}/src/{$sourceFile}", "<?php\n");
    }
    $xml = '<?xml version="1.0"?><coverage><project>';
    foreach ($files as $path => [$statements, $covered]) {
        $xml .= "<file name=\"/var/www/html/{$path}\"><metrics statements=\"{$statements}\" coveredstatements=\"{$covered}\"/></file>";
    }
    file_put_contents("{$dir}/clover.xml", $xml.'</project></coverage>');

    exec('COVERAGE_GATE_SOURCE_ROOT='.escapeshellarg("{$dir}/src").' '.PHP_BINARY.' '.escapeshellarg(dirname(__DIR__, 3).'/scripts/coverage-gate.php').' '.escapeshellarg("{$dir}/clover.xml").' 2>&1', $output, $status);
    $summary = (string) @file_get_contents("{$dir}/summary.txt");
    (new Filesystem)->deleteDirectory($dir);

    return [$status, implode("\n", $output), $summary];
}

test('the gate fails when a listed path is below its minimum', function () {
    [$status, $output] = runCoverageGate(['app/Support/Money.php' => [10, 5], 'app/Models/User.php' => [4, 4]]);

    expect($status)->toBe(1)->and($output)->toContain('app/Support    50.0% of 10 statements (minimum 60%) FAIL');
});

test('the gate passes when every listed path meets its minimum', function () {
    [$status, $output, $summary] = runCoverageGate(['app/Support/Money.php' => [10, 6], 'app/Modules/A/B.php' => [10, 9]]);

    expect($status)->toBe(0)->and($output)->toContain('Coverage gate: passed')->and($summary)->toBe($output."\n");
});

test('a path with no code is reported as not applicable, never as a percentage', function () {
    [$status, $output] = runCoverageGate(['app/Models/User.php' => [4, 1]]);

    expect($status)->toBe(0)->and($output)->toContain('app/Modules    n/a');
});

test('an empty report fails because coverage was not collected', function () {
    [$status, $output] = runCoverageGate([]);

    expect($status)->toBe(1)->and($output)->toContain('coverage was not collected');
});

test('the thresholds never drop below the Prompt 03 starting point of 60 percent', function (string $path) {
    $config = json_decode((string) file_get_contents(dirname(__DIR__, 3).'/tests/coverage-thresholds.json'), true);

    expect($config['paths'][$path] ?? null)->toBeInt()->toBeGreaterThanOrEqual(60);
})->with(['app/Support', 'app/Modules']);

test('the gate fails when PHP files exist but the report does not map them (no vacuous n/a)', function () {
    [$status, $output] = runCoverageGate(['/somewhere/else/app/Support/Money.php' => [10, 10]], ['app/Support/Money.php']);

    expect($status)->toBe(1)->and($output)->toContain('app/Support    FAIL (PHP files exist but none is in the report');
});
