<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Prompt 16 (STU-01–STU-04, LID-03, LID-04; §10.2, §10.2.1, §10.2.2 B–F, §10.2.3, D-08, D-52; ADR 0021). Per school:
//  - student_id_sequences gains admission_year: one sequence per (prefix, admission year), locked FOR UPDATE inside the
//    transaction that inserts the student (no gaps, no duplicates, never reused). The Prompt 12 provisioning row
//    (admission_year null) stays as the record of the prefix at provisioning.
//  - students: core relational record; the Learner ID is a read-only reference to the central registry.
//  - student_identifiers: Learner ID / Student ID / external identifier history (re-links by a merge are appended).
//  - student_status_history: append-only lifecycle (§10.2.3).
//  - previous_school_references (§10.2.2 F), guardians + student_guardians (§10.2), custom fields (§10.2.1),
//    applicants + applicant_reviews (admissions foundation).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('student_id_sequences', function (Blueprint $table) {
            $table->unsignedSmallInteger('admission_year')->nullable()->after('prefix')
                ->comment('Full admission year; null = the provisioning record of the prefix');
            $table->dropUnique(['prefix']);
            $table->unique(['prefix', 'admission_year']);
        });

        Schema::create('students', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->char('learner_id', 17)->comment('AfroLandTech Learner ID: read-only reference (D-08)');
            $table->string('student_id', 24)->unique()->comment('CC-DD-SSSS-YY-NNNN (D-52); permanent, never reused');
            $table->unsignedSmallInteger('admission_year')->comment('Full year; YY in the Student ID');
            $table->date('admitted_on');
            $table->string('first_name', 80);
            $table->string('middle_name', 80)->nullable();
            $table->string('last_name', 80);
            $table->string('preferred_name', 80)->nullable();
            $table->string('name_key', 191)->comment('Normalized names for duplicate warnings');
            $table->date('date_of_birth');
            $table->string('sex', 8)->nullable();
            $table->char('photo_file_id', 26)->nullable()->comment('tenant file_objects; restricted (minors)');
            $table->string('status', 24)->comment('§10.2.3 lifecycle status');
            $table->dateTime('status_changed_at');
            $table->char('applicant_id', 26)->nullable()->unique()->comment('One student per application (review C16-5)');
            $table->char('registration_key', 26)->unique()->comment('Match request id: a retried registration never creates a second record');
            $table->timestamps();

            $table->index(['learner_id']);
            $table->index(['name_key', 'date_of_birth']);
            $table->index(['status', 'last_name']);
        });

        Schema::create('student_identifiers', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('student_id')->constrained('students')->restrictOnDelete();
            $table->string('kind', 16)->comment('learner_id | student_id | external');
            $table->string('value', 64);
            $table->string('authority', 120)->nullable()->comment('External identifiers: issuing authority (§10.2.2 E)');
            $table->string('verification_method', 32)->nullable();
            $table->dateTime('valid_from');
            $table->dateTime('valid_to')->nullable();
            $table->string('reason', 191)->nullable();
            $table->char('recorded_by', 26)->nullable();
            $table->dateTime('created_at');

            $table->index(['kind', 'value']);
        });

        Schema::create('student_status_history', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('student_id')->constrained('students')->restrictOnDelete();
            $table->string('from_status', 24)->nullable();
            $table->string('to_status', 24);
            $table->date('effective_on');
            $table->string('reason', 500)->nullable();
            $table->char('academic_year_id', 26)->nullable();
            $table->char('recorded_by', 26)->nullable();
            $table->dateTime('created_at');

            $table->index(['student_id', 'created_at']);
        });

        Schema::create('previous_school_references', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('student_id')->constrained('students')->restrictOnDelete();
            $table->string('school_name', 160);
            $table->string('school_code', 8)->nullable();
            $table->string('previous_student_id', 24)->nullable();
            $table->string('previous_class', 60)->nullable();
            $table->date('admitted_on')->nullable();
            $table->date('departed_on')->nullable();
            $table->string('notes', 500)->nullable();
            $table->char('document_file_id', 26)->nullable();
            $table->timestamps();
        });

        Schema::create('guardians', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('first_name', 80);
            $table->string('last_name', 80);
            $table->string('phone', 16)->comment('E.164, +231…');
            $table->string('alt_phone', 16)->nullable();
            $table->string('email', 191)->nullable();
            $table->string('address', 191)->nullable();
            $table->timestamps();

            $table->index(['phone']);
        });

        Schema::create('student_guardians', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('student_id')->constrained('students')->restrictOnDelete();
            $table->foreignUlid('guardian_id')->constrained('guardians')->restrictOnDelete();
            $table->string('relationship', 24);
            $table->boolean('is_primary')->default(false);
            $table->timestamps();

            $table->unique(['student_id', 'guardian_id']);
        });

        Schema::create('custom_field_definitions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('scope', 16)->comment('student | applicant');
            $table->string('key', 48)->comment('Permanent within the scope');
            $table->string('label', 80);
            $table->string('help_text', 191)->nullable();
            $table->string('type', 16);
            $table->boolean('required')->default(false);
            $table->unsignedSmallInteger('position')->default(0);
            $table->json('options')->nullable();
            $table->json('validation')->nullable();
            $table->boolean('active')->default(true)->comment('Retired fields keep their values');
            $table->timestamps();

            $table->unique(['scope', 'key']);
        });

        Schema::create('custom_field_values', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('definition_id')->constrained('custom_field_definitions')->restrictOnDelete();
            $table->string('owner_type', 16)->comment('student | applicant');
            $table->char('owner_id', 26);
            $table->text('value_text')->nullable();
            $table->decimal('value_number', 18, 4)->nullable()->comment('Never money');
            $table->date('value_date')->nullable();
            $table->boolean('value_bool')->nullable();
            $table->json('value_json')->nullable();
            $table->timestamps();

            $table->unique(['definition_id', 'owner_type', 'owner_id']);
            $table->index(['owner_type', 'owner_id']);
        });

        Schema::create('applicants', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('first_name', 80);
            $table->string('middle_name', 80)->nullable();
            $table->string('last_name', 80);
            $table->string('name_key', 191);
            $table->date('date_of_birth');
            $table->string('sex', 8)->nullable();
            $table->string('guardian_name', 160)->nullable();
            $table->string('guardian_phone', 16)->nullable();
            $table->char('academic_level_id', 26)->nullable();
            $table->char('academic_year_id', 26)->nullable();
            $table->string('status', 16)->comment('received | under_review | offered | accepted | rejected');
            $table->string('offer_note', 1000)->nullable()->comment('Offer letter placeholder until Prompt 27');
            $table->dateTime('decided_at')->nullable();
            $table->char('registered_student_id', 26)->nullable()->comment('students.id once registered');
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index(['name_key', 'date_of_birth']);
            $table->index(['guardian_phone']);
        });

        Schema::create('applicant_reviews', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('applicant_id')->constrained('applicants')->restrictOnDelete();
            $table->string('from_status', 16)->nullable();
            $table->string('to_status', 16);
            $table->string('note', 1000)->nullable();
            $table->char('recorded_by', 26)->nullable();
            $table->dateTime('created_at');
        });

        // Lifecycle and review history are append-only (§10.2.3, §18.2): the model refuses changes, the database too.
        $connection = Schema::getConnection();
        foreach (['student_status_history', 'applicant_reviews'] as $tableName) {
            foreach (['UPDATE', 'DELETE'] as $operation) {
                $name = $tableName.'_no_'.strtolower($operation);
                $connection->unprepared("DROP TRIGGER IF EXISTS {$name}");
                $connection->unprepared(<<<SQL
                    CREATE TRIGGER {$name} BEFORE {$operation} ON {$tableName} FOR EACH ROW
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$tableName} is append-only'
                    SQL);
            }
        }
    }

    public function down(): void
    {
        foreach (['applicant_reviews', 'applicants', 'custom_field_values', 'custom_field_definitions', 'student_guardians', 'guardians',
            'previous_school_references', 'student_status_history', 'student_identifiers', 'students'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('student_id_sequences', function (Blueprint $table) {
            $table->dropUnique(['prefix', 'admission_year']);
            $table->dropColumn('admission_year');
            $table->unique(['prefix']);
        });
    }
};
