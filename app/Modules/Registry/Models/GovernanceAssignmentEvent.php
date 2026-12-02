<?php

declare(strict_types=1);

namespace App\Modules\Registry\Models;

use App\Support\Database\CentralModel;
use Carbon\CarbonImmutable;
use LogicException;

/**
 * Append-only history of governance assignments (§8.6.4 "history is kept"). One row per event: assigned, ended.
 *
 * @property string $id
 * @property string $governance_assignment_id
 * @property string $event
 * @property array<string, mixed> $snapshot
 * @property string|null $actor_id
 * @property string $reason
 * @property CarbonImmutable $occurred_at
 */
final class GovernanceAssignmentEvent extends CentralModel
{
    public $timestamps = false;

    protected $table = 'governance_assignment_history';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['snapshot' => 'array', 'occurred_at' => 'immutable_datetime'];
    }

    protected static function booted(): void
    {
        self::updating(fn () => throw new LogicException('Governance assignment history is append-only.'));
        self::deleting(fn () => throw new LogicException('Governance assignment history is append-only.'));
    }
}
