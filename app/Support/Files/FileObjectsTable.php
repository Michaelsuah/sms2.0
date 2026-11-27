<?php

declare(strict_types=1);

namespace App\Support\Files;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The file_objects metadata table, shared by the central and tenant migrations. No binary columns. */
final class FileObjectsTable
{
    public static function create(string $connection): void
    {
        Schema::connection($connection)->create('file_objects', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('disk', 32);
            $table->string('path', 255)->unique();
            $table->string('module', 64);
            $table->string('owner_type', 128)->nullable();
            $table->string('owner_id', 64)->nullable();
            $table->string('permissions_key', 128);
            $table->char('checksum_sha256', 64);
            $table->unsignedBigInteger('size_bytes');
            $table->string('mime_type', 127);
            $table->string('extension', 10);
            $table->string('lifecycle_state', 16)->default(FileLifecycle::Active->value);
            $table->string('retention_class', 32);
            $table->string('created_by', 64)->nullable();
            $table->timestamps();

            $table->index(['owner_type', 'owner_id']);
            $table->index(['module', 'created_at']);
        });
    }

    public static function drop(string $connection): void
    {
        Schema::connection($connection)->dropIfExists('file_objects');
    }
}
