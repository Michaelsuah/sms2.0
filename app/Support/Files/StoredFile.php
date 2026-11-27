<?php

declare(strict_types=1);

namespace App\Support\Files;

/** What a caller asks FileStore to store. */
final readonly class StoredFile
{
    public function __construct(
        public string $module,
        public string $extension,
        public string $permissionsKey,
        public string $retentionClass,
        public ?string $ownerType = null,
        public ?string $ownerId = null,
    ) {}
}
