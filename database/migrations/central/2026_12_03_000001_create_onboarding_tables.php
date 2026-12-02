<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

// Prompt 12 (GEO-04, GEO-05, PLT-01, PLT-02, PLT-03, TEN-09, AUZ-05; §8.2, §8.5, §9.3, §9.9, §15.7; ADR 0017). Central
// only: the onboarding profile describes the school as a platform customer (§8.5 "lives in the central platform
// database"). Personal contact data (Principal, first administrator) is stored encrypted (TEXT + SensitiveEncrypted).
// Photos are FileStore platform files (no binaries in MySQL). History tables are append-only.
return new class extends Migration
{
    public function up(): void
    {
        $list = function (string $comment): Closure {
            return function (Blueprint $table) use ($comment) {
                $table->ulid('id')->primary();
                $table->string('key', 32)->unique()->comment('Permanent key; '.$comment);
                $table->string('name', 80)->unique();
                $table->boolean('is_active')->default(true)->comment('Inactive entries stay on existing profiles but are not offered');
                $table->unsignedSmallInteger('position')->default(0);
                $table->timestamps();
            };
        };
        Schema::create('school_categories', $list('Government, Private, Mission and additions (§8.5)'));
        Schema::create('school_levels', $list('Primary, Junior High, Semi-Senior High, Senior High and additions (§8.5)'));

        // Platform-managed list content: the names the document gives (§8.5); AfroLandTech adds more on the console.
        $now = now('UTC');
        foreach (['school_categories' => ['government' => 'Government', 'private' => 'Private', 'mission' => 'Mission'],
            'school_levels' => ['primary' => 'Primary', 'junior_high' => 'Junior High', 'semi_senior_high' => 'Semi-Senior High', 'senior_high' => 'Senior High']] as $table => $rows) {
            $position = 0;
            foreach ($rows as $key => $label) {
                DB::table($table)->insert(['id' => (string) Str::ulid(), 'key' => $key, 'name' => $label, 'is_active' => true, 'position' => ++$position, 'created_at' => $now, 'updated_at' => $now]);
            }
        }

        Schema::create('onboarding_records', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('reference', 16)->unique()->comment('ONB-XXXXXXXX, shown to platform staff and the applicant');
            $table->string('status', 16)->comment('draft | submitted | approved | provisioning | provisioned | rejected');
            $table->string('source', 16)->default('platform')->comment('platform | application (Prompt 33: applications create drafts only, §15.7)');
            $table->string('school_name', 160);
            $table->foreignUlid('county_id')->nullable()->constrained('counties')->restrictOnDelete();
            $table->foreignUlid('district_id')->nullable()->constrained('districts')->restrictOnDelete();
            $table->foreignUlid('category_id')->nullable()->constrained('school_categories')->restrictOnDelete();
            $table->json('level_ids')->nullable()->comment('school_levels ids; one or more');
            $table->string('address', 255)->nullable();
            $table->decimal('latitude', 9, 6)->nullable();
            $table->decimal('longitude', 9, 6)->nullable();
            $table->unsignedInteger('estimated_enrolment')->nullable()->comment('Planning estimate only (§8.5): not enrolled, not billable');
            $table->char('operating_currency', 3)->nullable()->comment('LRD | USD (§10.6.2); chosen, never defaulted');
            $table->string('plan_key', 64)->nullable()->comment('Plan the school starts on (plans.key); null = no plan');
            $table->text('principal_name')->nullable()->comment('Encrypted');
            $table->text('principal_phone')->nullable()->comment('Encrypted');
            $table->text('principal_email')->nullable()->comment('Encrypted');
            $table->text('admin_name')->nullable()->comment('Encrypted; first School Administrator');
            $table->text('admin_email')->nullable()->comment('Encrypted');
            $table->text('admin_phone')->nullable()->comment('Encrypted');
            $table->ulid('principal_photo_file_id')->nullable()->comment('file_objects (platform file, restricted)');
            $table->ulid('school_photo_file_id')->nullable()->comment('file_objects (platform file, restricted)');
            $table->char('created_by', 26)->nullable()->comment('Central user; null for a public application');
            $table->json('editor_ids')->nullable()->comment('Every central user who created or changed the draft; none of them may decide it (D12-1, S12-2)');
            $table->char('submitted_by', 26)->nullable();
            $table->dateTime('submitted_at')->nullable();
            $table->char('decided_by', 26)->nullable();
            $table->dateTime('decided_at')->nullable();
            $table->string('decision_reason', 500)->nullable();
            $table->foreignUlid('school_id')->nullable()->unique()->constrained('schools')->restrictOnDelete();
            $table->foreignUlid('tenant_id')->nullable()->unique()->constrained('tenants')->restrictOnDelete();
            $table->timestamps();

            $table->index('status');
        });

        Schema::create('school_profiles', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('school_id')->unique()->constrained('schools')->restrictOnDelete();
            $table->foreignUlid('tenant_id')->unique()->constrained('tenants')->restrictOnDelete();
            $table->foreignUlid('onboarding_record_id')->nullable()->constrained('onboarding_records')->restrictOnDelete();
            $table->foreignUlid('category_id')->constrained('school_categories')->restrictOnDelete();
            $table->string('address', 255)->nullable();
            $table->decimal('latitude', 9, 6)->nullable();
            $table->decimal('longitude', 9, 6)->nullable();
            $table->string('location_status', 16)->default('pending')->comment('pending | verified | rejected (§8.8; verification in Prompt 14)');
            $table->unsignedInteger('estimated_enrolment')->comment('Planning estimate only (§8.5)');
            $table->char('operating_currency', 3)->comment('LRD | USD (§10.6.2)');
            $table->ulid('principal_photo_file_id')->nullable();
            $table->ulid('school_photo_file_id')->nullable();
            $table->string('public_profile_status', 16)->default('unpublished')->comment('unpublished until the school completes it and AfroLandTech moderates it (§15.6, Prompt 33)');
            $table->json('public_profile_fields')->nullable()->comment('Fields the school chooses to publish (Prompt 33)');
            $table->timestamps();
        });

        Schema::create('school_profile_levels', function (Blueprint $table) {
            $table->foreignUlid('school_profile_id')->constrained('school_profiles')->cascadeOnDelete();
            $table->foreignUlid('school_level_id')->constrained('school_levels')->restrictOnDelete();
            $table->primary(['school_profile_id', 'school_level_id']);
        });

        Schema::create('school_profile_history', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('school_profile_id')->constrained('school_profiles')->restrictOnDelete();
            $table->string('field', 40);
            $table->text('before')->nullable()->comment('Encrypted JSON (may hold personal data)');
            $table->text('after')->nullable()->comment('Encrypted JSON');
            $table->string('reason', 500);
            $table->ulid('change_request_id')->nullable();
            $table->char('changed_by', 26)->nullable();
            $table->dateTime('changed_at');

            $table->index(['school_profile_id', 'changed_at']);
        });

        Schema::create('principal_contacts', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('school_profile_id')->constrained('school_profiles')->restrictOnDelete();
            $table->text('name')->comment('Encrypted');
            $table->text('phone')->nullable()->comment('Encrypted');
            $table->text('email')->nullable()->comment('Encrypted');
            $table->date('effective_from');
            $table->date('effective_to')->nullable()->comment('Null = current Principal');
            $table->string('reason', 500);
            $table->char('recorded_by', 26)->nullable();
            $table->dateTime('created_at');

            $table->index(['school_profile_id', 'effective_to']);
        });

        Schema::create('provisioning_runs', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('onboarding_record_id')->unique()->constrained('onboarding_records')->restrictOnDelete();
            $table->string('status', 24)->comment('queued | running | failed | completed | completed_with_pending');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->char('started_by', 26)->nullable();
            $table->dateTime('started_at')->nullable();
            $table->dateTime('finished_at')->nullable();
            $table->string('last_error', 1000)->nullable()->comment('Sanitized');
            $table->timestamps();
        });

        Schema::create('provisioning_steps', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('provisioning_run_id')->constrained('provisioning_runs')->cascadeOnDelete();
            $table->string('step', 40);
            $table->unsignedTinyInteger('position');
            $table->string('status', 16)->default('pending')->comment('pending | running | done | pending_hook | failed');
            $table->json('detail')->nullable()->comment('Non-sensitive outcome (codes, counts, instructions)');
            $table->string('error', 1000)->nullable()->comment('Sanitized');
            $table->dateTime('started_at')->nullable();
            $table->dateTime('finished_at')->nullable();
            $table->timestamps();

            $table->unique(['provisioning_run_id', 'step']);
        });

        Schema::create('profile_change_requests', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('reference', 16)->unique();
            $table->foreignUlid('school_profile_id')->constrained('school_profiles')->restrictOnDelete();
            $table->foreignUlid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->string('field', 40)->comment('principal | school_name | address | category | levels | estimated_enrolment | other');
            $table->text('proposed')->comment('Encrypted JSON (a new Principal is personal data)');
            $table->string('message', 1000)->nullable();
            $table->string('status', 16)->comment('submitted | applied | declined');
            $table->string('requested_by_ref', 64)->comment('Opaque reference of the school user, never a name');
            $table->dateTime('requested_at');
            $table->char('decided_by', 26)->nullable();
            $table->dateTime('decided_at')->nullable();
            $table->string('decision_reason', 500)->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'status']);
        });

        Schema::create('support_sessions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUlid('staff_id')->constrained('central_users')->restrictOnDelete();
            $table->string('reason', 500);
            $table->dateTime('started_at');
            $table->dateTime('expires_at');
            $table->dateTime('ended_at')->nullable();
            $table->string('end_reason', 16)->nullable()->comment('ended | expired');
            $table->timestamps();

            $table->index(['staff_id', 'ended_at']);
            $table->index(['tenant_id', 'started_at']);
        });

        // D6-5 (P06-F11, P06-F17): single-use activation links for invited and factor-reset privileged accounts.
        Schema::table('central_users', function (Blueprint $table) {
            $table->boolean('activation_required')->default(false)->after('status')
                ->comment('Two-step set-up only from a session opened by a valid activation link (D6-5)');
        });
        Schema::create('central_account_activations', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('user_id')->constrained('central_users')->cascadeOnDelete();
            $table->char('token_hash', 64)->unique()->comment('HMAC-SHA256 of the single-use token');
            $table->string('purpose', 16)->comment('invitation | factor_reset');
            $table->dateTime('expires_at');
            $table->dateTime('used_at')->nullable();
            $table->dateTime('created_at');
        });

        // P10-F1: a tenant's school code is a registry school code.
        Schema::table('tenants', function (Blueprint $table) {
            $table->foreign('school_code')->references('code')->on('schools')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('tenants', fn (Blueprint $table) => $table->dropForeign(['school_code']));
        Schema::dropIfExists('central_account_activations');
        Schema::table('central_users', fn (Blueprint $table) => $table->dropColumn('activation_required'));
        foreach (['support_sessions', 'profile_change_requests', 'provisioning_steps', 'provisioning_runs', 'principal_contacts',
            'school_profile_history', 'school_profile_levels', 'school_profiles', 'onboarding_records', 'school_levels', 'school_categories'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
