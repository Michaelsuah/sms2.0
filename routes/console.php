<?php

use App\Modules\Tenancy\Support\ForEachTenant;
use App\Support\Idempotency\IdempotencyKey;
use App\Support\Idempotency\TenantIdempotencyKey;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Prompt 04 (IR-03): forget expired idempotency keys in the central table.
Schedule::command('model:prune', ['--model' => [IdempotencyKey::class]])->daily()->onOneServer();

// Prompt 05 (IR-03, TEN-05): the same for every school's own table, one school at a time (ForEachTenant).
Schedule::call(fn () => app(ForEachTenant::class)->run('idempotency.prune', fn () => (new TenantIdempotencyKey)->pruneAll()))
    ->name('tenants:prune-idempotency')->daily()->onOneServer();

// Prompt 05 (P04-F6, ADR 0008 [REC]): failed job payloads carry only tenant_id and record IDs; they are kept for
// 7 days for investigation, then pruned.
Schedule::command('queue:prune-failed', ['--hours' => 168])->daily()->onOneServer();

// Prompt 08 (§8.7.2, D-66): scheduled feature activations and deactivations (for example at the start of an academic
// year) are applied within a minute of their time.
Schedule::command('features:apply-schedules')->everyMinute()->withoutOverlapping()->onOneServer();

// Prompt 10 (§8.6.4, GOV-01): flag districts without a DEO and counties without a County Education Officer.
Schedule::command('registries:flag-vacancies')->dailyAt('06:00')->onOneServer();

// Prompt 11 (ADR 0015, §19.2.4): application metrics for node-exporter (queues, failed jobs, response time, errors).
Schedule::command('monitoring:write-metrics')->everyMinute()->withoutOverlapping()->onOneServer();

// Prompt 12 (AUZ-05): support sessions end on time in both logs, even when nobody opens them again.
Schedule::command('support:close-expired')->everyMinute()->withoutOverlapping()->onOneServer();

// Prompt 13 (§9.10, D-20): lifecycle stages (cancellation effective, archive, final warning, deletion request) and
// re-dispatch of approved deletions waiting for their backup. Dates are frozen at cancellation; the tick only applies them.
Schedule::command('lifecycle:tick')->hourly()->withoutOverlapping()->onOneServer();

// Prompt 13 (D-45, D13-1): expire manual exports, download links and structured exports; delete staged ciphertext.
Schedule::command('exports:expire')->everyFifteenMinutes()->withoutOverlapping()->onOneServer();

// Prompt 14 (§8.8.2, D-60): location verification requests past their window are closed; the previous verified
// location stays in force.
Schedule::command('mapping:expire')->dailyAt('02:30')->withoutOverlapping()->onOneServer();

// Prompt 18 (§12.3, D18-5): scheduled notifications and SMS are queued when their time comes, school by school.
Schedule::command('notifications:dispatch-scheduled')->everyMinute()->withoutOverlapping()->onOneServer();

// Prompt 18 (§12.5, D18-6): balances reconciled against the ledger, stuck SMS deliveries failed (credits released),
// unusual-consumption alerts.
Schedule::command('sms:reconcile')->dailyAt('01:30')->withoutOverlapping()->onOneServer();
