<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Prompt 14 (MAP-01, MAP-02, §8.5 "Version 1.3 location update", §8.8.2, D-62). CENTRAL database only: coordinates
 * are centrally owned onboarding data and never authoritative in a school database (§8.5).
 *
 * - school_profiles keeps the location IN FORCE (the single school-location registry, §8.8.2 "no second registry").
 *   school_locations holds every capture or correction submitted for verification; a capture never overwrites a
 *   verified location until a different person verifies it (Table 13, D-60).
 * - school_location_history is append-only: every previous coordinate, reviewer, timestamp and reason (§8.8.2).
 * - location_correction_requests: a school's own proposal (new coordinates, reason, optional photo).
 * - map_releases: versioned, checksummed base-map releases prepared off-server (D-62, §8.8.3).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('onboarding_records', function (Blueprint $table) {
            $table->string('location_method', 16)->nullable()->after('longitude')->comment('device | pin | manual (§8.8.2)');
            $table->decimal('location_accuracy_m', 8, 1)->nullable()->after('location_method')->comment('Reported device accuracy in metres');
        });

        Schema::create('school_locations', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('school_profile_id')->constrained('school_profiles')->restrictOnDelete();
            $table->decimal('latitude', 9, 6);
            $table->decimal('longitude', 9, 6);
            $table->string('method', 16)->comment('device | pin | manual (§8.8.2)');
            $table->decimal('accuracy_m', 8, 1)->nullable()->comment('Reported device accuracy in metres; null for pin and manual');
            $table->string('source', 16)->comment('platform | school | onboarding');
            $table->string('captured_by_domain', 16)->comment('platform | school (the maker, D-60)');
            $table->string('captured_by', 26)->comment('Identity id of the maker in its domain');
            $table->ulid('captured_by_tenant_id')->nullable()->comment('The school of a school maker');
            $table->json('contributor_ids')->nullable()->comment('Platform people who also entered the coordinates (onboarding editors): none of them may verify');
            $table->dateTime('captured_at')->comment('When the location was taken (device time for offline captures, §14.7)');
            $table->dateTime('submitted_at');
            $table->boolean('offline')->default(false);
            $table->string('status', 16)->default('pending')->comment('pending | verified | rejected | superseded | expired | withdrawn');
            $table->ulid('approval_request_id')->nullable()->comment('central_approval_requests (D-60 LocationVerification)');
            $table->ulid('decided_by')->nullable();
            $table->dateTime('decided_at')->nullable();
            $table->text('decision_reason')->nullable();
            $table->json('checks')->nullable()->comment('Validation warnings shown to the maker and the verifier');
            $table->string('note', 500)->nullable();
            $table->ulid('photo_file_id')->nullable()->comment('file_objects (platform file, restricted)');
            $table->timestamps();

            $table->index(['school_profile_id', 'status']);
            $table->index('status');
        });

        Schema::create('school_location_history', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('school_profile_id')->constrained('school_profiles')->restrictOnDelete();
            $table->foreignUlid('school_location_id')->nullable()->constrained('school_locations')->restrictOnDelete();
            $table->string('event', 32)->comment('captured | correction_proposed | verified | rejected | superseded | expired | withdrawn');
            $table->decimal('from_latitude', 9, 6)->nullable();
            $table->decimal('from_longitude', 9, 6)->nullable();
            $table->decimal('to_latitude', 9, 6)->nullable();
            $table->decimal('to_longitude', 9, 6)->nullable();
            $table->string('from_status', 16)->nullable();
            $table->string('to_status', 16)->nullable();
            $table->string('actor_domain', 16);
            $table->string('actor_id', 26)->nullable();
            $table->text('reason')->nullable();
            $table->dateTime('occurred_at');

            $table->index(['school_profile_id', 'occurred_at']);
        });

        Schema::create('location_correction_requests', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('school_profile_id')->constrained('school_profiles')->restrictOnDelete();
            $table->foreignUlid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUlid('school_location_id')->unique()->constrained('school_locations')->restrictOnDelete();
            $table->string('requested_by', 26)->comment('School user id in the school database of tenant_id');
            $table->text('reason');
            $table->ulid('photo_file_id')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'created_at']);
        });

        Schema::create('map_releases', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('version', 64)->unique()->comment('Directory name under storage/maps/');
            $table->string('environment', 16)->comment('development | production; a development release is never public');
            $table->string('source', 255)->comment('Dataset and where it came from');
            $table->date('source_date');
            $table->string('tool', 255)->comment('Off-server build tool and version');
            $table->unsignedBigInteger('size_bytes');
            $table->char('sha256', 64)->comment('SHA-256 of the release manifest (which lists every file and its SHA-256)');
            $table->json('files');
            $table->string('attribution', 500);
            $table->text('licence_notes');
            $table->string('backup_requirement', 500);
            $table->string('status', 16)->default('registered')->comment('registered | active | retired');
            $table->string('previous_version', 64)->nullable()->comment('The release this one replaced (rollback target)');
            $table->ulid('registered_by')->nullable();
            $table->dateTime('registered_at');
            $table->ulid('activated_by')->nullable();
            $table->dateTime('activated_at')->nullable();
            $table->dateTime('retired_at')->nullable();
            $table->timestamps();

            $table->index('status');
        });

        foreach (['UPDATE', 'DELETE'] as $operation) {
            $name = 'school_location_history_no_'.strtolower($operation);
            DB::unprepared("DROP TRIGGER IF EXISTS {$name}");
            DB::unprepared(<<<SQL
                CREATE TRIGGER {$name} BEFORE {$operation} ON school_location_history FOR EACH ROW
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'school_location_history is append-only'
            SQL);
        }
    }

    public function down(): void
    {
        foreach (['update', 'delete'] as $operation) {
            DB::unprepared("DROP TRIGGER IF EXISTS school_location_history_no_{$operation}");
        }
        Schema::dropIfExists('map_releases');
        Schema::dropIfExists('location_correction_requests');
        Schema::dropIfExists('school_location_history');
        Schema::dropIfExists('school_locations');
        Schema::table('onboarding_records', function (Blueprint $table) {
            $table->dropColumn(['location_method', 'location_accuracy_m']);
        });
    }
};
