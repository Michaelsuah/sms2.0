<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Prompt 18 (ADR 0023 §6; EV-10 safe interim). The FakeSmsProvider's record of what it would have sent, for local
 * development and tests only (the provider refuses to run anywhere else). Number and text are encrypted.
 */
return new class extends Migration
{
    protected $connection = 'central';

    public function up(): void
    {
        Schema::connection('central')->create('fake_sms_outbox', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('provider_message_id', 64)->unique();
            $table->string('reference', 80)->comment('Delivery id, or security:<purpose>:<id> for a security message');
            $table->text('to_encrypted');
            $table->text('text_encrypted');
            $table->boolean('priority')->default(false);
            $table->dateTime('created_at', 6);
        });
    }

    public function down(): void
    {
        Schema::connection('central')->dropIfExists('fake_sms_outbox');
    }
};
