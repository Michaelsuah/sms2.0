<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Models;

use App\Support\Database\CentralModel;
use App\Support\Tenancy\TenantKey;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A school in the tenant registry (TEN-02, §9.3). $id is the internal tenant_id: it is never rendered to school or
 * public users (§8.5); the school code is the public identifier (Prompts 10/12).
 *
 * @property string $id
 * @property string $key
 * @property string|null $school_code
 * @property TenantStatus $status
 * @property string|null $plan_ref
 * @property string|null $suspension_cause cancellation | non_payment
 * @property CarbonImmutable|null $cancellation_requested_at
 * @property string|null $cancellation_requested_by
 * @property string|null $cancellation_category
 * @property string|null $cancellation_reason
 * @property CarbonImmutable|null $cancellation_effective_at
 * @property CarbonImmutable|null $cancelled_at
 * @property int|null $grace_days
 * @property int|null $retention_days
 * @property int|null $final_warning_days
 * @property string|null $retention_agreement_id
 * @property CarbonImmutable|null $grace_ends_at
 * @property CarbonImmutable|null $final_warning_at
 * @property CarbonImmutable|null $scheduled_deletion_at
 * @property CarbonImmutable|null $final_warning_sent_at
 * @property string $archive_status none | archived | retained_archive
 * @property CarbonImmutable|null $archived_at
 * @property string $website_status online | holding
 * @property string $directory_status listed | inactive
 * @property CarbonImmutable|null $public_status_changed_at
 * @property string|null $pre_deletion_export_id
 * @property CarbonImmutable|null $deletion_completed_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read TenantDatabase|null $database
 */
final class Tenant extends CentralModel
{
    protected $table = 'tenants';

    /** Only the platform layer ever sees the registry, and even there the internal id stays out of output. */
    protected $hidden = ['id'];

    /** @return array<string, string|class-string> */
    protected function casts(): array
    {
        return [
            'status' => TenantStatus::class,
            'grace_days' => 'integer',
            'retention_days' => 'integer',
            'final_warning_days' => 'integer',
            'cancellation_requested_at' => 'immutable_datetime',
            'cancellation_effective_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
            'grace_ends_at' => 'immutable_datetime',
            'final_warning_at' => 'immutable_datetime',
            'scheduled_deletion_at' => 'immutable_datetime',
            'final_warning_sent_at' => 'immutable_datetime',
            'archived_at' => 'immutable_datetime',
            'public_status_changed_at' => 'immutable_datetime',
            'deletion_completed_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /** @return HasOne<TenantDatabase, $this> */
    public function database(): HasOne
    {
        return $this->hasOne(TenantDatabase::class, 'tenant_id');
    }

    public function tenantKey(): TenantKey
    {
        return new TenantKey($this->key);
    }

    /** True once Cancelled took effect and the D-20 clock runs (not a non-payment suspension, §13.5). */
    public function isOffboarding(): bool
    {
        return $this->cancelled_at !== null && in_array($this->status, [TenantStatus::Suspended, TenantStatus::Archived, TenantStatus::PendingDeletion], true);
    }

    /** §9.10.2: the final deletion warning stage has started (days 106–120 by default). */
    public function finalWarningStarted(?CarbonImmutable $now = null): bool
    {
        return $this->final_warning_at !== null && ! $this->final_warning_at->isAfter($now ?? CarbonImmutable::now('UTC'));
    }

    public static function findByKey(string $key): ?self
    {
        return self::query()->where('key', $key)->first();
    }
}
