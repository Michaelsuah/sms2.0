<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Prompt 06 (AUT-01–AUT-04, §9.2, §14.6.1, §16.3, §18.3, §18.5, D-61, ADR 0009). Central identity tables:
// platform staff and governance officers, their MFA, sessions and login history; the central device registry
// (§14.6.1, §9.2); and the Principal's governance identity link (§16.3). School identities are never stored here.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('central_users', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('domain', 16)->comment('platform | governance (§16.3)');
            $table->string('name', 191);
            $table->string('email', 191)->unique();
            $table->string('phone', 32)->nullable()->comment('Only for the SMS second-factor fallback');
            $table->string('password');
            $table->string('status', 16)->default('active')->comment('active | suspended (§14.6.3)');
            $table->boolean('sms_fallback_allowed')->default(false)->comment('Set by an administrator (§18.5)');
            $table->char('opaque_ref', 26)->unique()->comment('Opaque reference used by the device registry (§14.6.1)');
            $table->dateTime('password_changed_at')->nullable();
            $table->timestamps();

            $table->index(['domain', 'status']);
        });

        // Minimal role tables: Prompt 07 adds the permission catalog, role_permissions and seeds the roles.
        Schema::create('central_roles', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('key', 64)->unique();
            $table->string('domain', 16)->comment('platform | governance');
            $table->string('name', 191);
            $table->boolean('requires_mfa')->default(true)->comment('Always true centrally (D-61)');
            $table->unsignedSmallInteger('admin_level')->nullable()->comment('Identity administration level; null = none');
            $table->timestamps();
        });

        Schema::create('central_user_roles', function (Blueprint $table) {
            $table->foreignUlid('user_id')->constrained('central_users')->cascadeOnDelete();
            $table->foreignUlid('role_id')->constrained('central_roles')->restrictOnDelete();
            $table->timestamps();

            $table->primary(['user_id', 'role_id']);
        });

        Schema::create('central_recovery_codes', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('user_id')->constrained('central_users')->cascadeOnDelete();
            $table->char('code_hash', 64)->comment('HMAC-SHA256; the code is shown once');
            $table->dateTime('used_at')->nullable();
            $table->dateTime('created_at');

            $table->index(['user_id', 'used_at']);
        });

        Schema::create('central_login_events', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->dateTime('occurred_at', 6)->comment('UTC');
            $table->string('domain', 16);
            $table->char('user_id', 26)->nullable()->comment('Null when the account is unknown; no foreign key (history)');
            $table->char('tenant_id', 26)->nullable()->comment('School sign-ins whose school could not be resolved');
            $table->string('outcome', 32);
            $table->char('ip_hash', 64)->nullable()->comment('HMAC-SHA256 (Q-078)');
            $table->string('user_agent_summary', 120)->nullable();
            $table->char('installation_id', 36)->nullable();

            $table->index(['user_id', 'occurred_at']);
            $table->index(['outcome', 'occurred_at']);
        });

        Schema::create('central_user_sessions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('user_id')->constrained('central_users')->cascadeOnDelete();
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

        Schema::create('central_password_resets', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('user_id')->constrained('central_users')->cascadeOnDelete();
            $table->char('token_hash', 64)->unique()->comment('HMAC-SHA256 of the single-use token');
            $table->string('channel', 8)->comment('email | sms');
            $table->dateTime('expires_at');
            $table->dateTime('used_at')->nullable();
            $table->dateTime('created_at');
        });

        // §14.6.1 device registry. Only the listed fields; never hardware IDs, phone numbers, contacts or location.
        Schema::create('devices', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->char('installation_id', 36)->comment('Random UUID v4 created by the client; not a secret');
            $table->char('user_ref', 26)->comment('Opaque user reference, resolvable only in the owning database');
            $table->foreignUlid('tenant_id')->nullable()->constrained('tenants')->restrictOnDelete();
            $table->string('domain', 16);
            $table->string('device_type', 16)->comment('phone | tablet | desktop | unknown');
            $table->string('os_name', 32)->nullable();
            $table->string('os_version', 16)->nullable();
            $table->string('browser_name', 32)->nullable();
            $table->string('browser_version', 16)->nullable();
            $table->string('mode', 16)->comment('pwa | browser');
            $table->string('app_version', 32)->nullable();
            $table->dateTime('first_seen_at');
            $table->dateTime('last_activity_at');
            $table->date('last_active_on')->nullable();
            $table->unsignedInteger('active_days')->default(0);
            $table->unsignedInteger('sessions_count')->default(0);
            $table->string('status', 16)->default('active')->comment('active | blocked | revoked (§14.6.3)');
            $table->timestamps();

            $table->unique(['installation_id', 'user_ref']);
            $table->index(['tenant_id', 'status']);
            $table->index('last_activity_at');
        });

        Schema::create('device_status_history', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('device_id')->constrained('devices')->restrictOnDelete();
            $table->string('from_status', 16)->nullable();
            $table->string('to_status', 16);
            $table->text('reason')->nullable();
            $table->string('actor_type', 32);
            $table->string('actor_id', 64)->nullable();
            $table->dateTime('changed_at', 6)->comment('UTC');

            $table->index(['device_id', 'changed_at']);
        });

        // §16.3: the Principal's governance identity, linked to their school account by a verified record.
        Schema::create('governance_identity_links', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('central_user_id')->constrained('central_users')->restrictOnDelete();
            $table->foreignUlid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->char('school_user_ref', 26)->comment('Opaque reference of the school account');
            $table->string('status', 16)->comment('pending | verified | revoked');
            $table->char('requested_by', 26);
            $table->char('verified_by', 26)->nullable();
            $table->dateTime('verified_at')->nullable();
            $table->dateTime('revoked_at')->nullable();
            $table->text('reason')->nullable();
            $table->timestamps();

            $table->unique(['central_user_id', 'tenant_id']);
            $table->index(['tenant_id', 'school_user_ref']);
        });

        foreach (['central_login_events', 'device_status_history'] as $tableName) {
            foreach (['UPDATE', 'DELETE'] as $operation) {
                $name = $tableName.'_no_'.strtolower($operation);
                DB::unprepared("DROP TRIGGER IF EXISTS {$name}");
                DB::unprepared(<<<SQL
                    CREATE TRIGGER {$name} BEFORE {$operation} ON {$tableName} FOR EACH ROW
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$tableName} is append-only'
                    SQL);
            }
        }
    }

    public function down(): void
    {
        foreach ([
            'governance_identity_links', 'device_status_history', 'devices', 'central_password_resets',
            'central_user_sessions', 'central_login_events', 'central_recovery_codes',
            'central_user_roles', 'central_roles', 'central_users',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
