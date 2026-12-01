<?php

declare(strict_types=1);

namespace App\Modules\FeatureManagement\Models;

use App\Modules\FeatureManagement\Runtime\FeatureState;
use App\Support\Audit\AppendOnly;
use App\Support\Database\CentralModel;
use Carbon\CarbonImmutable;

/**
 * One row of the append-only activation history (§8.7.2 "view activation history", §8.7.4). Also protected by
 * database triggers. impact/resolutions hold counts, short labels and opaque references only (D8-1).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $feature_key
 * @property string $event
 * @property FeatureState|null $from_state
 * @property FeatureState|null $to_state
 * @property string|null $actor_id
 * @property string $actor_display
 * @property string $reason
 * @property array<string, mixed>|null $impact
 * @property array<string, mixed>|null $resolutions
 * @property string|null $notice_summary
 * @property string|null $batch_id
 * @property CarbonImmutable $occurred_at
 */
final class TenantFeatureStateChange extends CentralModel
{
    use AppendOnly;

    public const CHANGED = 'changed';

    public const SCHEDULED = 'scheduled';

    public const SCHEDULE_CANCELLED = 'schedule_cancelled';

    public const BLOCKED = 'blocked';

    public const OVERRIDE_GRANTED = 'override_granted';

    public const OVERRIDE_WITHHELD = 'override_withheld';

    public const OVERRIDE_REVOKED = 'override_revoked';

    public const NOTICE_SENT = 'notice_sent';

    protected $table = 'tenant_feature_state_history';

    public $timestamps = false;

    protected $guarded = ['id'];

    /** @return array<string, string|class-string> */
    protected function casts(): array
    {
        return [
            'from_state' => FeatureState::class,
            'to_state' => FeatureState::class,
            'impact' => 'array',
            'resolutions' => 'array',
            'occurred_at' => 'immutable_datetime',
        ];
    }
}
