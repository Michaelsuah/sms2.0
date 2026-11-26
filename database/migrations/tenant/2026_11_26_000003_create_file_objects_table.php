<?php

declare(strict_types=1);

use App\Support\Files\FileObjectsTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Metadata of school files, path prefixed with the school key (§10.11.4). Run on each school database by Prompt 05.
return new class extends Migration
{
    public function up(): void
    {
        FileObjectsTable::create(DB::getDefaultConnection());
    }

    public function down(): void
    {
        FileObjectsTable::drop(DB::getDefaultConnection());
    }
};
