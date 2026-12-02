<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Models;

use App\Modules\Identity\Models\CentralUser;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\Database\CentralModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A persisted AfroLandTech support session for one school (AUZ-05, §8.4 "Support access only, audited", Prompt 12
 * task 6). Time-limited, with a reason; each request inside it re-opens the school read-only until expires_at.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $staff_id
 * @property string $reason
 * @property CarbonImmutable $started_at
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $ended_at
 * @property string|null $end_reason
 * @property-read Tenant $tenant
 * @property-read CentralUser $staff
 */
final class SupportSessionRecord extends CentralModel
{
    protected $table = 'support_sessions';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['started_at' => 'immutable_datetime', 'expires_at' => 'immutable_datetime', 'ended_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** @return BelongsTo<CentralUser, $this> */
    public function staff(): BelongsTo
    {
        return $this->belongsTo(CentralUser::class, 'staff_id');
    }

    public function isOpen(?CarbonImmutable $now = null): bool
    {
        return $this->ended_at === null && $this->expires_at->isAfter($now ?? CarbonImmutable::now('UTC'));
    }
}
