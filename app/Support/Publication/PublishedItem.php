<?php

declare(strict_types=1);

namespace App\Support\Publication;

use Carbon\CarbonImmutable;

/** Read-only view of a published record, the only shape public controllers ever receive. */
final readonly class PublishedItem
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public string $id,
        public string $type,
        public string $subjectType,
        public string $subjectId,
        public array $payload,
        public CarbonImmutable $approvedAt,
    ) {}
}
