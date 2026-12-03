<?php

declare(strict_types=1);

namespace App\Modules\TenantExport\Models;

use App\Modules\Tenancy\Models\Tenant;
use App\Support\Database\CentralModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The record of one structured self-service export of a school (§9.10.5, §9.10.7 "data export record(s)", OFF-05).
 * The ZIP itself lives in the school's own storage; this central row is the log of who, when and what.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $requested_by
 * @property string $offer_stage on_request | cancellation_requested | grace | final_warning
 * @property string $status queued | running | ready | failed | expired
 * @property array<string, int>|null $datasets
 * @property string|null $file_id
 * @property string|null $checksum_sha256
 * @property int|null $size_bytes
 * @property CarbonImmutable $requested_at
 * @property CarbonImmutable|null $ready_at
 * @property CarbonImmutable|null $expires_at
 * @property int $downloads
 * @property CarbonImmutable|null $last_downloaded_at
 * @property string|null $error
 * @property-read Tenant $tenant
 */
final class StructuredExport extends CentralModel
{
    protected $table = 'structured_exports';

    protected function casts(): array
    {
        return [
            'datasets' => 'array', 'size_bytes' => 'integer', 'downloads' => 'integer', 'requested_at' => 'immutable_datetime',
            'ready_at' => 'immutable_datetime', 'expires_at' => 'immutable_datetime', 'last_downloaded_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
