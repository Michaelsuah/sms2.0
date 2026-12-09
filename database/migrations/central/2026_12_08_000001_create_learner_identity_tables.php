<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

// Prompt 16 (LID-01–LID-04; §9.2.1 "AfroLandTech Learner Identity Registry", §10.2.2 A–G, D-08, D-52, D-60; ADR 0021).
// The central registry holds the MINIMUM identity data: never grades, attendance, finance, health, welfare, discipline,
// guardians, addresses or photos (§10.2.2 A, §9.2.1 "What it never contains").
//  - learners: ALT-YYYY-NNNNNNNN from the single learner_network counter (code_counters, locked), never reused.
//  - learner_name_variations, learner_external_ids, learner_registrations: §10.2.2 A registry fields.
//  - identity_match_requests: one per match call; a hash of the fields, never the fields (minimisation).
//  - identity_review_queue: possible duplicates flagged for a reviewer (§10.2.2 C, §16.1.1).
//  - identity_corrections: school requests and platform proposals; D-60 maker-checker through central_approval_requests.
//  - identity_merge_events: append-only history that an unmerge restores from (§10.2.2 G).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('learners', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->char('learner_id', 17)->unique()->comment('ALT-YYYY-NNNNNNNN (D-08, D-52); permanent, never reused');
            $table->unsignedInteger('sequence')->unique()->comment('The network-wide number (NNNNNNNN); unique on its own');
            $table->unsignedSmallInteger('join_year')->comment('Year the learner joined the network (informative)');
            $table->string('first_name', 80);
            $table->string('middle_name', 80)->nullable();
            $table->string('last_name', 80);
            $table->string('name_key', 191)->comment('Normalized given+family names, sorted (matching only)');
            $table->string('surname_key', 32)->comment('Phonetic key of the family name (matching only)');
            $table->date('date_of_birth');
            $table->string('sex', 8)->nullable()->comment('female | male, where recorded');
            $table->string('status', 16)->comment('active | merged | retired');
            $table->char('merged_into_id', 26)->nullable()->comment('learners.id of the surviving identity');
            $table->timestamps();

            $table->index(['date_of_birth']);
            $table->index(['name_key']);
            $table->index(['surname_key', 'date_of_birth']);
        });

        Schema::create('learner_name_variations', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('learner_id')->constrained('learners')->restrictOnDelete();
            $table->string('full_name', 191);
            $table->string('name_key', 191);
            $table->string('source', 24)->comment('registration | merge | correction');
            $table->char('merge_event_id', 26)->nullable()->comment('Set when a merge copied it (removed again by unmerge)');
            $table->dateTime('created_at');

            $table->index(['name_key']);
            $table->unique(['learner_id', 'name_key']);
        });

        Schema::create('learner_registrations', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('learner_id')->constrained('learners')->restrictOnDelete();
            $table->char('original_learner_id', 26)->nullable()->comment('Learner this registration was made under, when a merge re-linked it');
            $table->char('tenant_id', 26)->comment('School tenant reference (internal; never shown to schools)');
            $table->string('school_code', 8)->comment('The school code when the Student ID was issued');
            $table->string('student_id', 24)->nullable()->comment('School-specific Student ID; null only while pending');
            $table->unsignedSmallInteger('admission_year')->nullable();
            $table->date('admitted_on')->nullable();
            $table->date('departed_on')->nullable();
            $table->string('status', 16)->comment('pending | active | departed');
            $table->string('verification_method', 32)->nullable()->comment('How a reused identity was verified (§10.2.2 C)');
            $table->string('verification_note', 191)->nullable();
            $table->char('registration_key', 26)->comment('Match request id: a retry finds the same row');
            $table->timestamps();

            $table->unique(['tenant_id', 'registration_key']);
            $table->unique(['tenant_id', 'student_id']);
            $table->index(['student_id']);
            $table->index(['learner_id', 'status']);
        });

        Schema::create('learner_external_ids', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('learner_id')->constrained('learners')->restrictOnDelete();
            $table->string('authority', 120)->comment('Issuing authority (§10.2.2 E); no national system is assumed (EV-07)');
            $table->string('authority_key', 120);
            $table->string('number', 64);
            $table->string('number_key', 64);
            $table->string('verification_method', 32)->comment('seen_document | authority_confirmed | declared');
            $table->char('recorded_by_tenant_id', 26)->nullable();
            $table->timestamps();

            $table->unique(['authority_key', 'number_key']);
        });

        Schema::create('identity_match_requests', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->char('tenant_id', 26);
            $table->char('requested_by', 26)->comment('School user id');
            $table->char('fields_hash', 64)->comment('SHA-256 of the normalized fields; the fields themselves are not kept');
            $table->json('candidates')->comment('{reference: {learner: id, strength, reasons}}; never shown to the school');
            $table->dateTime('expires_at');
            $table->dateTime('consumed_at')->nullable();
            $table->dateTime('created_at');

            $table->index(['tenant_id', 'created_at']);
        });

        Schema::create('identity_review_queue', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('learner_id')->comment('The newly created identity')->constrained('learners')->restrictOnDelete();
            $table->foreignUlid('candidate_learner_id')->comment('The possible duplicate')->constrained('learners')->restrictOnDelete();
            $table->json('reasons')->comment('Reason codes from the matcher');
            $table->char('tenant_id', 26)->comment('School whose registration raised it');
            $table->char('match_request_id', 26)->nullable();
            $table->string('status', 16)->comment('open | dismissed | merge_proposed | merged');
            $table->string('outcome_reason', 500)->nullable();
            $table->char('decided_by', 26)->nullable();
            $table->dateTime('decided_at')->nullable();
            $table->timestamps();

            $table->unique(['learner_id', 'candidate_learner_id']);
            $table->index(['status', 'created_at']);
        });

        Schema::create('identity_corrections', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('kind', 16)->comment('correction | merge | unmerge');
            $table->string('status', 16)->comment('requested | proposed | executed | rejected | dismissed | expired | withdrawn');
            $table->foreignUlid('learner_id')->constrained('learners')->restrictOnDelete();
            $table->char('other_learner_id', 26)->nullable()->comment('Merge: the identity that is merged into learner_id');
            $table->char('merge_event_id', 26)->nullable()->comment('Unmerge: the merge it restores');
            $table->char('review_item_id', 26)->nullable();
            $table->char('requested_by_tenant_id', 26)->nullable()->comment('School that asked (§10.2.2 G "on request from a school")');
            $table->char('requested_by_school_user', 26)->nullable();
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->string('reason', 500);
            $table->string('evidence', 500)->comment('What the evidence is and where it was seen');
            $table->char('approval_request_id', 26)->nullable()->comment('central_approval_requests (D-60)');
            $table->char('proposed_by', 26)->nullable();
            $table->char('executed_by', 26)->nullable();
            $table->dateTime('executed_at')->nullable();
            $table->string('decision_reason', 500)->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index(['requested_by_tenant_id', 'status']);
        });

        Schema::create('identity_merge_events', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('kind', 16)->comment('merge | unmerge');
            $table->foreignUlid('survivor_learner_id')->constrained('learners')->restrictOnDelete();
            $table->foreignUlid('merged_learner_id')->constrained('learners')->restrictOnDelete();
            $table->char('reverses_event_id', 26)->nullable()->comment('Unmerge: the merge it undid');
            $table->char('correction_id', 26);
            $table->json('moved')->comment('Registration, external id and variation ids moved; restored by unmerge');
            $table->json('tenants')->comment('Schools whose stored reference was re-linked');
            $table->char('performed_by', 26);
            $table->char('approved_by', 26);
            $table->dateTime('occurred_at');

            $table->index(['merged_learner_id', 'kind']);
        });

        // The merge history is what an unmerge restores from (§10.2.2 G): append-only in the model and in the database.
        foreach (['UPDATE', 'DELETE'] as $operation) {
            $name = 'identity_merge_events_no_'.strtolower($operation);
            DB::unprepared("DROP TRIGGER IF EXISTS {$name}");
            DB::unprepared(<<<SQL
                CREATE TRIGGER {$name} BEFORE {$operation} ON identity_merge_events FOR EACH ROW
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'identity_merge_events is append-only'
                SQL);
        }

        // The single network Learner ID counter exists from the start (Prompt 16 concurrency test): CodeAllocator then
        // only ever locks an existing row. Creating it on first use made parallel first registrations deadlock on the
        // gap lock of the missing row. Ignored if it exists (never reset: D-08).
        DB::table('code_counters')->insertOrIgnore([
            'id' => (string) Str::ulid(), 'scope_type' => 'learner_network', 'scope_id' => 'network', 'next_value' => 1,
            'created_at' => now('UTC'), 'updated_at' => now('UTC'),
        ]);
    }

    public function down(): void
    {
        foreach (['identity_merge_events', 'identity_corrections', 'identity_review_queue', 'identity_match_requests', 'learner_external_ids', 'learner_registrations', 'learner_name_variations', 'learners'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
