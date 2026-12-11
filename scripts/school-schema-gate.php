<?php

declare(strict_types=1);
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

/*
 * Quality gate for P17-F6 (Prompt 18): after the Pest run, count the school databases still on the test MySQL server.
 * Every test drops the schools it provisioned (tests/Support/DropsProvisionedSchools.php); a leak would fill the test
 * tmpfs again, so the gate fails when more than the allowed number remain. Read-only: it never drops anything.
 *
 *   php scripts/school-schema-gate.php [max-leftover]      (default 25; test stack only)
 */

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! $app->environment('testing') || ! str_starts_with((string) config('database.connections.mysql.database'), 'alt_central_testing')) {
    fwrite(STDERR, "school-schema-gate: refused, this is not the test stack.\n");
    exit(2);
}

$max = (int) ($argv[1] ?? 25);
$prefix = (string) config('alt.tenancy.database_prefix');
$rows = DB::connection('provisioner')->table('information_schema.SCHEMATA')
    ->where('SCHEMA_NAME', 'like', str_replace('_', '\\_', $prefix).'%')
    // The fixture and demo databases come from docker/mysql/*.sql at server start, not from a test.
    ->where('SCHEMA_NAME', 'not like', str_replace('_', '\\_', $prefix).'testing%')
    ->where('SCHEMA_NAME', 'not like', str_replace('_', '\\_', $prefix).'demo%')
    ->pluck('SCHEMA_NAME');

$count = $rows->count();
echo "school-schema-gate: {$count} provisioned school database(s) left after the run (allowed {$max}).\n";

exit($count > $max ? 1 : 0);
