<?php

declare(strict_types=1);

/*
 * Child process of the Prompt 18 concurrency acceptance test (§12.5 send-time reservation, §33.6; SMS-02, AC3). Boots
 * the application against the scratch test databases given in the environment, waits for the shared start moment (so
 * the processes overlap), then sends ONE real bulk SMS (audience "parents") in the given school through SmsSending and
 * prints the result:
 *
 *   php tests/Fixtures/Notifications/concurrent-send.php <tenant id> <admin id> <index> <start unix ms>
 *       → "sent <cost> <sms message id>" or "refused <cost> <available>"
 *
 * Only used by tests/Acceptance/Prompt18/Ac3ConcurrencyTest.php, with APP_ENV=testing.
 */

use App\Modules\Identity\Models\SchoolUser;
use App\Modules\Notifications\Actions\SmsDraft;
use App\Modules\Notifications\Actions\SmsSending;
use App\Modules\SmsCredits\Ledger\InsufficientCredits;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Support\ResolutionPurpose;
use App\Modules\Tenancy\Support\TenantDatabaseResolver;
use Illuminate\Contracts\Console\Kernel;

[$script, $tenantId, $adminId, $index, $startAt] = $argv + [null, null, null, null, null];

if (getenv('APP_ENV') !== 'testing' || ! str_starts_with((string) getenv('DB_DATABASE'), 'alt_central_testing')) {
    fwrite(STDERR, "Refused: testing database only.\n");
    exit(2);
}

require __DIR__.'/../../../vendor/autoload.php';
$app = require __DIR__.'/../../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

// Checked again after boot: a cached configuration would ignore the environment variables.
if (! $app->environment('testing') || ! str_starts_with((string) $app->make('db')->connection('central')->getDatabaseName(), 'alt_central_testing')) {
    fwrite(STDERR, "Refused: testing database only.\n");
    exit(2);
}

$tenant = Tenant::query()->findOrFail((string) $tenantId);
$n = (int) $index;

$wait = (int) $startAt - (int) floor(microtime(true) * 1000);
if ($wait > 0) {
    usleep($wait * 1000);
}

// Any failure must fail the test: the error is caught here and the exit status set explicitly.
try {
    $out = $app->make(TenantDatabaseResolver::class)->run($tenant, ResolutionPurpose::Job, function () use ($app, $adminId, $n) {
        $admin = SchoolUser::query()->findOrFail((string) $adminId);
        $draft = new SmsDraft('parents', sprintf('Parallel notice %02d: the PTA meets on Friday at 4 pm.', $n), sprintf('p18-concurrency-%04d-key', $n));
        try {
            $outcome = $app->make(SmsSending::class)->send($admin, $draft);

            return "sent {$outcome->smsCost} {$outcome->smsMessageId}";
        } catch (InsufficientCredits $e) {
            return "refused {$e->cost} {$e->available}";
        }
    });
} catch (Throwable $e) {
    fwrite(STDERR, get_class($e).': '.$e->getMessage()."\n");
    exit(1);
}

echo $out;
