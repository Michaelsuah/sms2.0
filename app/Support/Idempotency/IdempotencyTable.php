<?php

declare(strict_types=1);

namespace App\Support\Idempotency;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The idempotency_keys table, shared by the central and tenant migrations (IR-03). */
final class IdempotencyTable
{
    public static function create(string $connection): void
    {
        Schema::connection($connection)->create('idempotency_keys', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('scope', 191);
            $table->string('idempotency_key', 255);
            $table->char('request_hash', 64);
            $table->string('status', 16);
            $table->unsignedSmallInteger('response_status')->nullable();
            $table->text('response_headers')->nullable()->comment('Encrypted');
            $table->longText('response_body')->nullable()->comment('Encrypted');
            $table->dateTime('expires_at')->comment('UTC');
            $table->timestamps();

            $table->unique(['scope', 'idempotency_key']);
            $table->index('expires_at');
        });
    }

    public static function drop(string $connection): void
    {
        Schema::connection($connection)->dropIfExists('idempotency_keys');
    }
}
