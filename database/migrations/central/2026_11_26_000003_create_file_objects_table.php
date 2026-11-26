<?php

declare(strict_types=1);

use App\Support\Files\FileObjectsTable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Metadata of platform files; the bytes stay on the private disk (§10.11.4).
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
