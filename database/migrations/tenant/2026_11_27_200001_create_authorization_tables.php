<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Prompt 07 (AUZ-02, AUZ-03, AUZ-06, §10.3.1, §16, §16.2, D-60, ADR 0010). School authorization, per school:
// a versioned copy of the platform-defined school permission catalog, the school's own roles and grants, the generic
// assignment table (class-subject, Class Sponsor, Assistant Sponsor; populated from Prompt 17), the Assistant Sponsor
// per-report-type grants, and the school maker-checker framework. Extends the Prompt 06 role tables (ADR 0009 A2).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('permissions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('key', 96)->unique()->comment('module.action in the school catalog; permanent');
            $table->string('feature_key', 64)->comment('Module feature key (§8.7.1); evaluated by Prompt 08');
            $table->string('description', 255);
            $table->boolean('requires_mfa')->default(false)->comment('D-61 category permission (Q-073)');
            $table->boolean('segregated')->default(false)->comment('Never part of an administrator template (§16.2)');
            $table->unsignedInteger('catalog_version');
            $table->dateTime('retired_at')->nullable()->comment('Removed from the catalog: never granted or honoured');
            $table->timestamps();
        });

        Schema::table('roles', function (Blueprint $table) {
            $table->string('description', 255)->nullable()->after('name');
            $table->boolean('is_template')->default(false)->after('admin_level')->comment('Seeded from a baseline template (§16.1)');
        });

        Schema::create('role_permissions', function (Blueprint $table) {
            $table->foreignUlid('role_id')->constrained('roles')->cascadeOnDelete();
            $table->foreignUlid('permission_id')->constrained('permissions')->restrictOnDelete();
            $table->char('granted_by', 26)->nullable()->comment('Null when seeded from a template');
            $table->timestamps();

            $table->primary(['role_id', 'permission_id']);
        });

        Schema::table('user_roles', function (Blueprint $table) {
            $table->char('granted_by', 26)->nullable()->after('role_id');
        });

        // §10.3.1, §16.2: access follows the ACTIVE assignment. Class, subject and academic year are references to
        // tables built in Prompts 15/17, which add the foreign keys; until then they are opaque permanent strings.
        Schema::create('assignments', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('user_id')->constrained('users')->restrictOnDelete();
            $table->string('type', 32)->comment('class_subject | class_sponsor | assistant_sponsor');
            $table->string('academic_year_ref', 64);
            $table->string('class_ref', 64);
            $table->string('subject_ref', 64)->nullable()->comment('class_subject only');
            $table->date('effective_from');
            $table->date('effective_to')->nullable()->comment('Mid-year change ends the assignment (§10.3.1)');
            $table->char('assigned_by', 26)->nullable();
            $table->text('reason')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'type', 'effective_to']);
            $table->index(['class_ref', 'academic_year_ref', 'type']);
        });

        // §10.3.1: an Assistant Sponsor gets no sponsor privilege by default; each action is granted per report type.
        Schema::create('assistant_sponsor_grants', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('assignment_id')->constrained('assignments')->restrictOnDelete();
            $table->string('report_type', 16)->comment('master | periodic | final');
            $table->string('action', 16)->comment('view | compile | print | download');
            $table->char('granted_by', 26);
            $table->dateTime('granted_at');
            $table->char('revoked_by', 26)->nullable();
            $table->dateTime('revoked_at')->nullable();

            $table->index(['assignment_id', 'report_type', 'action', 'revoked_at'], 'asg_active_idx');
        });

        Schema::create('approval_requests', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('operation', 64)->comment('D-60 operation key (ApprovalOperation)');
            $table->string('subject_type', 64);
            $table->string('subject_id', 64);
            $table->char('payload_hash', 64)->comment('SHA-256 of the exact payload; any change invalidates approval');
            $table->string('requester_type', 16)->default('school');
            $table->char('requester_id', 26);
            $table->string('approver_permission', 96);
            $table->unsignedTinyInteger('required_approvals')->default(1);
            $table->decimal('amount', 19, 4)->nullable();
            $table->char('currency', 3)->nullable();
            $table->decimal('threshold', 19, 4)->nullable()->comment('Null = no threshold configured: always two people');
            $table->string('status', 16)->comment('pending | approved | rejected | cancelled | expired');
            $table->text('reason');
            $table->dateTime('expires_at');
            $table->dateTime('decided_at')->nullable();
            $table->dateTime('executed_at')->nullable()->comment('Set once when the approved operation runs: an approval is single use');
            $table->timestamps();

            $table->index(['operation', 'status']);
            $table->index(['subject_type', 'subject_id']);
        });

        Schema::create('approval_decisions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('approval_request_id')->constrained('approval_requests')->restrictOnDelete();
            $table->char('approver_id', 26);
            $table->string('decision', 16)->comment('approved | rejected');
            $table->text('reason')->nullable();
            $table->dateTime('decided_at', 6);

            $table->unique(['approval_request_id', 'approver_id'], 'approval_decision_once');
        });
    }

    public function down(): void
    {
        foreach (['approval_decisions', 'approval_requests', 'assistant_sponsor_grants', 'assignments', 'role_permissions'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('user_roles', fn (Blueprint $table) => $table->dropColumn('granted_by'));
        Schema::table('roles', fn (Blueprint $table) => $table->dropColumn(['description', 'is_template']));
        Schema::dropIfExists('permissions');
    }
};
