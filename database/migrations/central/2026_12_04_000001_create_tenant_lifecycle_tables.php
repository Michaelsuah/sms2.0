<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Prompt 13 (ADR 0018): tenant lifecycle, retention, deletion approval and the tenant export workflow. Central only
// (§9.10.7 "the central platform database's tenant registry must be able to hold ..."; §19.1 "export history ... kept
// in the central platform database"). No school operational data is stored here: only dates, statuses, references,
// counts and the identities of platform staff who acted.
return new class extends Migration
{
    public function up(): void
    {
        // §9.10.7 registry fields (OFF-01). The deletion date is computed and stored when Cancelled takes effect, from
        // the timings frozen at that moment (D-20 defaults or an approved agreement, D-25).
        Schema::table('tenants', function (Blueprint $table) {
            $table->string('suspension_cause', 16)->nullable()->after('status')->comment('cancellation | non_payment (§13.5): only a cancellation starts the D-20 clock');
            $table->dateTime('cancellation_requested_at', 6)->nullable()->comment('§9.10.7 cancellation date (UTC)');
            $table->string('cancellation_requested_by', 64)->nullable()->comment('platform:<id> | school:<id> (who initiated, §9.10.1)');
            $table->string('cancellation_category', 32)->nullable();
            $table->string('cancellation_reason', 1000)->nullable();
            $table->dateTime('cancellation_effective_at', 6)->nullable()->comment('When Cancelled takes effect; withdrawable before');
            $table->dateTime('cancelled_at', 6)->nullable()->comment('Start of the D-20 clock');
            $table->unsignedSmallInteger('grace_days')->nullable()->comment('Frozen at Cancelled (D-20 default or agreement)');
            $table->unsignedSmallInteger('retention_days')->nullable();
            $table->unsignedSmallInteger('final_warning_days')->nullable();
            $table->foreignUlid('retention_agreement_id')->nullable()->comment('D-25 written agreement, when not the default');
            $table->dateTime('grace_ends_at', 6)->nullable();
            $table->dateTime('final_warning_at', 6)->nullable()->comment('scheduled_deletion_at - warning days; never moves the date');
            $table->dateTime('scheduled_deletion_at', 6)->nullable()->comment('cancelled_at + grace + retention (default day 120)');
            $table->dateTime('final_warning_sent_at', 6)->nullable();
            $table->string('archive_status', 16)->default('none')->comment('none | archived | retained_archive (§9.10.7)');
            $table->dateTime('archived_at', 6)->nullable();
            $table->string('website_status', 16)->default('online')->comment('online | holding (D-22; Prompt 33 renders the holding page)');
            $table->string('directory_status', 16)->default('listed')->comment('listed | inactive (D-22)');
            $table->dateTime('public_status_changed_at', 6)->nullable();
            $table->foreignUlid('pre_deletion_export_id')->nullable()->comment('§9.10.5 school database backup reference');
            $table->dateTime('deletion_completed_at', 6)->nullable();

            $table->index(['status', 'grace_ends_at']);
            $table->index(['status', 'final_warning_at']);
            $table->index(['status', 'scheduled_deletion_at']);
        });

        // D-25: non-default timings only by a written agreement approved by a Platform Super Administrator.
        Schema::create('retention_agreements', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('agreement_reference', 128)->comment('Reference of the signed written agreement');
            $table->date('signed_on');
            $table->unsignedSmallInteger('grace_days');
            $table->unsignedSmallInteger('retention_days')->comment('Never shorter than the final warning window');
            $table->string('status', 16)->comment('pending | approved | rejected | superseded');
            $table->foreignUlid('requested_by')->constrained('central_users')->restrictOnDelete();
            $table->dateTime('requested_at', 6);
            $table->foreignUlid('decided_by')->nullable()->comment('A Platform Super Administrator, never the requester')->constrained('central_users')->restrictOnDelete();
            $table->dateTime('decided_at', 6)->nullable();
            $table->string('decision_reason', 500)->nullable();
            $table->timestamps(6);

            $table->index(['tenant_id', 'status']);
        });

        Schema::table('tenants', function (Blueprint $table) {
            $table->foreign('retention_agreement_id')->references('id')->on('retention_agreements')->restrictOnDelete();
        });

        // D-24 stage notices to the school's administrators and Principal (and D-46 manual export notices). In-app
        // delivery is immediate (the school's offboarding page); SMS/email delivery is the Notification Engine
        // (Prompt 18), recorded as pending until then.
        Schema::create('tenant_lifecycle_notices', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('stage', 32);
            $table->json('audience')->comment('Role keys: school_administrator, principal');
            $table->boolean('export_offered')->default(false)->comment('§9.10.5 structured export offer point');
            $table->json('details')->nullable()->comment('Dates and categories only, no personal data');
            $table->string('subject_type', 64)->nullable();
            $table->string('subject_id', 26)->nullable();
            $table->string('external_delivery', 16)->comment('pending_engine | suppressed');
            $table->string('suppressed_reason', 64)->nullable();
            $table->dateTime('due_by', 6)->comment('Delivery deadline (D-46: within one business day)');
            $table->dateTime('recorded_at', 6);

            $table->index(['tenant_id', 'recorded_at']);
        });

        // D-23: reactivation once the final warning has started needs platform approval and the settlement of the
        // cancellation cause; D13-2: a different person who is a Platform Super Administrator approves.
        Schema::create('reactivation_requests', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUlid('requested_by')->constrained('central_users')->restrictOnDelete();
            $table->dateTime('requested_at', 6);
            $table->string('reason', 1000);
            $table->string('settlement_reference', 255)->comment('How the cause of cancellation was settled (D-23)');
            $table->dateTime('valid_until', 6)->comment('The scheduled deletion timestamp at request time');
            $table->string('status', 16)->comment('pending | approved | rejected | cancelled | expired');
            $table->foreignUlid('decided_by')->nullable()->constrained('central_users')->restrictOnDelete();
            $table->dateTime('decided_at', 6)->nullable();
            $table->string('decision_reason', 500)->nullable();
            $table->timestamps(6);

            $table->index(['tenant_id', 'status']);
        });

        // §9.10.4 classification registry (OFF-04): synced from the code registry (DataClassifications).
        Schema::create('data_classifications', function (Blueprint $table) {
            $table->string('object', 128)->primary()->comment('table:<name> or files:<class>');
            $table->string('kind', 8)->comment('table | files');
            $table->unsignedTinyInteger('category')->comment('1 deletable | 2 retained | 3 backup copies');
            $table->boolean('academic_record')->default(false)->comment('Deletion blocked in production while EV-01 is open');
            $table->string('module', 64);
            $table->string('description', 500);
            $table->dateTime('synced_at', 6);
        });

        // §9.10.8 deletion approval requests (OFF-06, D-21).
        Schema::create('deletion_requests', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('status', 24)->comment('raised | awaiting_approval | approved | executing | completed | failed | rejected | cancelled');
            $table->dateTime('raised_at', 6)->comment('Raised by the scheduler on the scheduled date; never executed automatically');
            $table->dateTime('scheduled_deletion_at', 6);
            $table->foreignUlid('requested_by')->nullable()->comment('The platform user who submitted it; can never approve')->constrained('central_users')->restrictOnDelete();
            $table->dateTime('requested_at', 6)->nullable();
            $table->string('request_reason', 1000)->nullable();
            $table->foreignUlid('pre_deletion_export_id')->nullable()->constrained('export_jobs')->restrictOnDelete();
            $table->json('classification_summary')->nullable()->comment('Snapshot shown to the approvers');
            $table->dateTime('approved_at', 6)->nullable();
            $table->dateTime('started_at', 6)->nullable();
            $table->dateTime('purge_started_at', 6)->nullable()->comment('Set once, just before the first row is removed; from then on the request is resumed, never failed (code review C13-1)');
            $table->json('inventory')->nullable()->comment('Rows and files per object counted BEFORE anything was removed (architecture review A-1)');
            $table->dateTime('account_locked_at', 6)->nullable()->comment('The school MySQL account was locked after a verified purge; a resumed run only completes the record');
            $table->dateTime('completed_at', 6)->nullable();
            $table->json('verification')->nullable()->comment('Post-deletion check per object');
            $table->boolean('verified')->nullable();
            $table->string('error', 500)->nullable();
            $table->timestamps(6);

            $table->index(['tenant_id', 'status']);
            $table->index('status');
        });

        Schema::create('deletion_approvals', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('deletion_request_id')->constrained('deletion_requests')->restrictOnDelete();
            $table->foreignUlid('approver_id')->constrained('central_users')->restrictOnDelete();
            $table->string('capacity', 24)->comment('super_administrator | deletion_approver (D-21)');
            $table->string('decision', 16)->comment('approved | rejected');
            $table->string('reason', 500);
            $table->dateTime('decided_at', 6);

            $table->unique(['deletion_request_id', 'approver_id']);
        });

        // §9.10.7 "Deletion audit log: immutable record of what was deleted, when, under what approval, and its
        // classification", with the data-deletion verification. Append-only (triggers).
        Schema::create('deletion_audit', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('deletion_request_id')->constrained('deletion_requests')->restrictOnDelete();
            $table->foreignUlid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('object', 128);
            $table->unsignedTinyInteger('category');
            $table->boolean('academic_record');
            $table->string('action', 24)->comment('purged | retained | retained_gate');
            $table->unsignedBigInteger('rows_before')->nullable();
            $table->unsignedBigInteger('rows_after')->nullable();
            $table->unsignedInteger('files_removed')->nullable();
            $table->boolean('verified');
            $table->json('approvals')->comment('Approver ids and capacities');
            $table->dateTime('recorded_at', 6);

            $table->index(['tenant_id', 'recorded_at']);
        });

        foreach (['deletion_audit', 'deletion_approvals'] as $tableName) {
            foreach (['UPDATE', 'DELETE'] as $operation) {
                $name = $tableName.'_no_'.strtolower($operation);
                DB::unprepared("DROP TRIGGER IF EXISTS {$name}");
                DB::unprepared(<<<SQL
                    CREATE TRIGGER {$name} BEFORE {$operation} ON {$tableName} FOR EACH ROW
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$tableName} is append-only'
                    SQL);
            }
        }

        // §19.1 export history additions (D-45, D-46). status adds pending_approval and rejected: the agent only ever
        // claims "queued" rows, and refuses a manual one without a distinct approver.
        Schema::table('export_jobs', function (Blueprint $table) {
            $table->string('reason_category', 32)->nullable()->after('reason');
            $table->boolean('notice_suppressed')->default(false)->after('reason_category')->comment('D-46 legal hold / investigation');
            $table->ulid('approval_request_id')->nullable()->after('approved_by')->comment('central_approval_requests (D-45)');
            $table->dateTime('approved_at', 6)->nullable()->after('approval_request_id');
        });

        // §19.1 "downloads, where permitted, only through short-lived, single-use links to authorized platform users"
        // and "every download" in the export history (D13-1).
        Schema::create('tenant_export_downloads', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('export_job_id')->constrained('export_jobs')->restrictOnDelete();
            $table->foreignUlid('requested_by')->constrained('central_users')->restrictOnDelete();
            $table->dateTime('requested_at', 6);
            $table->string('status', 16)->comment('requested | staging | ready | downloaded | expired | failed');
            $table->string('staged_name', 64)->nullable()->comment('<download id>.tar under the export staging directory');
            $table->unsignedBigInteger('staged_bytes')->nullable();
            $table->char('staged_sha256', 64)->nullable()->comment('SHA-256 of the encrypted bundle');
            $table->string('recipient_key_fingerprint', 64)->nullable()->comment('SHA-256 of the public key it was encrypted to');
            $table->dateTime('ready_at', 6)->nullable();
            $table->char('token_hash', 64)->nullable()->comment('SHA-256 of the single-use link token');
            $table->dateTime('link_expires_at', 6)->nullable();
            $table->dateTime('staged_expires_at', 6)->nullable();
            $table->dateTime('downloaded_at', 6)->nullable();
            $table->char('ip_hash', 64)->nullable();
            $table->string('error', 500)->nullable();
            $table->timestamps(6);

            $table->index(['status', 'requested_at']);
            $table->index('export_job_id');
        });

        // §9.10.7 "Data export record(s): log of export events (who, when, what was exported) at each offered export
        // point" for the school's structured self-service export (§9.10.5). The file itself is in the school's own
        // storage; only its reference and checksum are here.
        Schema::create('structured_exports', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('requested_by', 26)->comment('School user id (school database)');
            $table->string('offer_stage', 32)->comment('on_request | cancellation_requested | grace | final_warning');
            $table->string('status', 16)->comment('queued | running | ready | failed | expired');
            $table->json('datasets')->nullable()->comment('Dataset names and row counts');
            $table->string('file_id', 26)->nullable()->comment('School file_objects id');
            $table->char('checksum_sha256', 64)->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->dateTime('requested_at', 6);
            $table->dateTime('ready_at', 6)->nullable();
            $table->dateTime('expires_at', 6)->nullable();
            $table->unsignedInteger('downloads')->default(0);
            $table->dateTime('last_downloaded_at', 6)->nullable();
            $table->string('error', 500)->nullable();
            $table->timestamps(6);

            $table->index(['tenant_id', 'requested_at']);
            $table->index(['status', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('structured_exports');
        Schema::dropIfExists('tenant_export_downloads');
        Schema::table('export_jobs', function (Blueprint $table) {
            $table->dropColumn(['reason_category', 'notice_suppressed', 'approval_request_id', 'approved_at']);
        });
        Schema::dropIfExists('deletion_audit');
        Schema::dropIfExists('deletion_approvals');
        Schema::dropIfExists('deletion_requests');
        Schema::dropIfExists('data_classifications');
        Schema::dropIfExists('reactivation_requests');
        Schema::dropIfExists('tenant_lifecycle_notices');
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropForeign(['retention_agreement_id']);
        });
        Schema::dropIfExists('retention_agreements');
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropIndex(['status', 'grace_ends_at']);
            $table->dropIndex(['status', 'final_warning_at']);
            $table->dropIndex(['status', 'scheduled_deletion_at']);
            $table->dropColumn([
                'suspension_cause', 'cancellation_requested_at', 'cancellation_requested_by', 'cancellation_category',
                'cancellation_reason', 'cancellation_effective_at', 'cancelled_at', 'grace_days', 'retention_days',
                'final_warning_days', 'retention_agreement_id', 'grace_ends_at', 'final_warning_at', 'scheduled_deletion_at',
                'final_warning_sent_at', 'archive_status', 'archived_at', 'website_status', 'directory_status',
                'public_status_changed_at', 'pre_deletion_export_id', 'deletion_completed_at',
            ]);
        });
    }
};
