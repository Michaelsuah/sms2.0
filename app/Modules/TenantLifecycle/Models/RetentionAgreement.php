<?php

declare(strict_types=1);

namespace App\Modules\TenantLifecycle\Models;

use App\Modules\Tenancy\Models\Tenant;
use App\Support\Database\CentralModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A written agreement that gives one school other lifecycle timings than the platform defaults (D-25, §9.10.6,
 * §9.10.7). Effective only once a Platform Super Administrator other than the requester approves it.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $agreement_reference
 * @property CarbonImmutable $signed_on
 * @property int $grace_days
 * @property int $retention_days
 * @property string $status pending | approved | rejected | superseded
 * @property string $requested_by
 * @property CarbonImmutable $requested_at
 * @property string|null $decided_by
 * @property CarbonImmutable|null $decided_at
 * @property string|null $decision_reason
 * @property-read Tenant $tenant
 */
final class RetentionAgreement extends CentralModel
{
    protected $table = 'retention_agreements';

    protected function casts(): array
    {
        return [
            'signed_on' => 'immutable_date', 'grace_days' => 'integer', 'retention_days' => 'integer',
            'requested_at' => 'immutable_datetime', 'decided_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public static function approvedFor(string $tenantId): ?self
    {
        return self::query()->where('tenant_id', $tenantId)->where('status', 'approved')->latest('decided_at')->first();
    }
}
