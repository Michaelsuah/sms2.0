<?php

use App\Support\Idempotency\IdempotencyKey;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Prompt 04 (IR-03): forget expired idempotency keys (central table; tenant tables are pruned per school from
// Prompt 05, which adds tenant-aware scheduling).
Schedule::command('model:prune', ['--model' => [IdempotencyKey::class]])->daily()->onOneServer();
