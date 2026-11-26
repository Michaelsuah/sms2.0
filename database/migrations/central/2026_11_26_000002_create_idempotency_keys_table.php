<?php

declare(strict_types=1);

use App\Support\Idempotency\IdempotencyTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Central idempotency keys for platform APIs, jobs and webhooks (IR-03).
return new class extends Migration
{
    public function up(): void
    {
        IdempotencyTable::create(DB::getDefaultConnection());
    }

    public function down(): void
    {
        IdempotencyTable::drop(DB::getDefaultConnection());
    }
};
