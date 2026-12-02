<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Prompt 12 (TEN-09, PLT-02; §9.9, §10.2.2, §10.4.10, §10.6.2; ADR 0017). Per school, filled by provisioning:
//  - school_settings: the school's own settings, starting with the currency defaults (operating currency; LRD and
//    USD supported, §10.6.2). Values are JSON.
//  - document_number_patterns: default numbering pattern per document type (§10.4.10 "prefix, document-type code,
//    academic year, and running sequence"); the documents module (Prompt 27) issues numbers and the school edits them.
//  - student_id_sequences: the School-specific Student ID sequence (§10.2.2), initialised with the school's prefix;
//    no ID is issued until Prompt 16.
//  - account_activations: single-use activation links for invited and factor-reset accounts (D6-5).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('school_settings', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('key', 64)->unique();
            $table->json('value');
            $table->timestamps();
        });

        Schema::create('document_number_patterns', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('document_type', 48)->unique()->comment('Permanent document type key');
            $table->string('type_code', 8)->comment('Short code inside the number, e.g. TR for a transcript');
            $table->string('pattern', 120)->comment('Tokens: {PREFIX} {TYPE} {YEAR} {SEQ:n}');
            $table->string('prefix', 16);
            $table->boolean('is_default')->default(true)->comment('False once the school has changed it');
            $table->timestamps();
        });

        Schema::create('student_id_sequences', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('prefix', 16)->unique()->comment('CC-DD-SSSS from the school code at issue time (§10.2.2, D-52)');
            $table->unsignedInteger('next_value')->default(1)->comment('Only ever increases; never derived from counts');
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->boolean('activation_required')->default(false)->after('status')
                ->comment('Two-step set-up only from a session opened by a valid activation link (D6-5)');
        });

        Schema::create('account_activations', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('user_id')->constrained('users')->cascadeOnDelete();
            $table->char('token_hash', 64)->unique()->comment('HMAC-SHA256 of the single-use token');
            $table->string('purpose', 16)->comment('invitation | factor_reset');
            $table->dateTime('expires_at');
            $table->dateTime('used_at')->nullable();
            $table->dateTime('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_activations');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('activation_required'));
        foreach (['student_id_sequences', 'document_number_patterns', 'school_settings'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
