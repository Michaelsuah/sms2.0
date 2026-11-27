<?php

declare(strict_types=1);

use App\Modules\Identity\Models\CentralUser;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Prompt 06 (§18.5, D-61, SEC-01): second factors of central identities; the TOTP secret is encrypted.
// Kept in its own migration, with the user table named through its model, so the encrypted secret column is
// attributed to this table only (tests/Arch/SensitiveFieldsTest.php reads migrations file by file).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('central_mfa_factors', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('user_id')->constrained((new CentralUser)->getTable())->cascadeOnDelete();
            $table->string('type', 8)->comment('totp | sms');
            $table->text('totp_secret')->nullable()->comment('SensitiveEncrypted (§18.5)');
            $table->dateTime('confirmed_at')->nullable();
            $table->unsignedBigInteger('last_used_timestep')->nullable()->comment('TOTP replay protection');
            $table->char('pending_code_hash', 64)->nullable()->comment('HMAC of the SMS code');
            $table->dateTime('pending_code_expires_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('central_mfa_factors');
    }
};
