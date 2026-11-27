<?php

declare(strict_types=1);

// AC2 (§27 Phase 0 exit, part 2; TEN-06, §33.6): all cross-tenant access tests fail as expected — requests, queues,
// cache, files. The tests themselves are the isolation group (tests/Isolation, `make isolation`), which CI runs as its
// own step; their result is stored as docs/evidence/PROMPT_05/isolation-junit.xml. This test checks the suite is real
// and covers every category: no placeholder, no skipped or todo test.

$dir = dirname(__DIR__, 2).'/Isolation';

test('AC2: the isolation suite covers requests, queues, cache, files, database accounts and cross-tenant services', function (string $file) use ($dir) {
    $source = (string) file_get_contents("{$dir}/{$file}");

    expect(preg_match_all('/^test\\(/m', $source))->toBeGreaterThanOrEqual(3)
        ->and($source)->not->toContain('->todo(')
        ->and($source)->not->toContain('->skip(')
        ->and($source)->not->toContain('markTestSkipped')
        ->and($source)->toContain('Schools::provision(');
})->with([
    'requests' => 'RequestIsolationTest.php',
    'queues' => 'QueueIsolationTest.php',
    'cache' => 'CacheIsolationTest.php',
    'files' => 'FileIsolationTest.php',
    'database accounts' => 'DatabaseAccountIsolationTest.php',
    'cross-tenant services' => 'CrossTenantServiceIsolationTest.php',
]);

test('AC2: the Prompt 03 placeholder is gone', function () use ($dir) {
    expect(file_exists("{$dir}/TenantIsolationSuiteTest.php"))->toBeFalse();
});
