<?php

declare(strict_types=1);

use App\Modules\Notifications\Models\Delivery;
use App\Modules\Notifications\Models\SmsMessage;
use App\Modules\SmsCredits\Ledger\CreditLedger;
use App\Modules\SmsCredits\Models\EntryType;
use App\Modules\SmsCredits\Models\Reservation;
use App\Modules\SmsCredits\Models\SmsCreditAccount;
use App\Modules\Tenancy\Actions\TenantProvisioner;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Process\Process;
use Tests\Fixtures\Identity\Identities;
use Tests\Fixtures\Notifications\Sms;

// Prompt 18 AC3 (§12.5 "reserve at send time", §33.6 concurrency tests; SMS-01, SMS-02; prompt §12 "20 parallel bulk
// sends never overspend"). 20 separate PHP processes send one bulk SMS each (audience "parents", 4 guardians, 1 segment:
// 4 credits) in ONE school at the same moment. Each process is its own MySQL connection, so only the row lock on the
// school's credit account keeps the result right. With 50 credits exactly 12 sends are reserved and sent (48 credits),
// 8 are refused before anything is queued, and the balance never goes below zero.
//
// Afterwards the ledger invariants are checked and written as the ledger invariant report (prompt §15).
//
// Child processes cannot see a test transaction, so this test runs in its OWN throwaway central database
// (<test database>_p18cc) and a throwaway school database: created, used, then removed (databases and MySQL user).

const P18_PROCESSES = 20;
const P18_GUARDIANS = 4;
const P18_CREDITS = 50;

beforeEach(function () {
    $this->originalDatabase = (string) config('database.connections.central.database');
    $this->scratch = $this->originalDatabase.'_p18cc';
    Schema::connection('central')->dropDatabaseIfExists($this->scratch);
    Schema::connection('central')->createDatabase($this->scratch);
    config()->set('database.connections.central.database', $this->scratch);
    DB::purge('central');
    Artisan::call('migrate', ['--force' => true]);
    expect(DB::connection('central')->getDatabaseName())->toBe($this->scratch);

    $this->school = Sms::school('p18cc');
    $this->admin = Sms::admin($this->school);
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
function p18ccEnv(): array
{
    return ['APP_ENV' => 'testing', 'DB_DATABASE' => DB::connection('central')->getDatabaseName(), 'CACHE_STORE' => 'array', 'QUEUE_CONNECTION' => 'sync',
        'SESSION_DRIVER' => 'array', 'MAIL_MAILER' => 'array', 'BROADCAST_CONNECTION' => 'null', 'DB_URL' => '',
        'ALT_FIELD_ENCRYPTION_KEY' => (string) config('alt.encryption.field_key')];
}

function p18ccEvidence(string $file, string $text): void
{
    $dir = base_path('docs/evidence/latest/prompt18');
    if (is_dir(dirname($dir)) && (is_dir($dir) || @mkdir($dir, 0775, true))) {
        @file_put_contents("{$dir}/{$file}", $text);
    }
}

/**
 * The ledger invariants (ADR 0023 §2–§4), checked over every account of the central database. Returns the report
 * lines; every check is also asserted.
 *
 * @return list<string>
 */
function p18LedgerInvariants(): array
{
    $ledger = app(CreditLedger::class);
    $lines = [];
    foreach (SmsCreditAccount::query()->orderBy('account_type')->orderBy('id')->get() as $account) {
        $entries = DB::connection('central')->table('sms_credit_ledger')->where('account_id', $account->id);
        $sum = (int) (clone $entries)->sum('quantity');
        $used = -1 * (int) (clone $entries)->whereIn('entry_type', [EntryType::Consumption->value, EntryType::EmergencyUse->value])->sum('quantity');
        $reservations = Reservation::query()->where('account_id', $account->id);
        $consumed = (int) (clone $reservations)->sum('consumed_quantity');
        $unbalanced = (clone $reservations)->where('status', Reservation::SETTLED)->whereRaw('reserved_quantity <> consumed_quantity + released_quantity')->count();
        $open = (clone $reservations)->where('status', Reservation::OPEN)->count();
        $emergencyUse = -1 * (int) (clone $entries)->where('entry_type', EntryType::EmergencyUse->value)->sum('quantity');

        expect($account->refresh()->cached_balance)->toBe($sum, 'cached balance = SUM(entries)')
            ->and($ledger->balance($account))->toBe($sum)
            ->and($used)->toBe($consumed, 'consumption entries = credits consumed by settled reservations')
            ->and($unbalanced)->toBe(0, 'every settled reservation is fully consumed or released')
            ->and($open)->toBe(0, 'no reservation left open')
            ->and($sum >= 0 || $emergencyUse > 0)->toBeTrue('a negative balance only comes from Emergency SMS (D-31)');

        $lines[] = sprintf('%-8s %-26s balance=%d cached=%d entries=%d consumed=%d reservations=%d open=%d unbalanced=%d emergency_use=%d',
            $account->account_type, $account->tenant_id ?? 'platform', $sum, $account->cached_balance, (clone $entries)->count(), $consumed,
            (clone $reservations)->count(), $open, $unbalanced, $emergencyUse);
    }
    $types = DB::connection('central')->table('sms_credit_ledger')->distinct()->pluck('entry_type')->all();
    expect(array_diff($types, array_map(fn (EntryType $t) => $t->value, EntryType::cases())))->toBe([])
        ->and(implode(' ', $types))->not->toContain('expir');
    $lines[] = 'Entry types present: '.implode(', ', $types).' (no expiry type exists, D-29).';

    return $lines;
}

test('AC3 §12.5: 20 parallel bulk sends against one balance never overspend; the losers are refused before anything is queued', function () {
    [$class] = Sms::classWithGuardians($this->school, $this->admin, P18_GUARDIANS);
    Sms::allocate($this->school, P18_CREDITS);
    $startAt = (int) floor(microtime(true) * 1000) + 6000;

    $processes = [];
    for ($i = 0; $i < P18_PROCESSES; $i++) {
        $process = new Process(['php', base_path('tests/Fixtures/Notifications/concurrent-send.php'), $this->school->id, $this->admin->id, (string) $i, (string) $startAt],
            base_path(), p18ccEnv(), null, 180);
        $process->start();
        $processes[] = $process;
    }
    $outputs = [];
    foreach ($processes as $process) {
        $process->wait();
        expect($process->getExitCode())->toBe(0, $process->getErrorOutput().$process->getOutput());
        $outputs[] = trim($process->getOutput());
    }

    $sent = array_values(array_filter($outputs, fn (string $o) => str_starts_with($o, 'sent ')));
    $refused = array_values(array_filter($outputs, fn (string $o) => str_starts_with($o, 'refused ')));
    $expected = intdiv(P18_CREDITS, P18_GUARDIANS);
    expect(count($sent) + count($refused))->toBe(P18_PROCESSES)
        ->and($sent)->toHaveCount($expected)
        ->and(array_unique(array_map(fn (string $o) => explode(' ', $o)[1], $sent)))->toBe(['4'])
        ->and(Sms::balance($this->school))->toBe(P18_CREDITS - $expected * P18_GUARDIANS)
        ->and(Sms::balance($this->school))->toBeGreaterThanOrEqual(0)
        ->and(DB::connection('central')->table('fake_sms_outbox')->count())->toBe($expected * P18_GUARDIANS);

    // Every refused send left nothing behind in the school: no message, no delivery; every winner was delivered.
    Identities::in($this->school, function () use ($expected) {
        expect(SmsMessage::query()->count())->toBe($expected)
            ->and(Delivery::query()->where('channel', 'sms')->count())->toBe($expected * P18_GUARDIANS)
            ->and(Delivery::query()->where('channel', 'sms')->where('status', 'sent')->count())->toBe($expected * P18_GUARDIANS);
    });
    expect(Reservation::query()->count())->toBe($expected);

    $report = p18LedgerInvariants();

    p18ccEvidence('concurrency-bulk-sends.txt', sprintf("%d parallel processes each sent one bulk SMS (audience: parents, %d guardians, 1 segment = %d credits) in one school at %s UTC.\n".
        "Balance before: %d credits. Sent: %d (%d credits). Refused before queueing: %d. Balance after: %d. Messages recorded by the Fake provider: %d.\nOutputs: %s\n",
        P18_PROCESSES, P18_GUARDIANS, P18_GUARDIANS, gmdate('Y-m-d H:i:s'), P18_CREDITS, count($sent), count($sent) * P18_GUARDIANS, count($refused),
        Sms::balance($this->school), DB::connection('central')->table('fake_sms_outbox')->count(), implode(' | ', $outputs)));
    p18ccEvidence('ledger-invariants.txt', 'Ledger invariant report after the parallel bulk sends ('.gmdate('Y-m-d H:i:s')." UTC).\n".
        "Checked for every account: cached balance = SUM(entries); consumption entries = credits consumed by reservations; every settled reservation is fully consumed or released; no open reservation; a negative balance only with emergency_use (D-31); no expiry entry type (D-29).\n\n".
        implode("\n", $report)."\n\nAll invariants hold.\n");
})->group('concurrency');
