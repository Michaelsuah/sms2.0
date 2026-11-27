<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Laravel default migration, reduced in Prompt 06 (P04-F5, ADR 0009): identities moved to central_users (platform,
// governance) and each school's users table. Only the framework session table remains here; it is used when
// SESSION_DRIVER=database. 2026_11_27_100000 removes the old users and password_reset_tokens tables from databases
// that ran the original version of this migration.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('user_id', 26)->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions');
    }
};
