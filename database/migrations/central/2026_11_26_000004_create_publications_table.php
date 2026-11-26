<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Publication store skeleton (PUB-05, PUB-08, §15.10, §27 Phase 0): approved public payloads only.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('publications', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('type', 64);
            $table->string('subject_type', 128);
            $table->string('subject_id', 64);
            $table->json('payload')->comment('Approved content only');
            $table->string('status', 16);
            $table->string('approved_by', 64);
            $table->dateTime('approved_at')->comment('UTC');
            $table->string('unpublished_by', 64)->nullable();
            $table->dateTime('unpublished_at')->nullable();
            $table->text('unpublish_reason')->nullable();
            $table->timestamps();

            $table->index(['type', 'status', 'approved_at']);
            $table->index(['type', 'subject_type', 'subject_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('publications');
    }
};
