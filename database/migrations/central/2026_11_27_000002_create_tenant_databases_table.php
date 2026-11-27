<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Connection/assignment information per school (TEN-02, TEN-10, IR-01, §9.3, ADR 0008). Moving a school to another
// database server is a change of host/port here, never a code change (§9.7). The password is encrypted with the
// application key (Laravel "encrypted" cast); the key is held outside the database (§18.5 key management).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_databases', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('tenant_id')->unique()->constrained('tenants')->restrictOnDelete();
            $table->string('host', 255);
            $table->unsignedSmallInteger('port');
            $table->string('database', 64)->unique();
            $table->string('username', 32)->unique();
            $table->text('password')->comment('Encrypted; never serialized, logged or audited');
            $table->string('status', 16)->comment('TenantDatabaseStatus');
            $table->string('schema_version', 191)->nullable()->comment('Latest tenant migration applied');
            $table->dateTime('migrated_at')->nullable()->comment('UTC');
            $table->string('provisioning_step', 32)->nullable()->comment('Step reached; provisioning resumes here');
            $table->text('last_error')->nullable()->comment('Sanitized; never contains credentials');
            $table->timestamps();

            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_databases');
    }
};
