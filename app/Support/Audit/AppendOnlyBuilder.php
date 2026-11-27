<?php

declare(strict_types=1);

namespace App\Support\Audit;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Query builder for append-only models. Bulk updates and deletes never reach the database.
 *
 * @template TModel of Model
 *
 * @extends Builder<TModel>
 */
final class AppendOnlyBuilder extends Builder
{
    public function update(array $values): int
    {
        throw AuditImmutableException::for($this->model::class, 'update');
    }

    public function upsert(array $values, $uniqueBy, $update = null): int
    {
        throw AuditImmutableException::for($this->model::class, 'upsert');
    }

    public function increment($column, $amount = 1, array $extra = []): int
    {
        throw AuditImmutableException::for($this->model::class, 'increment');
    }

    public function decrement($column, $amount = 1, array $extra = []): int
    {
        throw AuditImmutableException::for($this->model::class, 'decrement');
    }

    public function delete(): mixed
    {
        throw AuditImmutableException::for($this->model::class, 'delete');
    }

    public function forceDelete(): mixed
    {
        throw AuditImmutableException::for($this->model::class, 'delete');
    }

    public function truncate(): void
    {
        throw AuditImmutableException::for($this->model::class, 'truncate');
    }
}
