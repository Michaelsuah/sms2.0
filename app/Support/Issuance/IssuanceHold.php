<?php

declare(strict_types=1);

namespace App\Support\Issuance;

use App\Support\Database\CentralModel;
use Carbon\CarbonImmutable;

/**
 * A hold on issuing permanent identifiers after a restore (Q-023 safe default; §8.5 "never reused"; ADR 0014).
 *
 * @property string $id
 * @property string $reason
 * @property string|null $backup_run_id
 * @property CarbonImmutable $placed_at
 * @property CarbonImmutable|null $released_at
 * @property string|null $released_by
 * @property string|null $release_evidence
 */
final class IssuanceHold extends CentralModel
{
    protected $table = 'issuance_holds';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['placed_at' => 'immutable_datetime', 'released_at' => 'immutable_datetime'];
    }
}
