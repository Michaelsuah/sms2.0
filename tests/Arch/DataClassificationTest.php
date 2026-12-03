<?php

declare(strict_types=1);

// OFF-04 (§9.10.4, Prompt 13 task 7): every table of a school database is classified before any deletion can run.
// A module that adds a tenant table without adding it to config/data_classification.php fails here.

function tenantMigrationTables(string $dir): array
{
    $tables = [];
    foreach (glob($dir.'/*.php') as $file) {
        $source = (string) file_get_contents($file);
        preg_match_all("/Schema::(?:connection\\([^)]*\\)->)?create\\(\\s*'([a-z0-9_]+)'/", $source, $m);
        $tables = [...$tables, ...$m[1]];
        // Prompt 04 table helpers create their table by class (AuditEventsTable, IdempotencyTable, FileObjectsTable).
        foreach (['AuditEventsTable' => 'audit_events', 'IdempotencyTable' => 'idempotency_keys', 'FileObjectsTable' => 'file_objects'] as $helper => $table) {
            if (preg_match('/\b'.$helper.'::create\(/', $source) === 1) {
                $tables[] = $table;
            }
        }
    }

    return array_values(array_unique($tables));
}

function classifiedTables(array $registry): array
{
    return array_values(array_map(fn (string $k) => substr($k, 6), array_filter(array_keys($registry), fn (string $k) => str_starts_with($k, 'table:'))));
}

test('every table created by a tenant migration is classified (an unclassified table fails)', function () {
    $root = dirname(__DIR__, 2);
    $tables = tenantMigrationTables($root.'/database/migrations/tenant');
    $classified = classifiedTables(require $root.'/config/data_classification.php');

    // Positive control: the scan finds the known tables, so an empty scan cannot pass.
    expect($tables)->toContain('users', 'audit_events', 'file_objects', 'student_id_sequences')
        ->and(array_values(array_diff($tables, $classified)))->toBe([]);
});

test('the check really fails for an unclassified table (negative control)', function () {
    $dir = sys_get_temp_dir().'/alt-classification-'.bin2hex(random_bytes(4));
    mkdir($dir);
    file_put_contents($dir.'/2099_01_01_000000_create_new_module_table.php', "<?php Schema::create('homework_submissions', fn () => null);");

    try {
        $missing = array_diff(tenantMigrationTables($dir), classifiedTables(require dirname(__DIR__, 2).'/config/data_classification.php'));
        expect(array_values($missing))->toBe(['homework_submissions']);
    } finally {
        array_map('unlink', glob($dir.'/*.php'));
        rmdir($dir);
    }
});

test('the registry names no table that no tenant migration creates (except the migration repository)', function () {
    $root = dirname(__DIR__, 2);
    $stale = array_diff(classifiedTables(require $root.'/config/data_classification.php'), [...tenantMigrationTables($root.'/database/migrations/tenant'), 'migrations']);

    expect(array_values($stale))->toBe([]);
});

test('every entry has a valid category, a module and a description', function () {
    foreach (require dirname(__DIR__, 2).'/config/data_classification.php' as $key => $entry) {
        expect($key)->toMatch('/^(table|files|backups):[a-z0-9_]+$/')
            ->and($entry['category'])->toBeIn([1, 2, 3])
            ->and($entry['module'])->toBeString()->not->toBe('')
            ->and($entry['description'])->toBeString()->not->toBe('');
        // Category 3 is backups only; a live table or file class is never "a backup copy".
        expect($entry['category'] === 3)->toBe(str_starts_with($key, 'backups:'));
    }
});

test('Q-134: every Category 1 entry states whether its legal retention is verified; only verified ones are purged', function () {
    foreach (require dirname(__DIR__, 2).'/config/data_classification.php' as $key => $entry) {
        if ($entry['category'] === 1) {
            expect($entry)->toHaveKey('retention_verified')->and($entry['retention_verified'])->toBeBool("{$key} must declare retention_verified");
        } else {
            expect($entry)->not->toHaveKey('retention_verified');
        }
    }
});
