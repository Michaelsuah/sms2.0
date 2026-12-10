<?php

declare(strict_types=1);

/*
 * Child process of the Prompt 17 concurrency acceptance tests (§10.3.1, §10.10, §33.6; HR-01, CLS-03). Boots the
 * application against the scratch test databases given in the environment, waits for the shared start moment (so the
 * processes overlap), then runs ONE real action in the given school and prints its result:
 *
 *   php tests/Fixtures/SchoolRecords/concurrent-action.php sponsor  <tenant id> <admin id> <index> <start unix ms> <section id> <staff id>
 *       → "assigned <assignment id>" or "refused"  (Sponsors::assign, primary)
 *   php tests/Fixtures/SchoolRecords/concurrent-action.php employee <tenant id> <admin id> <index> <start unix ms>
 *       → "<employee number>"                      (StaffRecords::create)
 *   php tests/Fixtures/SchoolRecords/concurrent-action.php slot     <tenant id> <admin id> <index> <start unix ms> <year id>
 *       → "added <slot id>" or "refused"           (Timetable::addSlot, Monday, 45 minutes from 08:00 + index minutes)
 *
 * Only used by tests/Acceptance/Prompt17/ConcurrencyTest.php, with APP_ENV=testing.
 */

use App\Modules\Classes\Models\ClassSection;
use App\Modules\Classes\Support\RecordRefused;
use App\Modules\ClassSponsors\Actions\Sponsors;
use App\Modules\ClassSponsors\Models\SponsorType;
use App\Modules\Identity\Models\SchoolUser;
use App\Modules\Staff\Actions\StaffRecords;
use App\Modules\Staff\Models\StaffMember;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Support\ResolutionPurpose;
use App\Modules\Tenancy\Support\TenantDatabaseResolver;
use App\Modules\Timetable\Actions\Timetable;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;

[$script, $mode, $tenantId, $adminId, $index, $startAt, $sectionId, $staffId] = $argv + [null, null, null, null, null, null, null, null];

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
    $out = $app->make(TenantDatabaseResolver::class)->run($tenant, ResolutionPurpose::Job, function () use ($app, $mode, $adminId, $n, $sectionId, $staffId) {
        $admin = SchoolUser::query()->findOrFail((string) $adminId);
        if ($mode === 'sponsor') {
            try {
                $assignment = $app->make(Sponsors::class)->assign($admin, ClassSection::query()->findOrFail((string) $sectionId),
                    StaffMember::query()->findOrFail((string) $staffId), SponsorType::Primary, CarbonImmutable::today(), 'Sponsor for the year, parallel '.$n);

                return 'assigned '.$assignment->id;
            } catch (RecordRefused) {
                return 'refused';
            }
        }
        if ($mode === 'employee') {
            return $app->make(StaffRecords::class)->create($admin, [
                'first_name' => 'Parallel'.chr(65 + intdiv($n, 26) % 26).chr(65 + $n % 26), 'last_name' => 'Staff'.sprintf('%03d', $n),
                'employment_type' => 'full_time', 'start_date' => '2026-09-01',
            ])->employee_number;
        }

        if ($mode === 'slot') {
            // Every slot starts within 08:00–08:19 and lasts 45 minutes, so all of them overlap each other.
            $start = sprintf('%02d:%02d', intdiv(480 + $n, 60), (480 + $n) % 60);
            $end = sprintf('%02d:%02d', intdiv(525 + $n, 60), (525 + $n) % 60);
            try {
                return 'added '.$app->make(Timetable::class)->addSlot($admin, (string) $sectionId, 1, $start, $end, 'Period '.$n, false)->id;
            } catch (RecordRefused) {
                return 'refused';
            }
        }

        throw new InvalidArgumentException('Unknown mode.');
    });
} catch (Throwable $e) {
    fwrite(STDERR, get_class($e).': '.$e->getMessage()."\n");
    exit(1);
}

echo $out;
