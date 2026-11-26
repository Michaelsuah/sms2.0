<?php

declare(strict_types=1);

namespace App\Support\Idempotency;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;

/**
 * Shared settings of the central and school idempotency models (IR-03).
 *
 * @property string $id
 * @property string $scope
 * @property string $idempotency_key
 * @property string $request_hash
 * @property IdempotencyStatus $status
 * @property int|null $response_status
 * @property array<string, string>|null $response_headers
 * @property string|null $response_body
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $updated_at
 */
trait IdempotencyRecord
{
    use MassPrunable;

    public function getTable(): string
    {
        return 'idempotency_keys';
    }

    /** Expired keys are removed by the scheduled model:prune command (routes/console.php). */
    public function prunable(): Builder
    {
        return static::query()->where('expires_at', '<', now('UTC'));
    }

    /** @return array<string, string|class-string> */
    protected function casts(): array
    {
        return [
            'status' => IdempotencyStatus::class,
            'response_status' => 'integer',
            'response_headers' => 'encrypted:array',
            'response_body' => 'encrypted',
            'expires_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }
}
