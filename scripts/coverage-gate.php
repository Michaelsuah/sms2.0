<?php

declare(strict_types=1);

/*
 * Coverage gate (Prompt 03 task 2). Reads a Clover report and tests/coverage-thresholds.json, and fails when the
 * statement coverage of any listed path is below its minimum. A path that has no executable code yet is reported
 * as "not applicable" (never as a percentage, never as passed coverage). A path that HAS PHP files on disk but none
 * of them in the report fails: the report paths do not map, so the gate would otherwise pass vacuously (code
 * review S-2). Writes a summary next to the report. COVERAGE_GATE_SOURCE_ROOT overrides the source tree (tests).
 *
 *   php scripts/coverage-gate.php docs/evidence/latest/coverage/clover.xml
 */

$root = dirname(__DIR__);
$cloverPath = $argv[1] ?? 'docs/evidence/latest/coverage/clover.xml';
$config = json_decode((string) file_get_contents("{$root}/tests/coverage-thresholds.json"), true, flags: JSON_THROW_ON_ERROR);

if (! is_file($cloverPath)) {
    fwrite(STDERR, "Coverage gate: no Clover report at {$cloverPath}. Run the suite with coverage first.\n");
    exit(1);
}

$clover = simplexml_load_file($cloverPath);
if ($clover === false) {
    fwrite(STDERR, "Coverage gate: {$cloverPath} is not valid XML.\n");
    exit(1);
}

$sourceRoot = getenv('COVERAGE_GATE_SOURCE_ROOT') ?: $root;
$totals = [];
$mapped = [];
$overall = ['statements' => 0, 'covered' => 0];

foreach ($clover->xpath('//file') ?: [] as $file) {
    $path = (string) $file['name'];
    $relative = str_starts_with($path, $root.'/') ? substr($path, strlen($root) + 1) : preg_replace('#^/var/www/html/#', '', $path);
    $statements = (int) $file->metrics['statements'];
    $covered = (int) $file->metrics['coveredstatements'];
    $overall['statements'] += $statements;
    $overall['covered'] += $covered;

    foreach (array_keys($config['paths']) as $prefix) {
        if (str_starts_with($relative, rtrim($prefix, '/').'/')) {
            $totals[$prefix]['statements'] = ($totals[$prefix]['statements'] ?? 0) + $statements;
            $totals[$prefix]['covered'] = ($totals[$prefix]['covered'] ?? 0) + $covered;
            $mapped[$prefix] = true;
        }
    }
}

$percent = fn (int $covered, int $statements): string => number_format(100 * $covered / $statements, 1).'%';
$lines = ["Coverage gate (phase {$config['phase']} thresholds, statement coverage)"];
$failed = false;

foreach ($config['paths'] as $prefix => $minimum) {
    $statements = $totals[$prefix]['statements'] ?? 0;
    $covered = $totals[$prefix]['covered'] ?? 0;

    $phpFilesOnDisk = is_dir("{$sourceRoot}/{$prefix}")
        && iterator_count(new RegexIterator(new RecursiveIteratorIterator(new RecursiveDirectoryIterator("{$sourceRoot}/{$prefix}", FilesystemIterator::SKIP_DOTS)), '/\.php$/')) > 0;

    if ($phpFilesOnDisk && ! isset($mapped[$prefix])) {
        $failed = true;
        $lines[] = sprintf('  %-14s FAIL (PHP files exist but none is in the report: report paths do not map to this folder)', $prefix);

        continue;
    }

    if ($statements === 0) {
        $lines[] = sprintf('  %-14s n/a  (no executable code yet; minimum %d%% applies once code exists)', $prefix, $minimum);

        continue;
    }

    $ok = 100 * $covered / $statements >= $minimum;
    $failed = $failed || ! $ok;
    $lines[] = sprintf('  %-14s %s of %d statements (minimum %d%%) %s', $prefix, $percent($covered, $statements), $statements, $minimum, $ok ? 'PASS' : 'FAIL');
}

// app/ always has code, so an empty report means coverage was not collected (no driver): that is a failure.
$failed = $failed || $overall['statements'] === 0;
$lines[] = $overall['statements'] === 0
    ? '  all of app/    no statements measured: coverage was not collected (FAIL)'
    : sprintf('  all of app/    %s of %d statements (informational)', $percent($overall['covered'], $overall['statements']), $overall['statements']);
$lines[] = $failed ? 'Coverage gate: FAILED' : 'Coverage gate: passed';

$summary = implode("\n", $lines)."\n";
file_put_contents(dirname($cloverPath).'/summary.txt', $summary);
echo $summary;
exit($failed ? 1 : 0);
