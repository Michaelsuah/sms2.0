<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Prompt 11 (ADR 0014): backup, tenant export and restore records (BAK-01, BAK-02, EXP-01, §19, §19.1, §19.3).
// They are platform records (§19.1 "Export history ... kept in the central platform database (Section 9.2)").
// The backup agent (infra/backup, MySQL account alt_backup) inserts backup_runs and scheduled export_jobs and updates
// the state columns; the application creates restore_drills and system-triggered export_jobs. These tables are the only
// interface between the application and the agent. No school data and no credential is ever stored here.
return new class extends Migration
{
    public function up(): void
    {
        // One row per backup execution of one database (central or one school), one binlog shipment, or one file run.
        Schema::create('backup_runs', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('kind', 16)->comment('central | tenant | binlog | files');
            $table->string('trigger', 16)->comment('scheduled | pre_deployment | pre_deletion | manual');
            $table->foreignUlid('tenant_id')->nullable()->comment('Only for kind=tenant')->constrained('tenants')->restrictOnDelete();
            $table->string('database_name', 64)->nullable()->comment('Exactly one database per run (§19.1)');
            $table->string('status', 16)->comment('running | succeeded | failed | expired');
            $table->dateTime('started_at', 6)->comment('UTC');
            $table->dateTime('finished_at', 6)->nullable()->comment('UTC');
            $table->unsignedInteger('duration_ms')->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable()->comment('Plain artefact size before encryption');
            $table->unsignedBigInteger('stored_bytes')->nullable()->comment('Bytes added to the encrypted repository');
            $table->unsignedBigInteger('db_size_bytes')->nullable()->comment('information_schema size at backup time (§19.2.4)');
            $table->char('checksum_sha256', 64)->nullable()->comment('SHA-256 of the plain artefact');
            $table->string('snapshot_id', 64)->nullable()->comment('restic snapshot ID in the off-server repository');
            $table->string('repository', 64)->nullable()->comment('Repository label, never a URL or credential');
            $table->string('binlog_file', 64)->nullable()->comment('Dump: binlog coordinates; binlog: last shipped file');
            $table->unsignedBigInteger('binlog_position')->nullable();
            $table->dateTime('last_event_at', 6)->nullable()->comment('binlog: newest event shipped (RPO evidence)');
            $table->string('host', 64)->nullable()->comment('Agent host name');
            $table->string('error', 500)->nullable()->comment('Sanitized; never credentials');
            $table->dateTime('expired_at', 6)->nullable()->comment('Set when retention removed the snapshot');
            $table->timestamps(6);

            $table->index(['kind', 'database_name', 'started_at']);
            $table->index(['status', 'started_at']);
        });

        // §19.1 tenant export pipeline: one school per export; scheduled, pre-deletion and (from Prompt 13) manual.
        Schema::create('export_jobs', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('tenant_id')->comment('Exactly one school (§19.1)')->constrained('tenants')->restrictOnDelete();
            $table->string('trigger', 16)->comment('scheduled | pre_deletion | manual (manual needs D-45 approval, Prompt 13)');
            $table->boolean('include_files')->default(false)->comment('Also the school file storage (§19.1 Contents)');
            $table->foreignUlid('requested_by')->nullable()->comment('Null for system triggers')->constrained('central_users')->restrictOnDelete();
            $table->foreignUlid('approved_by')->nullable()->comment('D-45, Prompt 13')->constrained('central_users')->restrictOnDelete();
            $table->string('reason', 500)->nullable()->comment('Mandatory for manual exports (§19.1)');
            $table->string('status', 16)->comment('queued | running | succeeded | failed | expired');
            $table->dateTime('started_at', 6)->nullable();
            $table->dateTime('finished_at', 6)->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->char('checksum_sha256', 64)->nullable();
            $table->string('storage_ref', 128)->nullable()->comment('repository label + snapshot ID');
            $table->foreignUlid('backup_run_id')->nullable()->constrained('backup_runs')->restrictOnDelete();
            $table->foreignUlid('files_backup_run_id')->nullable()->constrained('backup_runs')->restrictOnDelete();
            $table->dateTime('expires_at', 6)->nullable()->comment('Shorter expiry for manual exports (§19.1 Retention)');
            $table->dateTime('expired_at', 6)->nullable()->comment('Deletion recorded in the export history');
            $table->string('error', 500)->nullable();
            $table->timestamps(6);

            $table->index(['status', 'created_at']);
            $table->index(['tenant_id', 'created_at']);
        });

        // §19.3 restore testing: every restore into an isolated database, with timings, checks and the verdict.
        Schema::create('restore_drills', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUlid('requested_by')->nullable()->comment('Null when run from the console')->constrained('central_users')->restrictOnDelete();
            $table->string('reason', 500);
            $table->dateTime('point_in_time', 6)->nullable()->comment('UTC, inclusive; null = latest shipped binlog');
            $table->string('target_database', 64)->unique()->comment('Always alt_restore_*: never a live database');
            $table->boolean('verify_others')->default(false)->comment('Checksum every other database before and after');
            $table->string('status', 16)->comment('requested | restoring | restored | verified | failed | cleaned');
            $table->foreignUlid('source_backup_run_id')->nullable()->constrained('backup_runs')->restrictOnDelete();
            $table->unsignedSmallInteger('binlog_files_applied')->nullable();
            $table->dateTime('last_event_at', 6)->nullable()->comment('Newest binlog event applied');
            $table->dateTime('started_at', 6)->nullable();
            $table->dateTime('restored_at', 6)->nullable();
            $table->dateTime('verified_at', 6)->nullable();
            $table->unsignedInteger('restore_seconds')->nullable()->comment('Agent: start to restored');
            $table->unsignedInteger('total_seconds')->nullable()->comment('Request to verified (compared with the RTO)');
            $table->unsignedInteger('rpo_window_seconds')->nullable()->comment('Latest restores: request time minus last event');
            $table->json('checksums')->nullable()->comment('Per-table row count and CHECKSUM TABLE of the restored copy');
            $table->boolean('checksums_match')->nullable()->comment('Compared with an expected set, when one was given');
            $table->boolean('others_unchanged')->nullable();
            $table->boolean('smoke_login_ok')->nullable();
            $table->json('verification')->nullable()->comment('Verifier details (no personal data)');
            $table->string('error', 500)->nullable();
            $table->timestamps(6);

            $table->index(['tenant_id', 'created_at']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('restore_drills');
        Schema::dropIfExists('export_jobs');
        Schema::dropIfExists('backup_runs');
    }
};
