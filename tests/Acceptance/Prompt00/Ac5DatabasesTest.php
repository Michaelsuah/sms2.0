<?php

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

// Prompt 00 AC5, TEN-07, §9.5: one central database and separate tenant databases from the start.
// Decision D5-1 (docs/decisions/2026-11-27-prompt-05-decisions.md): since Prompt 05 the central runtime user has no
// rights on school databases (IR-01, Prompt 05 AC3), so information_schema no longer lists them for that user.
// School databases are therefore looked up through the provisioning account, which can see them. The assertion
// itself (the four databases exist) is unchanged.

test('AC5: the central database and each demo tenant database exist', function (string $database) {
    $connection = str_starts_with($database, 'alt_tenant_') ? DB::connection('provisioner') : DB::connection();
    $found = $connection->table('information_schema.schemata')->where('schema_name', $database)->exists();

    expect($found)->toBeTrue();
})->with(['alt_central', 'alt_tenant_demo1', 'alt_tenant_demo2', 'alt_tenant_demo3']);

test('AC5: the application database user cannot read outside its schemas', function () {
    DB::select('select user from mysql.user');
})->throws(QueryException::class, 'denied');
