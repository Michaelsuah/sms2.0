<?php

declare(strict_types=1);

namespace App\Modules\TenantLifecycle\Models;

use App\Modules\Identity\Models\CentralUser;
use App\Support\Database\CentralModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A reactivation requested by the school itself (§9.10.3, OFF-03; Q-131, AfroLandTech 3 December 2026). It informs
 * AfroLandTech; the reactivation itself is done by AfroLandTech (direct, or late with a second Super Administrator,
 * D-23 / D13-2), which completes the request. AfroLandTech may decline it with a reason.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $requested_by school:<user id>
 * @property CarbonImmutable $requested_at
 * @property string $reason
 * @property string $status pending | completed | declined | expired
 * @property string|null $decided_by
 * @property CarbonImmutable|null $decided_at
 * @property string|null $decision_reason
 * @property-read CentralUser|null $decider
 */
final class SchoolReactivationRequest extends CentralModel
{
    protected $table = 'school_reactivation_requests';

    protected function casts(): array
    {
        return ['requested_at' => 'immutable_datetime', 'decided_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<CentralUser, $this> */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(CentralUser::class, 'decided_by');
    }
}
