<?php

declare(strict_types=1);

/*
 * Child process of the Prompt 16 concurrency acceptance test (§33.6, LID-01, LID-03; Prompt 16 AC1/AC2). Boots the
 * application against the scratch test databases given in the environment, waits for the shared start moment (so the
 * processes overlap), then registers ONE new learner at the given school through the real Registration service
 * (central match → central reservation → school transaction issuing the Student ID → central activation) and prints
 * "<learner id> <student id>".
 *
 *   php tests/Fixtures/Students/register-learner.php <tenant id> <registrar id> <index> <start unix ms>
 *
 * Only used by tests/Acceptance/Prompt16/Ac2ConcurrencyTest.php, with APP_ENV=testing.
 */

use App\Modules\Identity\Models\SchoolUser;
use App\Modules\Students\Actions\Registration;
use App\Modules\Students\Actions\RegistrationInput;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Support\ResolutionPurpose;
use App\Modules\Tenancy\Support\TenantDatabaseResolver;
use Illuminate\Contracts\Console\Kernel;

[$script, $tenantId, $registrarId, $index, $startAt] = $argv + [null, null, null, null, null];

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

$tenant = Tenant::query()->findOrFail((string) $tenantId);
$n = (int) $index;
// Fictitious, distinct learners: different names and birth dates, so no two are possible matches of each other.
$input = RegistrationInput::fromArray([
    'first_name' => 'Parallel'.chr(65 + intdiv($n, 26) % 26).chr(65 + $n % 26), 'last_name' => 'Learner'.sprintf('%03d', $n),
    'date_of_birth' => sprintf('2012-%02d-%02d', 1 + $n % 12, 1 + $n % 28), 'sex' => $n % 2 === 0 ? 'female' : 'male', 'admitted_on' => '2026-09-01',
]);

$wait = (int) $startAt - (int) floor(microtime(true) * 1000);
if ($wait > 0) {
    usleep($wait * 1000);
}

// Any failure must fail the test: Laravel's console handler renders an uncaught exception but can still end the
// process with status 0, so the error is caught here and the exit status set explicitly.
try {
    $student = $app->make(TenantDatabaseResolver::class)->run($tenant, ResolutionPurpose::Job, function () use ($app, $registrarId, $input) {
        $registrar = SchoolUser::query()->findOrFail((string) $registrarId);
        $registration = $app->make(Registration::class);
        $check = $registration->check($registrar, $input);

        return $registration->register($registrar, $input, $check->requestId, null);
    });
} catch (Throwable $e) {
    fwrite(STDERR, get_class($e).': '.$e->getMessage()."\n");
    exit(1);
}

echo $student->learner_id.' '.$student->student_id;
