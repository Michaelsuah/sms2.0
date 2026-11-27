<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Tenant registry (TEN-02, OFF-01 status, §9.3 Table 17, §9.10.7, ADR 0008). Central only.
// id is the internal tenant_id (ULID, never shown to users, §8.5). key is the permanent technical key used for the
// school's database name, storage paths and signed links. The school code (public identifier) arrives with the
// school registry in Prompts 10/12; its foreign key is added there.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table) {
            $table->ulid('id')->primary()->comment('tenant_id: internal, never shown (§8.5)');
            $table->string('key', 40)->unique()->comment('Permanent technical key; never reused');
            $table->string('school_code', 8)->nullable()->unique()->comment('FK to the school registry from Prompt 10/12');
            $table->string('status', 32)->comment('TenantStatus (§9.10.7)');
            $table->string('plan_ref', 64)->nullable()->comment('Subscription plan reference (Prompt 26)');
            $table->timestamps();

            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenants');
    }
};
