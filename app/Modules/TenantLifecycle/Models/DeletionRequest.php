<?php

declare(strict_types=1);

namespace App\Modules\TenantLifecycle\Models;

use App\Modules\Backup\Models\ExportJob;
use App\Modules\Identity\Models\CentralUser;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\Database\CentralModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A permanent deletion request for one school (§9.10.8, OFF-06, D-21). Raised by the scheduler on the scheduled
 * deletion date, submitted by a platform user (the requester), approved by a Platform Super Administrator AND a
 * different holder of tenant.approve_deletion (neither the requester), and executed only after the pre-deletion
 * backup (§9.10.5) succeeded.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $status raised | awaiting_approval | approved | executing | completed | failed | rejected | cancelled
 * @property CarbonImmutable $raised_at
 * @property CarbonImmutable $scheduled_deletion_at
 * @property string|null $requested_by
 * @property CarbonImmutable|null $requested_at
 * @property string|null $request_reason
 * @property string|null $pre_deletion_export_id
 * @property array<string, mixed>|null $classification_summary
 * @property CarbonImmutable|null $approved_at
 * @property CarbonImmutable|null $started_at
 * @property CarbonImmutable|null $purge_started_at
 * @property array<string, array{rows?: int, files?: int}>|null $inventory
 * @property CarbonImmutable|null $account_locked_at
 * @property CarbonImmutable|null $completed_at
 * @property array<string, mixed>|null $verification
 * @property bool|null $verified
 * @property string|null $error
 * @property-read Tenant $tenant
 * @property-read CentralUser|null $requester
 * @property-read ExportJob|null $preDeletionExport
 */
final class DeletionRequest extends CentralModel
{
    public const OPEN = ['raised', 'awaiting_approval', 'approved', 'executing'];

    protected $table = 'deletion_requests';

    protected function casts(): array
    {
        return [
            'raised_at' => 'immutable_datetime', 'scheduled_deletion_at' => 'immutable_datetime', 'requested_at' => 'immutable_datetime',
            'approved_at' => 'immutable_datetime', 'started_at' => 'immutable_datetime', 'purge_started_at' => 'immutable_datetime', 'account_locked_at' => 'immutable_datetime', 'completed_at' => 'immutable_datetime',
            'classification_summary' => 'array', 'inventory' => 'array', 'verification' => 'array', 'verified' => 'boolean',
        ];
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** @return BelongsTo<CentralUser, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(CentralUser::class, 'requested_by');
    }

    /** @return BelongsTo<ExportJob, $this> */
    public function preDeletionExport(): BelongsTo
    {
        return $this->belongsTo(ExportJob::class, 'pre_deletion_export_id');
    }

    /** @return HasMany<DeletionApproval, $this> */
    public function approvals(): HasMany
    {
        return $this->hasMany(DeletionApproval::class);
    }

    /** @return HasMany<DeletionAuditEntry, $this> */
    public function auditEntries(): HasMany
    {
        return $this->hasMany(DeletionAuditEntry::class);
    }

    public static function openFor(string $tenantId): ?self
    {
        return self::query()->where('tenant_id', $tenantId)->whereIn('status', self::OPEN)->latest('raised_at')->first();
    }
}
