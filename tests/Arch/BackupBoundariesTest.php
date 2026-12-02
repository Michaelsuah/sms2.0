<?php

declare(strict_types=1);

// Prompt 11 (ADR 0014, ADR 0015): boundaries of the backup and monitoring code.
// - Only RestoreVerifier may use the restore_verification connection (rights on alt_restore_* only).
// - The application never runs dump or restore tools itself: those belong to the backup agent (infra/backup), which
//   has the database rights for them; the web/queue user alt_app has none.
// - Nothing in the Backup or Monitoring modules is reachable over HTTP (no public monitoring endpoints, no manual
//   export before Prompt 13).

function p11PhpFiles(string $dir): array
{
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));

    return array_values(array_filter(array_map(fn ($f) => $f->getPathname(), iterator_to_array($it)), fn ($p) => str_ends_with($p, '.php')));
}

test('only RestoreVerifier uses the restore_verification connection', function () {
    $root = dirname(__DIR__, 2);
    $users = [];
    foreach ([...p11PhpFiles($root.'/app'), ...p11PhpFiles($root.'/routes'), ...p11PhpFiles($root.'/database')] as $file) {
        if (str_contains((string) file_get_contents($file), 'restore_verification')) {
            $users[] = str_replace($root.'/', '', $file);
        }
    }

    expect($users)->toBe(['app/Modules/Backup/Restore/RestoreVerifier.php']);
});

test('the application never invokes mysqldump, mysqlbinlog or restic', function () {
    $root = dirname(__DIR__, 2);
    $hits = [];
    foreach (p11PhpFiles($root.'/app') as $file) {
        if (preg_match('/(Process|exec|shell_exec|system|passthru|proc_open|popen)\b[^;]*(mysqldump|mysqlbinlog|restic)/i', (string) file_get_contents($file)) === 1) {
            $hits[] = $file;
        }
    }

    expect($hits)->toBe([]);
});

test('the Backup and Monitoring modules register no routes, controllers or Livewire components', function () {
    $root = dirname(__DIR__, 2);
    $files = [...p11PhpFiles($root.'/app/Modules/Backup'), ...p11PhpFiles($root.'/app/Modules/Monitoring')];

    foreach ($files as $file) {
        $code = (string) file_get_contents($file);
        expect($code)->not->toContain('Route::')
            ->and($code)->not->toContain('Livewire\\Component')
            ->and($code)->not->toContain('loadRoutesFrom');
    }
    expect($files)->not->toBe([]);
});
