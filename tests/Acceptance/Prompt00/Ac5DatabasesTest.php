<?php

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

// Prompt 00 AC5, TEN-07, §9.5: one central database and separate tenant databases from the start.

test('AC5: the central database and each demo tenant database exist', function (string $database) {
    $found = DB::table('information_schema.schemata')->where('schema_name', $database)->exists();

    expect($found)->toBeTrue();
})->with(['alt_central', 'alt_tenant_demo1', 'alt_tenant_demo2', 'alt_tenant_demo3']);

test('AC5: the application database user cannot read outside its schemas', function () {
    DB::select('select user from mysql.user');
})->throws(QueryException::class, 'denied');
