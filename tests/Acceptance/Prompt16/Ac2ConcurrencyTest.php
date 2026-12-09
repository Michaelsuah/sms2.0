<?php

declare(strict_types=1);

use App\Modules\LearnerIdentity\Ids\LearnerIdAllocator;
use App\Modules\LearnerIdentity\Models\LearnerRegistration;
use App\Modules\Students\Ids\StudentIdGenerator;
use App\Modules\Students\Models\Student;
use App\Modules\Tenancy\Actions\TenantProvisioner;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Process\Process;
use Tests\Fixtures\Identity\Identities;
use Tests\Fixtures\Students\Learners;

// Prompt 16 AC1 + AC2 (§33.6 "concurrency tests … no duplicates under parallel registration", §10.2.2 A/B, D-52; LID-01,
// LID-03). 100 separate PHP processes register 100 new learners across 3 schools at the same moment. Each process is
// its own MySQL connection, so only the locked counters keep the numbers right: the ONE central Learner ID sequence
// (code_counters FOR UPDATE) and each school's Student ID sequence (student_id_sequences FOR UPDATE).
//
// Child processes cannot see a test transaction, so this test runs in its OWN throwaway central database
// (<test database>_p16cc) and three throwaway school databases: created, used, then removed (databases and their MySQL
// users). Nothing it commits reaches the databases the other tests use.

const P16_PROCESSES = 100;
const P16_SCHOOLS = 3;

beforeEach(function () {
    $this->originalDatabase = (string) config('database.connections.central.database');
    $this->scratch = $this->originalDatabase.'_p16cc';
    Schema::connection('central')->dropDatabaseIfExists($this->scratch);
    Schema::connection('central')->createDatabase($this->scratch);
    config()->set('database.connections.central.database', $this->scratch);
    DB::purge('central');
    Artisan::call('migrate', ['--force' => true]);
    expect(DB::connection('central')->getDatabaseName())->toBe($this->scratch);

    $this->schools = [];
    for ($i = 0; $i < P16_SCHOOLS; $i++) {
        $tenant = Learners::school('p16cc-'.$i);
        $this->schools[] = ['tenant' => $tenant, 'registrar' => Learners::registrar($tenant)];
    }
});

afterEach(function () {
    // Remove the three school databases and their MySQL users, then the scratch central database.
    foreach ($this->schools ?? [] as ['tenant' => $tenant]) {
        DB::connection('provisioner')->statement('DROP DATABASE IF EXISTS `'.TenantProvisioner::databaseName($tenant).'`');
        DB::connection('provisioner')->statement("DROP USER IF EXISTS '".TenantProvisioner::username($tenant)."'@'%'");
    }
    DB::purge('tenant');
    DB::purge('central');
    config()->set('database.connections.central.database', $this->originalDatabase);
    Schema::connection('central')->dropDatabaseIfExists($this->scratch);
    DB::purge('central');
});

test('AC1/AC2 §33.6: 100 parallel registrations across 3 schools give 100 unique sequential Learner IDs and gap-free Student IDs per school', function () {
    $database = DB::connection('central')->getDatabaseName();
    $startAt = (int) floor(microtime(true) * 1000) + 6000;
    $env = ['APP_ENV' => 'testing', 'DB_DATABASE' => $database, 'CACHE_STORE' => 'array', 'QUEUE_CONNECTION' => 'sync',
        'SESSION_DRIVER' => 'array', 'MAIL_MAILER' => 'array', 'BROADCAST_CONNECTION' => 'null', 'DB_URL' => '',
        // The per-run test key (TestCase), so the children can read the school database credentials stored with it.
        'ALT_FIELD_ENCRYPTION_KEY' => (string) config('alt.encryption.field_key')];

    $processes = [];
    for ($i = 0; $i < P16_PROCESSES; $i++) {
        $school = $this->schools[$i % P16_SCHOOLS];
        $process = new Process(['php', base_path('tests/Fixtures/Students/register-learner.php'), $school['tenant']->id, $school['registrar']->id, (string) $i, (string) $startAt],
            base_path(), $env, null, 180);
        $process->start();
        $processes[$i] = $process;
    }

    $learnerIds = [];
    $studentIds = array_fill(0, P16_SCHOOLS, []);
    $started = microtime(true);
    foreach ($processes as $i => $process) {
        $process->wait();
        expect($process->getExitCode())->toBe(0, $process->getErrorOutput().$process->getOutput());
        // The exact output format is checked, so an error message can never be read as an ID.
        expect(trim($process->getOutput()))->toMatch('/^ALT-\d{4}-\d{8} \d{2}-\d{2}-\d{4}-\d{2}-\d{4,6}$/', $process->getErrorOutput());
        [$learnerId, $studentId] = explode(' ', trim($process->getOutput()));
        $learnerIds[] = $learnerId;
        $studentIds[$i % P16_SCHOOLS][] = $studentId;
    }
    $seconds = microtime(true) - $started;

    // Learner IDs: one central sequence, 1…100, no duplicate, no gap.
    $numbers = array_map(fn (string $id) => (int) substr($id, -8), $learnerIds);
    sort($numbers);
    expect($numbers)->toBe(range(1, P16_PROCESSES))
        ->and(array_unique($learnerIds))->toHaveCount(P16_PROCESSES)
        ->and(array_filter($learnerIds, fn (string $id) => ! LearnerIdAllocator::isWellFormed($id) || ! str_starts_with($id, 'ALT-2026-')))->toBe([])
        ->and((int) DB::connection('central')->table('code_counters')->where('scope_type', LearnerIdAllocator::SCOPE_TYPE)->value('next_value'))->toBe(P16_PROCESSES + 1)
        ->and(LearnerRegistration::query()->where('status', LearnerRegistration::ACTIVE)->count())->toBe(P16_PROCESSES)
        ->and(LearnerRegistration::query()->where('status', '!=', LearnerRegistration::ACTIVE)->count())->toBe(0);

    // Student IDs: per school, 0001…n under that school's prefix, no duplicate, no gap; the school database agrees.
    $evidence = [];
    foreach ($this->schools as $s => ['tenant' => $tenant]) {
        $count = count(range($s, P16_PROCESSES - 1, P16_SCHOOLS));
        [$prefix, $stored] = Identities::in($tenant, fn () => [app(StudentIdGenerator::class)->prefix(), Student::query()->orderBy('student_id')->pluck('student_id')->all()]);
        $expected = array_map(fn (int $n) => StudentIdGenerator::format($prefix, 2026, $n, 4), range(1, $count));
        $issued = $studentIds[$s];
        sort($issued);
        expect($issued)->toBe($expected)->and($stored)->toBe($expected);
        $evidence[] = sprintf('School %d (%s, code %s): %d Student IDs %s … %s, unique %d',
            $s + 1, $prefix, Tenant::query()->whereKey($tenant->id)->value('school_code'), count($issued), $issued[0], end($issued), count(array_unique($issued)));
    }

    p16Evidence($learnerIds, $evidence, $seconds);
})->group('concurrency');

/**
 * @param  list<string>  $learnerIds
 * @param  list<string>  $schools
 */
function p16Evidence(array $learnerIds, array $schools, float $seconds): void
{
    sort($learnerIds);
    $dir = base_path('docs/evidence/latest/prompt16');
    if (is_dir(dirname($dir)) && (is_dir($dir) || @mkdir($dir, 0775, true))) {
        @file_put_contents("{$dir}/concurrency-registrations.txt", sprintf(
            "%d parallel processes registered %d new learners across %d schools at %s UTC (%.1f s)\nLearner IDs (sorted): %s … %s\nUnique Learner IDs: %d\n%s\n",
            P16_PROCESSES, count($learnerIds), P16_SCHOOLS, gmdate('Y-m-d H:i:s'), $seconds, $learnerIds[0], end($learnerIds),
            count(array_unique($learnerIds)), implode("\n", $schools)));
    }
}
