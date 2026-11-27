<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Prompt 06 (AUT-01–AUT-03, §16.1, §18.3, §18.5, D-61, ADR 0009). School identities (staff, students, parents) live
// only in the school's own database, with their MFA, sessions and login history. Run on each school by Prompt 05.
return new class extends Migration
{
    public function up(): void
    {
        $connection = DB::connection(DB::getDefaultConnection());

        Schema::create('users', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('user_type', 16)->comment('staff | student | parent');
            $table->string('name', 191);
            $table->string('username', 64)->nullable()->unique();
            $table->string('email', 191)->nullable()->unique();
            $table->string('phone', 32)->nullable()->unique()->comment('Optional parent sign-in; SMS fallback');
            $table->string('password');
            $table->string('status', 16)->default('active')->comment('active | suspended (§14.6.3)');
            $table->boolean('sms_fallback_allowed')->default(false)->comment('Set by an administrator (§18.5)');
            $table->char('opaque_ref', 26)->unique()->comment('Opaque reference used by the central device registry');
            $table->dateTime('password_changed_at')->nullable();
            $table->timestamps();

            $table->index(['user_type', 'status']);
        });

        // Minimal role tables: Prompt 07 adds the permission catalog, role_permissions and the baseline templates.
        Schema::create('roles', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('key', 64)->unique();
            $table->string('name', 191);
            $table->boolean('requires_mfa')->default(false)->comment('Forced true for the D-61 baseline roles');
            $table->unsignedSmallInteger('admin_level')->nullable()->comment('Identity administration level; null = none');
            $table->timestamps();
        });

        Schema::create('user_roles', function (Blueprint $table) {
            $table->foreignUlid('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUlid('role_id')->constrained('roles')->restrictOnDelete();
            $table->timestamps();

            $table->primary(['user_id', 'role_id']);
        });

        Schema::create('recovery_codes', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('user_id')->constrained('users')->cascadeOnDelete();
            $table->char('code_hash', 64)->comment('HMAC-SHA256; the code is shown once');
            $table->dateTime('used_at')->nullable();
            $table->dateTime('created_at');

            $table->index(['user_id', 'used_at']);
        });

        Schema::create('login_events', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->dateTime('occurred_at', 6)->comment('UTC');
            $table->string('domain', 16);
            $table->char('user_id', 26)->nullable()->comment('Null when the account is unknown; no foreign key (history)');
            $table->string('outcome', 32);
            $table->char('ip_hash', 64)->nullable()->comment('HMAC-SHA256 (Q-078)');
            $table->string('user_agent_summary', 120)->nullable();
            $table->char('installation_id', 36)->nullable();

            $table->index(['user_id', 'occurred_at']);
            $table->index(['outcome', 'occurred_at']);
        });

        Schema::create('user_sessions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('user_id')->constrained('users')->cascadeOnDelete();
            $table->char('device_id', 26)->nullable();
            $table->char('ip_hash', 64)->nullable();
            $table->string('user_agent_summary', 120)->nullable();
            $table->dateTime('started_at');
            $table->dateTime('last_activity_at');
            $table->dateTime('expires_at')->comment('Absolute timeout');
            $table->dateTime('ended_at')->nullable();
            $table->string('end_reason', 32)->nullable();

            $table->index(['user_id', 'ended_at']);
        });

        Schema::create('password_resets', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('user_id')->constrained('users')->cascadeOnDelete();
            $table->char('token_hash', 64)->unique()->comment('HMAC-SHA256 of the single-use token');
            $table->string('channel', 8)->comment('email | sms');
            $table->dateTime('expires_at');
            $table->dateTime('used_at')->nullable();
            $table->dateTime('created_at');
        });

        foreach (['UPDATE', 'DELETE'] as $operation) {
            $name = 'login_events_no_'.strtolower($operation);
            $connection->unprepared("DROP TRIGGER IF EXISTS {$name}");
            $connection->unprepared(<<<SQL
                CREATE TRIGGER {$name} BEFORE {$operation} ON login_events FOR EACH ROW
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'login_events is append-only'
                SQL);
        }
    }

    public function down(): void
    {
        foreach (['password_resets', 'user_sessions', 'login_events', 'recovery_codes', 'user_roles', 'roles', 'users'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
