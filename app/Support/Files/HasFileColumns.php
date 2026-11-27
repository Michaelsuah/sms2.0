<?php

declare(strict_types=1);

namespace App\Support\Files;

/** Shared settings of the central and school file metadata models (§10.11.4). */
trait HasFileColumns
{
    public function getTable(): string
    {
        return 'file_objects';
    }

    /** @return array<string, string|class-string> */
    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
            'lifecycle_state' => FileLifecycle::class,
        ];
    }
}
