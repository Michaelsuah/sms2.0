<?php

declare(strict_types=1);

/*
 * Child process of the Prompt 10 concurrency acceptance test (§33.6, AC1). Boots the application against the test
 * database given in the environment, waits for the shared start moment (so the processes overlap), then creates one
 * school or district through the real RegistryService and prints the generated code.
 *
 *   php tests/Fixtures/Registry/create-records.php <school|district> <parent id> <name> <start unix ms>
 *
 * Only used by tests/Acceptance/Prompt10/Ac1ConcurrencyTest.php, with APP_ENV=testing.
 */

use App\Modules\Registry\Actions\RegistryActor;
use App\Modules\Registry\Actions\RegistryService;
use Illuminate\Contracts\Console\Kernel;

[$script, $kind, $parentId, $name, $startAt] = $argv + [null, null, null, null, null];

if (getenv('APP_ENV') !== 'testing' || ! str_starts_with((string) getenv('DB_DATABASE'), 'alt_central_testing')) {
    fwrite(STDERR, "Refused: testing database only.\n");
    exit(2);
}

require __DIR__.'/../../../vendor/autoload.php';
$app = require __DIR__.'/../../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

// Checked again after boot (security review S10-7): a cached configuration would ignore the environment variables.
if (! $app->environment('testing') || ! str_starts_with((string) $app->make('db')->connection('central')->getDatabaseName(), 'alt_central_testing')) {
    fwrite(STDERR, "Refused: testing database only.\n");
    exit(2);
}

$wait = (int) $startAt - (int) floor(microtime(true) * 1000);
if ($wait > 0) {
    usleep($wait * 1000);
}

$service = $app->make(RegistryService::class);
$actor = RegistryActor::console('prompt10-concurrency-test');
$result = $kind === 'district'
    ? $service->registerDistrict($actor, (string) $parentId, (string) $name)
    : $service->registerSchool($actor, (string) $parentId, (string) $name);

echo $result->record->code;
