<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Prompt 07 (AUZ-01, AUZ-02, AUZ-05, AUZ-06, §16, §16.1.1, §16.3, §18.5, D-03, D-60, ADR 0010). Central authorization:
// the platform and governance permission catalogs (§16 "the permission catalog itself is platform-level"), their
// role-permission grants, and the central maker-checker framework. Extends (never recreates) the Prompt 06 role tables
// (ADR 0009 A2). Names carry the central_ prefix: a school database has its own `permissions` and `approval_requests`
// tables, and tests/Arch/CentralTableAllowListTest.php forbids the same name in both places.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('central_permissions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('domain', 16)->comment('platform | governance (§16.3)');
            $table->string('key', 96)->comment('module.action within the domain; permanent');
            $table->string('feature_key', 64)->comment('Module feature key (§8.7.1); evaluated by Prompt 08');
            $table->string('description', 255);
            $table->boolean('requires_mfa')->default(true)->comment('Always true centrally (D-61)');
            $table->boolean('segregated')->default(false)->comment('Never part of an administrator template (§16.2)');
            $table->unsignedInteger('catalog_version');
            $table->dateTime('retired_at')->nullable()->comment('Removed from the catalog: never granted or honoured');
            $table->timestamps();

            $table->unique(['domain', 'key']);
        });

        Schema::table('central_roles', function (Blueprint $table) {
            $table->string('description', 255)->nullable()->after('name');
            $table->boolean('is_template')->default(false)->after('admin_level')->comment('Seeded from the platform role templates');
        });

        Schema::create('central_role_permissions', function (Blueprint $table) {
            $table->foreignUlid('role_id')->constrained('central_roles')->cascadeOnDelete();
            $table->foreignUlid('permission_id')->constrained('central_permissions')->restrictOnDelete();
            $table->char('granted_by', 26)->nullable()->comment('Null when seeded from a template');
            $table->timestamps();

            $table->primary(['role_id', 'permission_id']);
        });

        Schema::table('central_user_roles', function (Blueprint $table) {
            $table->char('granted_by', 26)->nullable()->after('role_id');
        });

        Schema::create('central_approval_requests', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('operation', 64)->comment('D-60 operation key (ApprovalOperation)');
            $table->string('subject_type', 64);
            $table->string('subject_id', 64);
            $table->char('payload_hash', 64)->comment('SHA-256 of the exact payload; any change invalidates approval');
            $table->string('requester_type', 16)->comment('platform | governance');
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

        Schema::create('central_approval_decisions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('approval_request_id')->constrained('central_approval_requests')->restrictOnDelete();
            $table->char('approver_id', 26);
            $table->string('decision', 16)->comment('approved | rejected');
            $table->text('reason')->nullable();
            $table->dateTime('decided_at', 6);

            $table->unique(['approval_request_id', 'approver_id'], 'approval_decision_once');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('central_approval_decisions');
        Schema::dropIfExists('central_approval_requests');
        Schema::table('central_user_roles', fn (Blueprint $table) => $table->dropColumn('granted_by'));
        Schema::dropIfExists('central_role_permissions');
        Schema::table('central_roles', fn (Blueprint $table) => $table->dropColumn(['description', 'is_template']));
        Schema::dropIfExists('central_permissions');
    }
};
