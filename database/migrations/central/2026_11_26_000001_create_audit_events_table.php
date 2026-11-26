<?php

declare(strict_types=1);

use App\Support\Audit\AuditEventsTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Central audit log: platform, governance and public actions (AUD-01, §18.1). Append-only; Category 2 retention.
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
