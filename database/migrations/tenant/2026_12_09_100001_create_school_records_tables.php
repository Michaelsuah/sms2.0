<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Prompt 17 (ADR 0022): the rest of the base school record set (D-49, §29.B). HR base staff records (§10.10 rows 1, 2
| and 4; HR-01), classes and subjects (§10.3; CLS-01), class-subject and Class Sponsor assignments (§10.3.1; CLS-02),
| enrolment (§10.2; STU-05) and the timetable (§10.3; CLS-03).
|
| The Prompt 07 `assignments` table held class, subject and year as opaque strings with no foreign keys (register item
| "Assignment class/subject/year references", owner Prompt 17). It is replaced by two tables with real keys:
| class_subject_assignments and class_sponsor_assignments. assistant_sponsor_grants is rebuilt against the sponsor
| table. No school holds production data yet (no production deployment, rule 8), so the old rows are not carried over.
|
| Uniqueness that must hold under concurrency is enforced by the database, not only by a check in PHP:
|   - one OPEN primary sponsor per class section (generated column open_primary; §10.3.1 "exactly one");
|   - one OPEN teacher per class section and subject (generated column open_teacher);
|   - one OPEN enrolment per student and academic year (generated column open_enrolment);
|   - timetable clashes: one entry per slot for each class section, teacher and room;
|   - employee numbers are unique and come from a counter that only increases (never reused).
| Academic years and levels belong to the AcademicCalendar module, whose tables other modules never name (§9.11.6,
| ACS-06; tests/Acceptance/Prompt15/Ac4AcademicCalendarApiOnlyTest.php). Their ids are therefore indexed columns with
| no foreign key; the services check them through the AcademicCalendar API, and the tables are registered with
| CalendarReferences so that a used year is never deleted and a used level is retired, not deleted (ADR 0022 §2).
| Money: none. Codes and numbers are strings. No binary data (photos are file_objects references).
*/
return new class extends Migration
{
    public function up(): void
    {
        // ── HR base (§10.10) ───────────────────────────────────────────────────────────────────────────────────────
        Schema::create('departments', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('code', 16)->unique()->comment('Permanent short code chosen by the school');
            $table->string('name', 80)->unique();
            $table->dateTime('retired_at')->nullable()->comment('No longer used; kept for history');
            $table->timestamps();
        });

        Schema::create('employee_number_counters', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('frame', 64)->unique()->comment('The pattern with its year filled in and {SEQ} unsized, e.g. EMP-2026-{SEQ}');
            $table->unsignedInteger('next_value')->default(1)->comment('Only ever increases: an issued number is never reused');
            $table->timestamps();
        });

        Schema::create('staff', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('employee_number', 40)->unique()->comment('Server-generated from the school pattern; permanent, never reused (§10.10)');
            $table->string('first_name', 80);
            $table->string('middle_name', 80)->nullable();
            $table->string('last_name', 80);
            $table->string('sex', 8)->nullable();
            $table->date('date_of_birth')->nullable();
            $table->char('photo_file_id', 26)->nullable()->comment('tenant file_objects; HR and administrators only');
            $table->string('phone', 24)->nullable();
            $table->string('email', 191)->nullable();
            $table->string('address', 255)->nullable();
            $table->string('emergency_contact_name', 120)->nullable();
            $table->string('emergency_contact_relationship', 40)->nullable();
            $table->string('emergency_contact_phone', 24)->nullable();
            $table->string('employment_type', 24)->comment('full_time | part_time | volunteer | government_paid (§10.10)');
            $table->date('start_date');
            $table->date('end_date')->nullable()->comment('Set when the person leaves; the record stays read-only');
            $table->string('status', 16)->comment('active | left');
            $table->foreignUlid('user_id')->nullable()->unique()->comment('The school sign-in account of this person, if any')
                ->constrained('users')->restrictOnDelete();
            $table->char('created_by', 26)->nullable();
            $table->timestamps();

            $table->index(['status', 'last_name']);
        });

        Schema::create('staff_positions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('staff_id')->constrained('staff')->restrictOnDelete();
            $table->string('title', 80)->comment('For example: Mathematics teacher, Bursar');
            $table->foreignUlid('department_id')->nullable()->constrained('departments')->restrictOnDelete();
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->char('recorded_by', 26)->nullable();
            $table->timestamps();

            $table->index(['staff_id', 'ends_on']);
        });

        // ── Classes and subjects (§10.3) ───────────────────────────────────────────────────────────────────────────
        Schema::create('class_levels', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('academic_level_id')->index(); // AcademicCalendar level; no cross-module FK (§9.11.6): CalendarReferences
            $table->string('name', 40)->unique()->comment('For example: Grade 10, K-II');
            $table->unsignedSmallInteger('position')->default(0)->comment('Order from the youngest class');
            $table->boolean('is_graduating')->default(false)->comment('Graduating class, e.g. K-II or Grade 12 (§10.4.10; Prompt 22)');
            $table->dateTime('retired_at')->nullable();
            $table->timestamps();
        });

        Schema::create('class_sections', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('academic_year_id')->index(); // AcademicCalendar year; no cross-module FK (§9.11.6): CalendarReferences
            $table->foreignUlid('class_level_id')->constrained('class_levels')->restrictOnDelete();
            $table->string('name', 40)->comment('For example: Grade 10A');
            $table->unsignedSmallInteger('capacity')->nullable()->comment('Null = no limit. Full: enrolling needs a reason (D17-2)');
            $table->timestamps();

            $table->unique(['academic_year_id', 'name']);
            $table->index(['academic_year_id', 'class_level_id']);
        });

        Schema::create('subjects', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('code', 32)->unique()->comment('Permanent; the subject_ref of curriculum_subjects (P15-F4)');
            $table->string('name', 80);
            $table->dateTime('retired_at')->nullable();
            $table->timestamps();
        });

        Schema::create('subject_academic_levels', function (Blueprint $table) {
            $table->foreignUlid('subject_id')->constrained('subjects')->cascadeOnDelete();
            $table->ulid('academic_level_id')->index(); // AcademicCalendar level; no cross-module FK (§9.11.6): CalendarReferences
            $table->primary(['subject_id', 'academic_level_id']);
        });

        Schema::create('rooms', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('name', 60)->unique();
            $table->unsignedSmallInteger('capacity')->nullable();
            $table->dateTime('retired_at')->nullable();
            $table->timestamps();
        });

        // ── Assignments (§10.3, §10.3.1, §16.2) ────────────────────────────────────────────────────────────────────
        Schema::dropIfExists('assistant_sponsor_grants');
        Schema::dropIfExists('assignments');

        Schema::create('class_subject_assignments', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('academic_year_id')->index(); // AcademicCalendar year; no cross-module FK (§9.11.6): CalendarReferences
            $table->foreignUlid('class_section_id')->constrained('class_sections')->restrictOnDelete();
            $table->foreignUlid('subject_id')->constrained('subjects')->restrictOnDelete();
            $table->foreignUlid('staff_id')->constrained('staff')->restrictOnDelete();
            $table->date('effective_from');
            $table->date('effective_to')->nullable()->comment('Last day; a mid-year change ends it and starts a new one');
            $table->char('assigned_by', 26);
            $table->string('reason', 500);
            $table->char('ended_by', 26)->nullable();
            $table->string('end_reason', 500)->nullable();
            $table->unsignedTinyInteger('open_teacher')->nullable()->storedAs('IF(effective_to IS NULL, 1, NULL)');
            $table->timestamps();

            $table->unique(['class_section_id', 'subject_id', 'open_teacher'], 'one_open_teacher_per_class_subject');
            $table->index(['staff_id', 'effective_to']);
        });

        Schema::create('class_sponsor_assignments', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('academic_year_id')->index(); // AcademicCalendar year; no cross-module FK (§9.11.6): CalendarReferences
            $table->foreignUlid('class_section_id')->constrained('class_sections')->restrictOnDelete();
            $table->foreignUlid('staff_id')->constrained('staff')->restrictOnDelete();
            $table->string('type', 16)->comment('primary | assistant');
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->char('assigned_by', 26);
            $table->string('reason', 500);
            $table->char('ended_by', 26)->nullable();
            $table->string('end_reason', 500)->nullable();
            $table->unsignedTinyInteger('open_primary')->nullable()->storedAs("IF(type = 'primary' AND effective_to IS NULL, 1, NULL)");
            $table->char('open_assistant_staff', 26)->nullable()->storedAs("IF(type = 'assistant' AND effective_to IS NULL, staff_id, NULL)");
            $table->timestamps();

            $table->unique(['class_section_id', 'open_primary'], 'one_open_primary_sponsor_per_class');
            $table->unique(['class_section_id', 'open_assistant_staff'], 'one_open_assistant_row_per_person');
            $table->index(['staff_id', 'type', 'effective_to']);
        });

        Schema::create('assistant_sponsor_grants', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('class_sponsor_assignment_id')->constrained('class_sponsor_assignments')->restrictOnDelete();
            $table->string('report_type', 16)->comment('master | periodic | final');
            $table->string('action', 16)->comment('view | compile | print | download');
            $table->char('granted_by', 26);
            $table->dateTime('granted_at');
            $table->string('reason', 500);
            $table->char('revoked_by', 26)->nullable();
            $table->dateTime('revoked_at')->nullable();
            $table->string('revoke_reason', 500)->nullable();
            $table->unsignedTinyInteger('open_grant')->nullable()->storedAs('IF(revoked_at IS NULL, 1, NULL)');

            $table->index(['class_sponsor_assignment_id', 'report_type', 'action', 'revoked_at'], 'asg_active_idx');
            // One unrevoked grant per assistant, report and action, even under parallel requests (security review S17-9).
            $table->unique(['class_sponsor_assignment_id', 'report_type', 'action', 'open_grant'], 'one_open_grant');
        });

        // ── Enrolment (§10.2, §10.2.3) ─────────────────────────────────────────────────────────────────────────────
        Schema::create('enrollments', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('student_id')->constrained('students')->restrictOnDelete();
            $table->ulid('academic_year_id')->index(); // AcademicCalendar year; no cross-module FK (§9.11.6): CalendarReferences
            $table->foreignUlid('class_section_id')->constrained('class_sections')->restrictOnDelete();
            $table->string('status', 16)->comment('enrolled | moved | withdrawn | transferred | completed');
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->string('placement_reason', 500)->nullable()->comment('Required for re-entry; never an age check (§10.2.3)');
            $table->string('over_capacity_reason', 500)->nullable()->comment('Given when the section was full (D17-2)');
            $table->char('enrolled_by', 26);
            $table->char('ended_by', 26)->nullable();
            $table->string('end_reason', 500)->nullable();
            $table->unsignedTinyInteger('open_enrolment')->nullable()->storedAs('IF(effective_to IS NULL, 1, NULL)');
            $table->timestamps();

            $table->unique(['student_id', 'academic_year_id', 'open_enrolment'], 'one_open_enrolment_per_year');
            $table->index(['class_section_id', 'effective_to']);
        });

        // ── Timetable (§10.3) ──────────────────────────────────────────────────────────────────────────────────────
        Schema::create('timetable_slots', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('academic_year_id')->index(); // AcademicCalendar year; no cross-module FK (§9.11.6): CalendarReferences
            $table->unsignedTinyInteger('day_of_week')->comment('1 = Monday … 7 = Sunday (ISO-8601)');
            $table->time('starts_at');
            $table->time('ends_at');
            $table->string('label', 40)->comment('For example: Period 1, Break');
            $table->boolean('is_break')->default(false)->comment('No lessons are placed in a break');
            $table->timestamps();

            $table->unique(['academic_year_id', 'day_of_week', 'starts_at']);
        });

        Schema::create('timetable_entries', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('academic_year_id')->index(); // AcademicCalendar year; no cross-module FK (§9.11.6): CalendarReferences
            $table->foreignUlid('timetable_slot_id')->constrained('timetable_slots')->restrictOnDelete();
            $table->foreignUlid('class_section_id')->constrained('class_sections')->restrictOnDelete();
            $table->foreignUlid('subject_id')->constrained('subjects')->restrictOnDelete();
            $table->foreignUlid('staff_id')->constrained('staff')->restrictOnDelete();
            $table->foreignUlid('room_id')->nullable()->constrained('rooms')->restrictOnDelete();
            $table->char('created_by', 26);
            $table->timestamps();

            $table->unique(['timetable_slot_id', 'class_section_id'], 'clash_class');
            $table->unique(['timetable_slot_id', 'staff_id'], 'clash_teacher');
            $table->unique(['timetable_slot_id', 'room_id'], 'clash_room');
            $table->index(['academic_year_id', 'staff_id']);
        });
    }

    public function down(): void
    {
        foreach (['timetable_entries', 'timetable_slots', 'enrollments', 'assistant_sponsor_grants', 'class_sponsor_assignments',
            'class_subject_assignments', 'rooms', 'subject_academic_levels', 'subjects', 'class_sections', 'class_levels',
            'staff_positions', 'staff', 'employee_number_counters', 'departments'] as $table) {
            Schema::dropIfExists($table);
        }

        // The Prompt 07 tables as they were (opaque references).
        Schema::create('assignments', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('user_id')->constrained('users')->restrictOnDelete();
            $table->string('type', 32);
            $table->string('academic_year_ref', 64);
            $table->string('class_ref', 64);
            $table->string('subject_ref', 64)->nullable();
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->char('assigned_by', 26)->nullable();
            $table->text('reason')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'type', 'effective_to']);
            $table->index(['class_ref', 'academic_year_ref', 'type']);
        });
        Schema::create('assistant_sponsor_grants', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('assignment_id')->constrained('assignments')->restrictOnDelete();
            $table->string('report_type', 16);
            $table->string('action', 16);
            $table->char('granted_by', 26);
            $table->dateTime('granted_at');
            $table->char('revoked_by', 26)->nullable();
            $table->dateTime('revoked_at')->nullable();
            $table->index(['assignment_id', 'report_type', 'action', 'revoked_at'], 'asg_active_idx');
        });
    }
};
