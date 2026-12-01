<?php

declare(strict_types=1);

namespace App\Modules\Authorization\Models\Concerns;

/** Shared behaviour of the central and school permission catalog rows (ADR 0010). */
trait PermissionRecord
{
    public function initializePermissionRecord(): void
    {
        $this->mergeCasts([
            'requires_mfa' => 'boolean',
            'segregated' => 'boolean',
            'catalog_version' => 'integer',
            'retired_at' => 'immutable_datetime',
        ]);
    }

    public function isRetired(): bool
    {
        return $this->getAttribute('retired_at') !== null;
    }
}
