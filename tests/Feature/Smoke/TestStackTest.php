<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

// Prompt 03 task 1: the test stack creates the school (tenant) test databases afresh on every run (tmpfs).
// Prompt 05 (IR-01, ADR 0008): the central runtime user has no rights on them; the provisioning account does.

test('the tenant test databases exist and are empty for the provisioning account', function (string $database) {
    $provisioner = DB::connection('provisioner');

    expect($provisioner->scalar('select count(*) from information_schema.schemata where schema_name = ?', [$database]))->toBe(1)
        ->and($provisioner->scalar('select count(*) from information_schema.tables where table_schema = ?', [$database]))->toBe(0);
})->with(['alt_tenant_testing_a', 'alt_tenant_testing_b']);

test('the central runtime user cannot create a table in a tenant test database', function (string $database) {
    expect(fn () => DB::statement("create table `{$database}`.`grant_probe` (id int)"))
        ->toThrow(QueryException::class, 'denied');
})->with(['alt_tenant_testing_a', 'alt_tenant_testing_b']);
