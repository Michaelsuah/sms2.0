<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Prompt 13, AfroLandTech answers of 3 December 2026 (docs/decisions/2026-12-03-prompt-13-answers.md):
 *
 * - Q-134 / EV-01: a permanent, immutable deletion evidence package per executed deletion, stored centrally so it
 *   survives the school database (append-only).
 * - Q-134: the table-level manifest records whether the legal retention of each object has been verified; only
 *   verified Category 1 objects are ever purged.
 * - Q-131: a school's own reactivation request (OFF-03, §9.10.3 "the school … can request reactivation").
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('data_classifications', function (Blueprint $table) {
            $table->boolean('retention_verified')->default(false)->after('academic_record')
                ->comment('Q-134: true only when AfroLandTech verified that no legal or contractual retention applies');
        });

        Schema::create('deletion_evidence_packages', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('deletion_request_id')->unique()->constrained('deletion_requests')->restrictOnDelete();
            $table->foreignUlid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('school_code', 16);
            $table->unsignedSmallInteger('format_version');
            $table->longText('document')->comment('Canonical JSON text exactly as hashed: cancellation history, approvals, backup reference, classification, deletion manifest, deleted and retained objects, timestamps, verification, failures, final audit reference');
            $table->char('sha256', 64)->comment('SHA-256 of the canonical JSON document');
            $table->dateTime('recorded_at', 6);

            $table->index(['tenant_id', 'recorded_at']);
        });

        Schema::create('school_reactivation_requests', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('requested_by', 64)->comment('school:<user id> (an authorized school user)');
            $table->dateTime('requested_at', 6);
            $table->string('reason', 1000);
            $table->string('status', 16)->comment('pending | completed | declined | expired');
            $table->foreignUlid('decided_by')->nullable()->constrained('central_users')->restrictOnDelete();
            $table->dateTime('decided_at', 6)->nullable();
            $table->string('decision_reason', 500)->nullable();
            $table->timestamps(6);

            $table->index(['tenant_id', 'status']);
        });

        foreach (['UPDATE', 'DELETE'] as $operation) {
            $name = 'deletion_evidence_packages_no_'.strtolower($operation);
            DB::unprepared("DROP TRIGGER IF EXISTS {$name}");
            DB::unprepared(<<<SQL
                CREATE TRIGGER {$name} BEFORE {$operation} ON deletion_evidence_packages FOR EACH ROW
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'deletion_evidence_packages is append-only'
                SQL);
        }
    }

    public function down(): void
    {
        foreach (['update', 'delete'] as $operation) {
            DB::unprepared("DROP TRIGGER IF EXISTS deletion_evidence_packages_no_{$operation}");
        }
        Schema::dropIfExists('school_reactivation_requests');
        Schema::dropIfExists('deletion_evidence_packages');
        Schema::table('data_classifications', function (Blueprint $table) {
            $table->dropColumn('retention_verified');
        });
    }
};
