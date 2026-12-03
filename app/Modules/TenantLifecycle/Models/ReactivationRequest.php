<?php

declare(strict_types=1);

namespace App\Modules\TenantLifecycle\Models;

use App\Modules\Identity\Models\CentralUser;
use App\Support\Database\CentralModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A reactivation requested after the final deletion warning started (D-23, D13-2): it needs the settlement of the
 * cancellation cause and the approval of a Platform Super Administrator who did not request it, before the scheduled
 * deletion timestamp.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $requested_by
 * @property CarbonImmutable $requested_at
 * @property string $reason
 * @property string $settlement_reference
 * @property CarbonImmutable $valid_until
 * @property string $status pending | approved | rejected | cancelled | expired
 * @property string|null $decided_by
 * @property CarbonImmutable|null $decided_at
 * @property string|null $decision_reason
 * @property-read CentralUser $requester
 */
final class ReactivationRequest extends CentralModel
{
    protected $table = 'reactivation_requests';

    protected function casts(): array
    {
        return ['requested_at' => 'immutable_datetime', 'valid_until' => 'immutable_datetime', 'decided_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<CentralUser, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(CentralUser::class, 'requested_by');
    }
}
