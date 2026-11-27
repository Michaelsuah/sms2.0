<?php

declare(strict_types=1);

namespace App\Support\Audit;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The audit_events table, shared by the central and tenant migrations so both stay identical (AUD-01).
 *
 * Append-only in the database too (ADR 0005): BEFORE UPDATE and BEFORE DELETE triggers raise an error, so even a
 * raw query through the application user cannot change history. TRUNCATE and DROP bypass triggers; the app never
 * issues them on this table (AppendOnlyBuilder::truncate throws), and removing them from the production DB user
 * is part of Prompt 38/39 hardening.
 */
final class AuditEventsTable
{
    public const TABLE = 'audit_events';

    public static function create(string $connection): void
    {
        Schema::connection($connection)->create(self::TABLE, function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->dateTime('occurred_at', 6)->comment('UTC');
            $table->string('actor_type', 32);
            $table->string('actor_id', 64)->nullable();
            $table->string('actor_display', 191)->nullable()->comment('Snapshot at the time of the action');
            $table->string('domain', 16);
            $table->string('tenant_key', 64)->nullable()->comment('Reference only, no foreign key');
            $table->string('action', 128);
            $table->string('subject_type', 128)->nullable();
            $table->string('subject_id', 64)->nullable();
            $table->json('before')->nullable()->comment('Redacted');
            $table->json('after')->nullable()->comment('Redacted');
            $table->text('reason')->nullable();
            $table->char('request_id', 26)->nullable();
            $table->char('ip_hash', 64)->nullable()->comment('HMAC-SHA256');
            $table->char('user_agent_hash', 64)->nullable()->comment('HMAC-SHA256');
            $table->boolean('sensitive_read')->default(false);

            $table->index('occurred_at');
            $table->index(['subject_type', 'subject_id']);
            $table->index(['actor_type', 'actor_id']);
            $table->index(['action', 'occurred_at']);
            $table->index(['tenant_key', 'occurred_at']);
        });

        $db = DB::connection($connection);
        foreach (['UPDATE', 'DELETE'] as $operation) {
            $name = 'audit_events_no_'.strtolower($operation);
            $db->unprepared("DROP TRIGGER IF EXISTS {$name}");
            $db->unprepared(<<<SQL
                CREATE TRIGGER {$name} BEFORE {$operation} ON audit_events FOR EACH ROW
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit_events is append-only'
                SQL);
        }
    }

    /**
     * Rolling back would delete legally retained (Category 2) history, so it is refused (security review S-6c).
     * Test databases are rebuilt with migrate:fresh, which wipes tables without calling down().
     */
    public static function drop(string $connection): void
    {
        throw new \LogicException('audit_events is legally retained (Category 2, EV-01) and is never dropped by a migration rollback.');
    }
}
