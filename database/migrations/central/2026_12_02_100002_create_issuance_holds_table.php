<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Prompt 11, Q-023 safe default (P10-F7; §8.5, §19.3, ADR 0014): "block issuance after a restore until counters are
// moved forward from external evidence". Every central backup ends with an INSERT of a hold, so restoring the central
// database always places one; code issuance stays refused until an operator checks the counters and releases it.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('issuance_holds', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('reason', 500);
            $table->string('backup_run_id', 26)->nullable()->comment('The backup whose restore placed the hold');
            $table->dateTime('placed_at', 6);
            $table->dateTime('released_at', 6)->nullable();
            $table->string('released_by', 191)->nullable()->comment('Operator display name (console)');
            $table->string('release_evidence', 1000)->nullable()->comment('External evidence the counters were checked against');
            $table->timestamps(6);

            $table->index('released_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('issuance_holds');
    }
};
