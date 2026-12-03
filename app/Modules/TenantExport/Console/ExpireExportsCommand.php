<?php

declare(strict_types=1);

namespace App\Modules\TenantExport\Console;

use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Support\ResolutionPurpose;
use App\Modules\Tenancy\Support\TenantDatabaseResolver;
use App\Modules\TenantExport\ExportDownloads;
use App\Modules\TenantExport\Models\StructuredExport;
use App\Support\Audit\AuditActor;
use App\Support\Audit\AuditLogger;
use App\Support\Files\FileLifecycle;
use App\Support\Files\TenantFileObject;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Deletes what has expired and records it (§19.1 "expired files are deleted and the deletion is recorded"):
 * staged download copies of tenant exports, and structured self-service exports past their expiry (inside each school).
 * The manual export snapshots themselves are expired by the backup agent (`alt-backup expire-exports`).
 */
final class ExpireExportsCommand extends Command
{
    protected $signature = 'exports:expire';

    protected $description = 'Delete expired staged export downloads and structured exports, and record it';

    public function handle(ExportDownloads $downloads, TenantDatabaseResolver $resolver, AuditLogger $audit): int
    {
        $this->line('Staged downloads expired: '.$downloads->expire());

        $now = CarbonImmutable::now('UTC');
        $expired = 0;
        foreach (StructuredExport::query()->where('status', 'ready')->where('expires_at', '<=', $now)->get() as $export) {
            $tenant = Tenant::query()->find($export->tenant_id);
            try {
                // Security review S13-8: a school pending deletion is opened with the Deletion purpose to remove the ZIP.
                $purpose = $tenant === null ? null : (ResolutionPurpose::Offboarding->allowsTenant($tenant->status) ? ResolutionPurpose::Offboarding
                    : (ResolutionPurpose::Deletion->allowsTenant($tenant->status) ? ResolutionPurpose::Deletion : null));
                if ($tenant !== null && $purpose !== null) {
                    $resolver->run($tenant, $purpose, function () use ($export) {
                        $file = $export->file_id === null ? null : TenantFileObject::query()->find($export->file_id);
                        if ($file instanceof TenantFileObject) {
                            Storage::disk($file->disk)->delete($file->path);
                            $file->forceFill(['lifecycle_state' => FileLifecycle::Deleted])->save();
                        }
                    });
                }
                $export->forceFill(['status' => 'expired'])->save();
                $audit->record('export.structured_expired', $export, tenant: $tenant?->tenantKey(), actor: AuditActor::system('Export expiry'));
                $expired++;
            } catch (Throwable $e) {
                report($e);
            }
        }
        $this->line('Structured exports expired: '.$expired);

        return self::SUCCESS;
    }
}
