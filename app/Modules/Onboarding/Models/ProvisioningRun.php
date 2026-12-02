<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Models;

use App\Support\Database\CentralModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One provisioning run per onboarding record (Prompt 12 task 4). Retrying resumes the same run: finished steps are
 * skipped, so each step runs at most once to completion.
 *
 * @property string $id
 * @property string $onboarding_record_id
 * @property string $status
 * @property int $attempts
 * @property string|null $started_by
 * @property CarbonImmutable|null $started_at
 * @property CarbonImmutable|null $finished_at
 * @property string|null $last_error
 * @property CarbonImmutable $updated_at
 * @property-read OnboardingRecord $record
 * @property-read Collection<int, ProvisioningStep> $steps
 */
final class ProvisioningRun extends CentralModel
{
    public const QUEUED = 'queued';

    public const RUNNING = 'running';

    public const FAILED = 'failed';

    public const COMPLETED = 'completed';

    public const COMPLETED_WITH_PENDING = 'completed_with_pending';

    protected $table = 'provisioning_runs';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['attempts' => 'integer', 'started_at' => 'immutable_datetime', 'finished_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<OnboardingRecord, $this> */
    public function record(): BelongsTo
    {
        return $this->belongsTo(OnboardingRecord::class, 'onboarding_record_id');
    }

    /** @return HasMany<ProvisioningStep, $this> */
    public function steps(): HasMany
    {
        return $this->hasMany(ProvisioningStep::class)->orderBy('position');
    }

    public function finished(): bool
    {
        return in_array($this->status, [self::COMPLETED, self::COMPLETED_WITH_PENDING], true);
    }

    public function label(): string
    {
        return match ($this->status) {
            self::QUEUED => 'Waiting to start',
            self::RUNNING => 'Setting up',
            self::FAILED => 'Stopped — can be resumed',
            self::COMPLETED => 'Set up',
            self::COMPLETED_WITH_PENDING => 'Set up (some steps open later)',
            default => $this->status,
        };
    }
}
