<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Prompt 15 (ACS-01–ACS-07; §9.11–§9.11.7, §10.3, §10.3.2, §10.4.12, §18.5, D-38, D-60; ADR 0020). Per school:
//  - academic_levels: the levels the school offers, chosen from the platform list (AcademicLevelCatalog), each with
//    its grading model type (numeric or descriptive, D-38). Promotion rules and graduation requirements are set by
//    Prompt 22; until then the references are null.
//  - academic_years: "2026/2027" with dates and status Draft → Active → Closed.
//  - academic_structures: one per academic year and level group (the levels linked in academic_structure_levels), with
//    a version that a controlled correction increments (§9.11.5). Locked by the first record that references it
//    (§9.11.4). A new year never shares a structure with another year (§9.11.3).
//  - structure_levels: the school's own labels per depth (Semester, Period, Term, Turn, Tenue, Quarter or custom).
//  - structure_nodes: the instances (Semester 1, Period 1, ...) as a tree. The deepest level holds the academic periods.
//  - final_examinations: a SEPARATE entity linked to a node, never a node itself (§9.11.2).
//  - curriculum_versions / curriculum_subjects: per level, effective from an academic year; apply to future years only.
//  - structure_correction_requests: the before/after record of a correction of a locked structure (maker-checker D-60).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('academic_levels', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('catalog_key', 32)->comment('Platform list entry (AcademicLevelCatalog); permanent');
            $table->string('name', 80)->unique()->comment('The school\'s own name for this level');
            $table->string('grading_model', 16)->comment('numeric | descriptive (§10.4.12, D-38); the engines are Prompt 20');
            $table->unsignedSmallInteger('position')->default(0);
            $table->string('promotion_rule_set_ref', 64)->nullable()->comment('Set by Prompt 22 (§10.4.8); null = not configured yet');
            $table->string('graduation_requirement_set_ref', 64)->nullable()->comment('Set by Prompt 22 (§10.4.10); null = not configured yet');
            $table->dateTime('retired_at')->nullable()->comment('No longer offered; kept for history, never deleted once used');
            $table->timestamps();
        });

        Schema::create('academic_years', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('label', 32)->unique()->comment('For example 2026/2027; permanent once Active');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('status', 16)->comment('draft | active | closed');
            $table->dateTime('activated_at')->nullable();
            $table->char('activated_by', 26)->nullable();
            $table->dateTime('closed_at')->nullable();
            $table->char('closed_by', 26)->nullable();
            $table->timestamps();

            $table->index(['status', 'starts_on']);
        });

        Schema::create('academic_structures', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('academic_year_id')->constrained('academic_years')->restrictOnDelete();
            $table->string('name', 80)->comment('For example "Main structure" or "TVET programmes"');
            $table->unsignedInteger('version')->default(1)->comment('Incremented by each applied correction (§9.11.5)');
            $table->foreignUlid('copied_from_structure_id')->nullable()->comment('Copy source only: the copy is independent (§9.11.3)')
                ->constrained('academic_structures')->nullOnDelete();
            $table->dateTime('locked_at')->nullable()->comment('Set once, by the first referencing record (§9.11.4)');
            $table->string('lock_trigger_type', 64)->nullable()->comment('Record type that locked it, e.g. attendance_record');
            $table->string('lock_trigger_ref', 64)->nullable();
            $table->timestamps();

            $table->unique(['academic_year_id', 'name']);
        });

        // The level group of a structure. A level uses at most one structure in a given year.
        Schema::create('academic_structure_levels', function (Blueprint $table) {
            $table->foreignUlid('academic_structure_id')->constrained('academic_structures')->cascadeOnDelete();
            $table->foreignUlid('academic_level_id')->constrained('academic_levels')->restrictOnDelete();
            $table->foreignUlid('academic_year_id')->constrained('academic_years')->restrictOnDelete();
            $table->timestamps();

            $table->primary(['academic_structure_id', 'academic_level_id']);
            $table->unique(['academic_year_id', 'academic_level_id'], 'one_structure_per_level_per_year');
        });

        Schema::create('structure_levels', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('academic_structure_id')->constrained('academic_structures')->cascadeOnDelete();
            $table->unsignedTinyInteger('depth')->comment('1 = top; the deepest depth holds the academic periods');
            $table->string('label', 40)->comment('School terminology: Semester, Period, Term, Turn, Tenue, Quarter or custom');
            $table->timestamps();

            $table->unique(['academic_structure_id', 'depth']);
        });

        Schema::create('structure_nodes', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('academic_structure_id')->constrained('academic_structures')->cascadeOnDelete();
            $table->foreignUlid('structure_level_id')->constrained('structure_levels')->restrictOnDelete();
            $table->foreignUlid('parent_id')->nullable()->constrained('structure_nodes')->restrictOnDelete();
            $table->unsignedSmallInteger('position')->comment('Order among siblings, from 1');
            $table->unsignedSmallInteger('sequence')->comment('Order among all nodes of the same depth in the structure, from 1');
            $table->string('label', 60);
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->timestamps();

            $table->index(['academic_structure_id', 'parent_id', 'position']);
        });

        Schema::create('final_examinations', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('academic_structure_id')->constrained('academic_structures')->cascadeOnDelete();
            $table->foreignUlid('structure_node_id')->unique()->comment('The node it belongs to, e.g. Semester 1 (§9.11.2); one per node')
                ->constrained('structure_nodes')->restrictOnDelete();
            $table->string('label', 80);
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->timestamps();
        });

        Schema::create('curriculum_versions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('academic_level_id')->constrained('academic_levels')->restrictOnDelete();
            $table->foreignUlid('effective_academic_year_id')->constrained('academic_years')->restrictOnDelete();
            $table->string('name', 80);
            $table->text('notes')->nullable();
            $table->char('created_by', 26)->nullable();
            $table->timestamps();

            $table->unique(['academic_level_id', 'effective_academic_year_id'], 'one_curriculum_per_level_and_year');
        });

        Schema::create('curriculum_subjects', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('curriculum_version_id')->constrained('curriculum_versions')->cascadeOnDelete();
            $table->string('subject_ref', 32)->comment('The school\'s permanent subject code; Prompt 17 links the subject catalog');
            $table->string('name', 80);
            $table->string('status', 16)->comment('core | optional');
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();

            $table->unique(['curriculum_version_id', 'subject_ref']);
        });

        Schema::create('structure_correction_requests', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('reference', 24)->unique()->comment('Shown to people, e.g. SC-2026-0001');
            $table->foreignUlid('academic_structure_id')->constrained('academic_structures')->restrictOnDelete();
            $table->foreignUlid('approval_request_id')->constrained('approval_requests')->restrictOnDelete();
            $table->unsignedInteger('base_version')->comment('Structure version the correction was prepared against');
            $table->json('before_config')->comment('The full previous configuration (§9.11.5)');
            $table->json('after_config')->comment('The full new configuration (§9.11.5)');
            $table->text('reason');
            $table->char('requested_by', 26);
            $table->string('requested_by_name', 120);
            $table->dateTime('requested_at');
            $table->string('status', 16)->comment('pending | applied | rejected | cancelled | expired');
            $table->char('decided_by', 26)->nullable();
            $table->string('decided_by_name', 120)->nullable();
            $table->dateTime('decided_at')->nullable();
            $table->text('decision_reason')->nullable();
            $table->dateTime('applied_at')->nullable();
            $table->unsignedInteger('applied_version')->nullable();
            $table->timestamps();

            $table->index(['academic_structure_id', 'status']);
        });
    }

    public function down(): void
    {
        foreach (['structure_correction_requests', 'curriculum_subjects', 'curriculum_versions', 'final_examinations', 'structure_nodes',
            'structure_levels', 'academic_structure_levels', 'academic_structures', 'academic_years', 'academic_levels'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
