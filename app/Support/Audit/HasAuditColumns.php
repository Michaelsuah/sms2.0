<?php

declare(strict_types=1);

namespace App\Support\Audit;

/** Shared table, cast and timestamp settings of the central and school audit models. */
trait HasAuditColumns
{
    public function getTable(): string
    {
        return 'audit_events';
    }

    public function usesTimestamps(): bool
    {
        return false;
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'occurred_at' => 'immutable_datetime',
            'before' => 'array',
            'after' => 'array',
            'sensitive_read' => 'boolean',
        ];
    }
}
