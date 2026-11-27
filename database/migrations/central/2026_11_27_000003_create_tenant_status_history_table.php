<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Append-only history of tenant status changes (OFF-01 "all transitions audited", §9.10.1, ADR 0008).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_status_history', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('from_status', 32)->nullable();
            $table->string('to_status', 32);
            $table->text('reason')->nullable();
            $table->string('actor_type', 32);
            $table->string('actor_id', 64)->nullable();
            $table->dateTime('changed_at', 6)->comment('UTC');

            $table->index(['tenant_id', 'changed_at']);
        });

        foreach (['UPDATE', 'DELETE'] as $operation) {
            $name = 'tenant_status_history_no_'.strtolower($operation);
            DB::unprepared("DROP TRIGGER IF EXISTS {$name}");
            DB::unprepared(<<<SQL
                CREATE TRIGGER {$name} BEFORE {$operation} ON tenant_status_history FOR EACH ROW
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'tenant_status_history is append-only'
                SQL);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_status_history');
    }
};
