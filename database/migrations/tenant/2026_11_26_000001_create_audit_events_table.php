<?php

declare(strict_types=1);

use App\Support\Audit\AuditEventsTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// School audit log (AUD-01, §18.2). Run on each school database by Prompt 05. Append-only.
return new class extends Migration
{
    public function up(): void
    {
        AuditEventsTable::create(DB::getDefaultConnection());
    }

    public function down(): void
    {
        AuditEventsTable::drop(DB::getDefaultConnection());
    }
};
