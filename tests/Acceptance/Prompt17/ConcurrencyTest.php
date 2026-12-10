<?php

declare(strict_types=1);

use App\Modules\Classes\Models\ClassSection;
use App\Modules\ClassSponsors\Models\ClassSponsorAssignment;
use App\Modules\ClassSponsors\Models\SponsorType;
use App\Modules\Staff\Models\StaffMember;
use App\Modules\Tenancy\Actions\TenantProvisioner;
use App\Modules\Timetable\Models\TimetableSlot;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Process\Process;
use Tests\Fixtures\AcademicCalendar\Academic;
use Tests\Fixtures\FeatureManagement\Features;
use Tests\Fixtures\Identity\Identities;
use Tests\Fixtures\SchoolRecords\Assignments;

// Prompt 17 AC1 + AC2 (§10.3.1 "exactly one primary Class Sponsor", §10.10, §33.6 concurrency tests; HR-01, CLS-03).
// Separate PHP processes act on ONE school at the same moment; each is its own MySQL connection, so only the row locks
// and unique indexes keep the result right:
//   - 20 administrators' requests make 20 different teachers the primary sponsor of the same class: exactly one wins;
//   - 50 requests create 50 staff records: 50 unique, gap-free employee numbers;
//   - 20 requests add 20 mutually overlapping Monday slots: exactly one is added (chief-architect review A17-5; the
//     class, teacher and room clash indexes are per slot, so slots of a day must never overlap).
//
// Child processes cannot see a test transaction, so this test runs in its OWN throwaway central database
// (<test database>_p17cc) and a throwaway school database: created, used, then removed (databases and MySQL user).

const P17_SPONSOR_PROCESSES = 20;
const P17_EMPLOYEE_PROCESSES = 50;
const P17_SLOT_PROCESSES = 20;

beforeEach(function () {
    $this->originalDatabase = (string) config('database.connections.central.database');
    $this->scratch = $this->originalDatabase.'_p17cc';
    Schema::connection('central')->dropDatabaseIfExists($this->scratch);
    Schema::connection('central')->createDatabase($this->scratch);
    config()->set('database.connections.central.database', $this->scratch);
    DB::purge('central');
    Artisan::call('migrate', ['--force' => true]);
    expect(DB::connection('central')->getDatabaseName())->toBe($this->scratch);

    $this->school = Academic::school('p17cc');
    $this->admin = Academic::admin($this->school);
});

afterEach(function () {
    if (isset($this->school)) {
        DB::connection('provisioner')->statement('DROP DATABASE IF EXISTS `'.TenantProvisioner::databaseName($this->school).'`');
        DB::connection('provisioner')->statement("DROP USER IF EXISTS '".TenantProvisioner::username($this->school)."'@'%'");
    }
    DB::purge('tenant');
    DB::purge('central');
    config()->set('database.connections.central.database', $this->originalDatabase);
    Schema::connection('central')->dropDatabaseIfExists($this->scratch);
    DB::purge('central');
});

/** @return array<string, string> */
function p17ccEnv(): array
{
    return ['APP_ENV' => 'testing', 'DB_DATABASE' => DB::connection('central')->getDatabaseName(), 'CACHE_STORE' => 'array', 'QUEUE_CONNECTION' => 'sync',
        'SESSION_DRIVER' => 'array', 'MAIL_MAILER' => 'array', 'BROADCAST_CONNECTION' => 'null', 'DB_URL' => '',
        'ALT_FIELD_ENCRYPTION_KEY' => (string) config('alt.encryption.field_key')];
}

/**
 * @param  list<list<string>>  $arguments  per process, after the mode
 * @return list<string> the outputs, in process order
 */
function p17ccRun(string $mode, array $arguments): array
{
    $processes = [];
    foreach ($arguments as $i => $args) {
        $process = new Process(['php', base_path('tests/Fixtures/SchoolRecords/concurrent-action.php'), $mode, ...$args], base_path(), p17ccEnv(), null, 180);
        $process->start();
        $processes[$i] = $process;
    }
    $outputs = [];
    foreach ($processes as $process) {
        $process->wait();
        expect($process->getExitCode())->toBe(0, $process->getErrorOutput().$process->getOutput());
        $outputs[] = trim($process->getOutput());
    }

    return $outputs;
}

test('AC2 §10.3.1: 20 parallel requests to make 20 teachers the primary sponsor of one class: exactly one succeeds', function () {
    $teachers = [];
    for ($i = 0; $i < P17_SPONSOR_PROCESSES; $i++) {
        $teachers[] = Identities::schoolUser($this->school, [], ['teacher' => null]);
    }
    [$section, $staff] = Identities::in($this->school, function () use ($teachers) {
        Assignments::features();

        return [Assignments::section('AY-P17', 'G10A'), array_map(fn ($t) => Assignments::staff($t)->id, $teachers)];
    });
    $startAt = (int) floor(microtime(true) * 1000) + 6000;

    $outputs = p17ccRun('sponsor', array_map(fn (int $i) => [$this->school->id, $this->admin->id, (string) $i, (string) $startAt, $section->id, $staff[$i]],
        range(0, P17_SPONSOR_PROCESSES - 1)));

    $assigned = array_values(array_filter($outputs, fn (string $o) => str_starts_with($o, 'assigned ')));
    expect($assigned)->toHaveCount(1)
        ->and(array_filter($outputs, fn (string $o) => $o !== 'refused' && ! str_starts_with($o, 'assigned ')))->toBe([]);

    Identities::in($this->school, function () use ($section, $assigned) {
        $open = ClassSponsorAssignment::query()->where('class_section_id', $section->id)->where('type', SponsorType::Primary->value)->whereNull('effective_to')->get();
        expect($open)->toHaveCount(1)->and($open->first()->id)->toBe(substr($assigned[0], 9))
            ->and(ClassSection::query()->findOrFail($section->id)->name)->toBe('G10A');
    });

    p17ccEvidence('concurrency-sponsors.txt', sprintf("%d parallel processes asked to make %d different teachers the primary Class Sponsor of one class at %s UTC.\nAssigned: 1 (%s). Refused: %d. Open primary sponsors of the class afterwards: 1.\n",
        P17_SPONSOR_PROCESSES, P17_SPONSOR_PROCESSES, gmdate('Y-m-d H:i:s'), $assigned[0], P17_SPONSOR_PROCESSES - 1));
})->group('concurrency');

test('AC1 §10.10: 50 parallel staff records get 50 unique, gap-free employee numbers', function () {
    $startAt = (int) floor(microtime(true) * 1000) + 6000;

    $numbers = p17ccRun('employee', array_map(fn (int $i) => [$this->school->id, $this->admin->id, (string) $i, (string) $startAt], range(0, P17_EMPLOYEE_PROCESSES - 1)));

    $expected = array_map(fn (int $n) => sprintf('EMP-%04d', $n), range(1, P17_EMPLOYEE_PROCESSES));
    $issued = $numbers;
    sort($issued);
    $stored = Identities::in($this->school, fn () => StaffMember::query()->orderBy('employee_number')->pluck('employee_number')->all());
    expect($issued)->toBe($expected)->and($stored)->toBe($expected);

    p17ccEvidence('concurrency-employee-numbers.txt', sprintf("%d parallel processes created %d staff records at %s UTC.\nEmployee numbers (sorted): %s … %s. Unique: %d.\n",
        P17_EMPLOYEE_PROCESSES, count($issued), gmdate('Y-m-d H:i:s'), $issued[0], end($issued), count(array_unique($issued))));
})->group('concurrency');

test('AC3 CLS-03: 20 parallel requests add 20 overlapping Monday slots: exactly one is added', function () {
    Features::enable($this->school, 'timetable');
    $year = Identities::in($this->school, fn () => Assignments::year('AY-P17'));
    $startAt = (int) floor(microtime(true) * 1000) + 6000;

    $outputs = p17ccRun('slot', array_map(fn (int $i) => [$this->school->id, $this->admin->id, (string) $i, (string) $startAt, $year->id], range(0, P17_SLOT_PROCESSES - 1)));

    $added = array_values(array_filter($outputs, fn (string $o) => str_starts_with($o, 'added ')));
    expect($added)->toHaveCount(1)
        ->and(array_filter($outputs, fn (string $o) => $o !== 'refused' && ! str_starts_with($o, 'added ')))->toBe([]);
    $stored = Identities::in($this->school, fn () => TimetableSlot::query()->where('academic_year_id', $year->id)->where('day_of_week', 1)->pluck('id')->all());
    expect($stored)->toBe([substr($added[0], 6)]);

    p17ccEvidence('concurrency-timetable-slots.txt', sprintf("%d parallel processes added %d mutually overlapping Monday slots at %s UTC.\nAdded: 1. Refused: %d. Monday slots afterwards: 1.\n",
        P17_SLOT_PROCESSES, P17_SLOT_PROCESSES, gmdate('Y-m-d H:i:s'), P17_SLOT_PROCESSES - 1));
})->group('concurrency');

function p17ccEvidence(string $file, string $text): void
{
    $dir = base_path('docs/evidence/latest/prompt17');
    if (is_dir(dirname($dir)) && (is_dir($dir) || @mkdir($dir, 0775, true))) {
        @file_put_contents("{$dir}/{$file}", $text);
    }
}
