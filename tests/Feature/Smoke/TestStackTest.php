<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;

// Prompt 03 task 1: the test stack creates the school (tenant) test databases afresh on every run (tmpfs).

test('the tenant test databases exist, are empty and are reachable by the application user', function (string $database) {
    $tables = DB::scalar('select count(*) from information_schema.tables where table_schema = ?', [$database]);

    expect(DB::scalar('select count(*) from information_schema.schemata where schema_name = ?', [$database]))->toBe(1)
        ->and($tables)->toBe(0);

    // A real write proves the grant, not just visibility.
    DB::statement("create table `{$database}`.`grant_probe` (id int)");
    DB::statement("drop table `{$database}`.`grant_probe`");
})->with(['alt_tenant_testing_a', 'alt_tenant_testing_b']);
