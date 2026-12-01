<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Prompt 08 (FEA-01–FEA-06, §8.7, §29.A, §29.B, D-04, D-49, D-66, ADR 0011). Central feature management: the catalog,
// its dependencies, plans and their entitlements, per-school overrides, per-school activation states with their
// append-only history, and school change requests. All are §9.2 platform registry/metadata records ("feature
// activation states" belong to the tenant registry, §21.1). No school operational data is stored here: impact previews
// keep only counts, short labels and opaque references (D8-1).
// Features are referenced by their permanent key (CLAUDE.md rule 5), schools by the internal tenant_id.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('features', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('key', 64)->unique()->comment('Permanent catalog key (§8.7.1)');
            $table->string('name', 160);
            $table->string('description', 255);
            $table->string('level', 16)->comment('module | submodule | capability');
            $table->string('parent_key', 64)->nullable();
            $table->string('activation_class', 16)->comment('base (B, D-49) | central (C) | platform (P), §29.A');
            $table->string('domain', 16)->comment('platform | governance | school | public');
            $table->string('release_status', 24)->comment('in_development | pilot | generally_available | retired');
            $table->boolean('deactivatable');
            $table->string('production_gate', 16)->nullable()->comment('EV ID: refused in production while open');
            $table->json('default_permissions')->comment('Permission keys that name this feature (§8.7.1)');
            $table->json('background_jobs');
            $table->string('sections', 160);
            $table->unsignedInteger('catalog_version');
            $table->timestamps();

            $table->index('parent_key');
        });

        Schema::create('feature_dependencies', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('feature_key', 64);
            $table->string('requires_key', 64);
            $table->string('source', 16)->comment('catalog (§21/§29, not removable) | admin (§8.7.2 configured)');
            $table->char('created_by', 26)->nullable()->comment('Central user; null when seeded');
            $table->timestamps();

            $table->unique(['feature_key', 'requires_key']);
            $table->index('requires_key');
        });

        Schema::create('plans', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('key', 64)->unique()->comment('Permanent plan code; tenants.plan_ref holds it');
            $table->string('name', 120);
            $table->string('description', 255)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('plan_features', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('plan_id')->constrained('plans')->restrictOnDelete();
            $table->string('feature_key', 64);
            $table->char('added_by', 26)->nullable();
            $table->timestamps();

            $table->unique(['plan_id', 'feature_key']);
            $table->index('feature_key');
        });

        Schema::create('tenant_feature_overrides', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('feature_key', 64);
            $table->string('effect', 16)->comment('grant | withhold (§8.7.2)');
            $table->text('reason');
            $table->dateTime('starts_at');
            $table->dateTime('ends_at')->nullable()->comment('Optional end date (§8.7.2)');
            $table->char('approved_by', 26)->comment('Platform user holding features.activate');
            $table->dateTime('revoked_at')->nullable();
            $table->char('revoked_by', 26)->nullable();
            $table->text('revoke_reason')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'feature_key'], 'tfo_tenant_feature');
        });

        Schema::create('tenant_feature_states', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('feature_key', 64);
            $table->string('state', 16)->comment('active | scheduled | read_only | inactive (D-66); no row = inactive');
            $table->dateTime('activate_at')->nullable()->comment('Scheduled activation');
            $table->dateTime('deactivate_at')->nullable()->comment('Scheduled deactivation of an active feature');
            $table->string('deactivate_to', 16)->nullable()->comment('read_only | inactive');
            $table->json('scheduled_resolutions')->nullable()->comment('Pending-item resolutions decided when scheduling');
            $table->text('scheduled_reason')->nullable();
            $table->char('scheduled_by', 26)->nullable();
            $table->char('changed_by', 26)->nullable();
            $table->unsignedInteger('version')->default(0)->comment('Bumped on every change (optimistic check)');
            $table->timestamps();

            $table->unique(['tenant_id', 'feature_key']);
            $table->index(['state', 'activate_at']);
            $table->index('deactivate_at');
        });

        Schema::create('tenant_feature_state_history', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->char('tenant_id', 26);
            $table->string('feature_key', 64);
            $table->string('event', 24)->comment('changed | scheduled | schedule_cancelled | blocked | override_* | notice_sent');
            $table->string('from_state', 16)->nullable();
            $table->string('to_state', 16)->nullable();
            $table->char('actor_id', 26)->nullable()->comment('Central user; null for the scheduler');
            $table->string('actor_display', 120);
            $table->text('reason');
            $table->json('impact')->nullable()->comment('Impact preview: counts, labels and opaque references only');
            $table->json('resolutions')->nullable()->comment('Pending-item resolutions: completed / cancelled (reason) / carried');
            $table->text('notice_summary')->nullable()->comment('Plain-language notice to the school administrators');
            $table->char('batch_id', 26)->nullable()->comment('Bulk change this row belongs to');
            $table->dateTime('occurred_at');

            $table->index(['tenant_id', 'feature_key', 'occurred_at'], 'tfsh_tenant_feature_time');
            $table->index(['feature_key', 'occurred_at'], 'tfsh_feature_time');
        });

        // Append-only in the database as well as in the model (AUD-01, §8.7.4 "audit records are always retained").
        foreach (['UPDATE', 'DELETE'] as $operation) {
            $name = 'tenant_feature_state_history_no_'.strtolower($operation);
            DB::unprepared("DROP TRIGGER IF EXISTS {$name}");
            DB::unprepared(<<<SQL
                CREATE TRIGGER {$name} BEFORE {$operation} ON tenant_feature_state_history FOR EACH ROW
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'tenant_feature_state_history is append-only'
                SQL);
        }

        Schema::create('feature_change_requests', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('feature_key', 64);
            $table->string('requested_change', 16)->comment('activate | deactivate');
            $table->text('reason');
            $table->char('requested_by', 26)->comment('School user ID in that school (opaque centrally)');
            $table->string('status', 16)->comment('open | approved | declined | withdrawn');
            $table->char('decided_by', 26)->nullable();
            $table->text('decision_note')->nullable();
            $table->dateTime('decided_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index(['tenant_id', 'status']);
        });
    }

    public function down(): void
    {
        foreach (['feature_change_requests', 'tenant_feature_state_history', 'tenant_feature_states', 'tenant_feature_overrides', 'plan_features', 'plans', 'feature_dependencies', 'features'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
