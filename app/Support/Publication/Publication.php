<?php

declare(strict_types=1);

namespace App\Support\Publication;

use App\Support\Database\CentralModel;
use Carbon\CarbonImmutable;

/**
 * An approved public record (PUB-05, PUB-08, §15.10). Only approved payloads are stored here; public pages read
 * nothing else. Every publication records who approved it and when; any item can be unpublished.
 *
 * @property string $id
 * @property string $type
 * @property string $subject_type
 * @property string $subject_id
 * @property array<string, mixed> $payload
 * @property PublicationStatus $status
 * @property string $approved_by
 * @property CarbonImmutable $approved_at
 * @property string|null $unpublished_by
 * @property CarbonImmutable|null $unpublished_at
 * @property string|null $unpublish_reason
 */
final class Publication extends CentralModel
{
    /** @return array<string, string|class-string> */
    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'status' => PublicationStatus::class,
            'approved_at' => 'immutable_datetime',
            'unpublished_at' => 'immutable_datetime',
        ];
    }
}
