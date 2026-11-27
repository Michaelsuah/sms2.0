<?php

declare(strict_types=1);

namespace App\Support\Audit;

/**
 * Makes an Eloquent model append-only (AUD-01, §18.2). Rows can be inserted once and never changed or removed
 * through the application. The database adds a second layer: BEFORE UPDATE/DELETE triggers (ADR 0005).
 */
trait AppendOnly
{
    public static function bootAppendOnly(): void
    {
        static::updating(fn () => throw AuditImmutableException::for(static::class, 'update'));
        static::saving(function ($model) {
            if ($model->exists) {
                throw AuditImmutableException::for(static::class, 'update');
            }
        });
        static::deleting(fn () => throw AuditImmutableException::for(static::class, 'delete'));
    }

    public function newEloquentBuilder($query): AppendOnlyBuilder
    {
        return new AppendOnlyBuilder($query);
    }

    public function update(array $attributes = [], array $options = []): bool
    {
        throw AuditImmutableException::for(static::class, 'update');
    }

    public function delete(): ?bool
    {
        throw AuditImmutableException::for(static::class, 'delete');
    }

    public function forceDelete(): ?bool
    {
        throw AuditImmutableException::for(static::class, 'delete');
    }
}
