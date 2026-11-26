<?php

declare(strict_types=1);

use App\Support\Idempotency\IdempotencyTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// School idempotency keys, e.g. offline sync (IR-03, §14.3). Run on each school database by Prompt 05.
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
