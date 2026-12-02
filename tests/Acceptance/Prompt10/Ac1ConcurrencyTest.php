<?php

declare(strict_types=1);

use App\Modules\Registry\Actions\RegistryActor;
use App\Modules\Registry\Actions\RegistryService;
use App\Modules\Registry\Models\County;
use App\Modules\Registry\Models\District;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Process\Process;

// AC1 (§33.6 "Concurrency tests for school codes … no duplicates under parallel registration", §8.5, GEO-01).
// 50 separate PHP processes create schools in ONE district at the same moment, then 50 create districts in ONE county.
// Each process is its own MySQL connection, so the locked counter (SELECT … FOR UPDATE) is what keeps the codes
// unique. Child processes cannot see a test transaction, so this test runs in its OWN throwaway testing database
// (<test database>_p10cc): migrated fresh, used, then removed. Nothing it commits (registry rows, append-only audit
// events) reaches the database the other tests use.

const P10_PROCESSES = 50;

beforeEach(function () {
    $this->originalDatabase = (string) config('database.connections.central.database');
    $this->scratch = $this->originalDatabase.'_p10cc';
    Schema::connection('central')->dropDatabaseIfExists($this->scratch);
    Schema::connection('central')->createDatabase($this->scratch);
    config()->set('database.connections.central.database', $this->scratch);
    DB::purge('central');
    Artisan::call('migrate', ['--force' => true]);
    expect(DB::connection('central')->getDatabaseName())->toBe($this->scratch);

    $this->county = app(RegistryService::class)->registerCounty(RegistryActor::console('p10-concurrency'), 'P10 Concurrency County')->record;
});

afterEach(function () {
    DB::purge('central');
    config()->set('database.connections.central.database', $this->originalDatabase);
    Schema::connection('central')->dropDatabaseIfExists($this->scratch);
    DB::purge('central');
});

/** @return list<string> codes printed by the processes */
function p10RunInParallel(string $kind, string $parentId): array
{
    $database = DB::connection('central')->getDatabaseName();
    $startAt = (int) floor(microtime(true) * 1000) + 4000;
    $env = ['APP_ENV' => 'testing', 'DB_DATABASE' => $database, 'CACHE_STORE' => 'array', 'QUEUE_CONNECTION' => 'sync',
        'SESSION_DRIVER' => 'array', 'MAIL_MAILER' => 'array', 'BROADCAST_CONNECTION' => 'null', 'DB_URL' => ''];

    $processes = [];
    for ($i = 1; $i <= P10_PROCESSES; $i++) {
        $process = new Process(['php', base_path('tests/Fixtures/Registry/create-records.php'), $kind, $parentId, sprintf('Parallel %s %02d', $kind, $i), (string) $startAt], base_path(), $env, null, 120);
        $process->start();
        $processes[] = $process;
    }

    $codes = [];
    foreach ($processes as $process) {
        $process->wait();
        expect($process->getExitCode())->toBe(0, $process->getErrorOutput());
        $codes[] = trim($process->getOutput());
    }

    return $codes;
}

test('AC1 §33.6: 50 parallel school registrations in one district produce 50 unique, sequential codes', function () {
    $district = app(RegistryService::class)->registerDistrict(RegistryActor::console('p10-concurrency'), $this->county->id, 'P10 Parallel District')->record;

    $codes = p10RunInParallel('school', $district->id);
    sort($codes);

    $expected = array_map(fn (int $n) => $district->code.str_pad((string) $n, 3, '0', STR_PAD_LEFT), range(1, P10_PROCESSES));
    expect($codes)->toBe($expected)
        ->and(array_unique($codes))->toHaveCount(P10_PROCESSES)
        ->and(DB::connection('central')->table('schools')->where('registration_district_id', $district->id)->count())->toBe(P10_PROCESSES)
        ->and((int) DB::connection('central')->table('code_counters')->where('scope_id', $district->id)->value('next_value'))->toBe(P10_PROCESSES + 1);

    // Evidence for the final report (Prompt 10 §18 "concurrency test evidence").
    p10Evidence('schools', $district->code, $codes);
})->group('concurrency');

test('AC1 §33.6: 50 parallel district creations in one county produce 50 unique, sequential codes', function () {
    /** @var County $county */
    $county = $this->county;

    $codes = p10RunInParallel('district', $county->id);
    sort($codes);

    $expected = array_map(fn (int $n) => $county->code.str_pad((string) $n, 3, '0', STR_PAD_LEFT), range(1, P10_PROCESSES));
    expect($codes)->toBe($expected)
        ->and(District::query()->where('county_id', $county->id)->count())->toBe(P10_PROCESSES)
        ->and(District::query()->where('county_id', $county->id)->orderBy('sequence')->pluck('sequence')->all())->toBe(range(1, P10_PROCESSES));

    p10Evidence('districts', $county->code, $codes);
})->group('concurrency');

/** @param list<string> $codes */
function p10Evidence(string $what, string $parent, array $codes): void
{
    $dir = base_path('docs/evidence/latest/prompt10');
    if (is_dir(dirname($dir)) && (is_dir($dir) || @mkdir($dir, 0775, true))) {
        @file_put_contents("{$dir}/concurrency-{$what}.txt", sprintf("%d parallel processes created %s under %s at %s UTC\nCodes (sorted): %s\nUnique: %d\n",
            count($codes), $what, $parent, gmdate('Y-m-d H:i:s'), implode(' ', $codes), count(array_unique($codes))));
    }
}
