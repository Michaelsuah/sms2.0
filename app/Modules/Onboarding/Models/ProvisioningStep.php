<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Models;

use App\Support\Database\CentralModel;
use Carbon\CarbonImmutable;

/**
 * One step of a provisioning run, with its non-sensitive outcome (codes, counts, instructions). pending_hook marks a
 * step whose content arrives with a later prompt (academic structure: 15; SMS allocation: 18); it is never faked.
 *
 * @property string $id
 * @property string $provisioning_run_id
 * @property string $step
 * @property int $position
 * @property string $status
 * @property array<string, mixed>|null $detail
 * @property string|null $error
 * @property CarbonImmutable|null $started_at
 * @property CarbonImmutable|null $finished_at
 */
final class ProvisioningStep extends CentralModel
{
    public const PENDING = 'pending';

    public const RUNNING = 'running';

    public const DONE = 'done';

    public const PENDING_HOOK = 'pending_hook';

    public const FAILED = 'failed';

    protected $table = 'provisioning_steps';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['position' => 'integer', 'detail' => 'array', 'started_at' => 'immutable_datetime', 'finished_at' => 'immutable_datetime'];
    }

    public function finished(): bool
    {
        return in_array($this->status, [self::DONE, self::PENDING_HOOK], true);
    }
}
