<?php

declare(strict_types=1);

namespace App\Modules\TenantExport\Models;

use App\Modules\Backup\Models\ExportJob;
use App\Modules\Identity\Models\CentralUser;
use App\Support\Database\CentralModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One download of a tenant database export (§19.1 "downloads ... only through short-lived, single-use links to
 * authorized platform users"; "every download" in the export history; D13-1). The backup agent stages a copy
 * encrypted to AfroLandTech's export public key; the application can serve the ciphertext once and never decrypts it.
 *
 * @property string $id
 * @property string $export_job_id
 * @property string $requested_by
 * @property CarbonImmutable $requested_at
 * @property string $status requested | staging | ready | downloaded | expired | failed
 * @property string|null $staged_name
 * @property int|null $staged_bytes
 * @property string|null $staged_sha256
 * @property string|null $recipient_key_fingerprint
 * @property CarbonImmutable|null $ready_at
 * @property string|null $token_hash
 * @property CarbonImmutable|null $link_expires_at
 * @property CarbonImmutable|null $staged_expires_at
 * @property CarbonImmutable|null $downloaded_at
 * @property string|null $ip_hash
 * @property string|null $error
 * @property-read ExportJob $exportJob
 * @property-read CentralUser $requester
 */
final class ExportDownload extends CentralModel
{
    protected $table = 'tenant_export_downloads';

    protected function casts(): array
    {
        return [
            'requested_at' => 'immutable_datetime', 'ready_at' => 'immutable_datetime', 'link_expires_at' => 'immutable_datetime',
            'staged_expires_at' => 'immutable_datetime', 'downloaded_at' => 'immutable_datetime', 'staged_bytes' => 'integer',
        ];
    }

    /** @return BelongsTo<ExportJob, $this> */
    public function exportJob(): BelongsTo
    {
        return $this->belongsTo(ExportJob::class, 'export_job_id');
    }

    /** @return BelongsTo<CentralUser, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(CentralUser::class, 'requested_by');
    }
}
