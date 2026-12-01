<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Prompt 09 (§30.3 guided setup, ADR 0012 §6). Per school: the onboarding checklist (school profile, academic year and
// structure, classes and subjects, staff, grading and promotion rules, fees, users). Seeded at provisioning
// (SetupChecklistSeeder via alt.tenancy.seeders); an item is completed by the module that does the work. Keys are
// permanent. completed_by is the person's opaque reference, never a name.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('setup_checklist_items', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('key', 48)->unique()->comment('Permanent item key (SetupItems)');
            $table->unsignedSmallInteger('position');
            $table->string('status', 16)->default('pending')->comment('pending | done');
            $table->dateTime('completed_at')->nullable();
            $table->string('completed_by_ref', 64)->nullable()->comment('Opaque reference of the person, never a name');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('setup_checklist_items');
    }
};
