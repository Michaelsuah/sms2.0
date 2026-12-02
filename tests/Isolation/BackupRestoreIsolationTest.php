<?php

declare(strict_types=1);

use App\Modules\Backup\Exports\TenantExportPipeline;
use App\Modules\Backup\Models\ExportTrigger;
use App\Modules\Backup\Models\RestoreStatus;
use App\Modules\Backup\Restore\RestoreRequests;
use App\Modules\Backup\Restore\RestoreVerifier;
use App\Modules\Tenancy\Exceptions\CrossTenantAccessDenied;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Isolation\Support\Schools;

// Prompt 11 §11 (TEN-06, BAK-02, EXP-01): A vs B for the backup and restore paths.
// - An export names exactly one school (§19.1 "never several schools in one file").
// - The restore verifier's MySQL account (alt_restore) cannot read or write a live school or the central database,
//   so a verification or a clean-up can never touch school A or B, whatever name it is given.
// - The verifier refuses any target that is not alt_restore_<ULID>, before connecting.
// The agent side (dumps of one school, other schools unchanged by a restore) is tested in tests/backup/run.sh.

uses(RefreshDatabase::class);

beforeEach(function () {
    [$this->a] = Schools::provision('a');
    [$this->b] = Schools::provision('b');
});

function p11RestoreConnection(?string $database)
{
    config(['database.connections.restore_verification.database' => $database]);
    DB::purge('restore_verification');

    return DB::connection('restore_verification');
}

afterEach(fn () => DB::purge('restore_verification'));

test('an export of school A is one job for A only, and B gets nothing', function () {
    $job = app(TenantExportPipeline::class)->request($this->a, ExportTrigger::PreDeletion);

    expect($job->tenant_id)->toBe($this->a->id)
        ->and(DB::connection('central')->table('export_jobs')->where('tenant_id', $this->b->id)->exists())->toBeFalse();
});

test('the restore account cannot read either live school', function (string $which) {
    $db = $this->{$which}->database->database;

    expect(fn () => p11RestoreConnection(null)->select("SELECT label FROM `{$db}`.iso_records"))->toThrow(QueryException::class);
})->with(['a', 'b']);

test('the restore account cannot write a live school or the central database', function () {
    $a = $this->a->database->database;
    $central = DB::connection('central')->getDatabaseName();

    expect(fn () => p11RestoreConnection(null)->statement("INSERT INTO `{$a}`.iso_records (id, label) VALUES ('01kxxxxxxxxxxxxxxxxxxxxxxx', 'x')"))->toThrow(QueryException::class)
        ->and(fn () => p11RestoreConnection(null)->statement("DROP DATABASE `{$a}`"))->toThrow(QueryException::class)
        ->and(fn () => p11RestoreConnection(null)->select("SELECT id FROM `{$central}`.tenants"))->toThrow(QueryException::class)
        ->and(Schools::in($this->a, fn () => DB::connection('tenant')->table('iso_records')->pluck('label')->all()))->toBe(['record of a']);
});

test('the verifier refuses a live school database as a target, before connecting', function () {
    $drill = app(RestoreRequests::class)->request($this->a, null, 'Isolation test');
    $drill->forceFill(['target_database' => $this->b->database->database, 'status' => RestoreStatus::Restored])->save();

    expect(fn () => app(RestoreVerifier::class)->verify($drill, null, null))->toThrow(LogicException::class)
        ->and(fn () => app(RestoreVerifier::class)->cleanUp($drill))->toThrow(LogicException::class)
        ->and(Schools::in($this->b, fn () => DB::connection('tenant')->table('iso_records')->count()))->toBe(1);
});

test('the resolver never resolves a school to an isolated restore copy (architecture review A-3)', function () {
    $this->b->database->forceFill(['database' => 'alt_restore_'.strtolower((string) Str::ulid())])->save();

    expect(fn () => Schools::in($this->b->refresh(), fn () => DB::connection('tenant')->select('SELECT 1')))
        ->toThrow(CrossTenantAccessDenied::class);
});
