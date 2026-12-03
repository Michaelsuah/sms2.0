<?php

declare(strict_types=1);

namespace App\Modules\TenantExport;

use App\Modules\Backup\Models\ExportJob;
use App\Modules\Backup\Models\ExportTrigger;
use App\Modules\Identity\Models\CentralUser;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\TenantStatus;
use App\Modules\TenantExport\Models\ExportDownload;
use App\Modules\TenantLifecycle\Actions\LifecycleAuthority;
use App\Modules\TenantLifecycle\Actions\LifecycleRefused;
use App\Support\Audit\AuditActor;
use App\Support\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Downloads of tenant database exports (§19.1 Protection and Access; EXP-01; D13-1):
 *
 * 1. request():   an authorized platform user (tenant.export) asks for a download of a succeeded, unexpired export.
 *                 [IMPL-REC, security review S13-1] Only a MANUAL export approved by a second person (D-45, with its D-46
 *                 notice) can be downloaded, only by the person who requested that export, and never for a Deleted
 *                 school (its pre-deletion backup is a restore safety copy, not a download). Scheduled and pre-deletion
 *                 backups are never downloadable (Q-130). Checked again at link issue, at the claim and by the agent.
 * 2. the backup agent (`alt-backup stage-downloads`) reads the artefact from the encrypted repository, encrypts it to
 *    AfroLandTech's export PUBLIC key (AES-256 data key wrapped with RSA-OAEP) and writes the bundle to the staging
 *    directory with its SHA-256: status ready. The private key never touches the server.
 * 3. issueLink(): the SAME user gets a single-use link valid alt.tenant_export.download_link_minutes (15) minutes.
 * 4. consume():   the link is checked (user, token, expiry, unused, checksum) and marked used in one atomic update
 *                 BEFORE the bytes are sent; the staged copy is deleted after sending.
 * 5. expire():    staged copies past their time are deleted; the expiry is recorded in the export history.
 */
final class ExportDownloads
{
    public function __construct(private readonly LifecycleAuthority $authority, private readonly AuditLogger $audit) {}

    public function request(CentralUser $by, ExportJob $job): ExportDownload
    {
        $this->authority->require($by, LifecycleAuthority::EXPORT);
        $this->requireDownloadable($by, $job);
        if ($job->status !== 'succeeded' || $job->expired_at !== null || ($job->expires_at !== null && $job->expires_at->isPast())) {
            throw new LifecycleRefused('Only a finished, unexpired export can be downloaded.');
        }
        if (ExportDownload::query()->where('export_job_id', $job->id)->where('requested_by', $by->id)->whereIn('status', ['requested', 'staging', 'ready'])->exists()) {
            throw new LifecycleRefused('Your download of this export is already being prepared.');
        }

        $download = new ExportDownload;
        $download->forceFill(['export_job_id' => $job->id, 'requested_by' => $by->id, 'requested_at' => CarbonImmutable::now('UTC'), 'status' => 'requested'])->save();
        $this->audit->record('tenant_export.download_requested', $download, after: ['export' => $job->id], tenant: $this->tenantOf($job)->tenantKey(), actor: AuditActor::fromUser($by));

        return $download;
    }

    /** @return string the single-use URL; only the token's hash is stored */
    public function issueLink(CentralUser $by, ExportDownload $download): string
    {
        $this->authority->require($by, LifecycleAuthority::EXPORT);
        if (! hash_equals($download->requested_by, $by->id)) {
            throw new LifecycleRefused('A download link is only issued to the person who requested it.');
        }
        if ($download->status !== 'ready' || $download->staged_expires_at === null || $download->staged_expires_at->isPast()) {
            throw new LifecycleRefused('This download is not ready or has expired.');
        }
        $this->requireDownloadable($by, $download->exportJob);

        $token = Str::random(48);
        $download->forceFill(['token_hash' => hash('sha256', $token), 'link_expires_at' => CarbonImmutable::now('UTC')->addMinutes((int) config('alt.tenant_export.download_link_minutes'))])->save();
        $this->audit->record('tenant_export.link_issued', $download, tenant: $this->tenantOf($download->exportJob)->tenantKey(), actor: AuditActor::fromUser($by));

        return URL::route('platform.exports.download', ['download' => $download->id, 'token' => $token]);
    }

    /** @return string absolute path of the staged encrypted bundle, already marked downloaded */
    public function consume(CentralUser $by, string $downloadId, string $token, ?string $ipHash): string
    {
        $this->authority->require($by, LifecycleAuthority::EXPORT);
        $now = CarbonImmutable::now('UTC');

        $pending = ExportDownload::query()->find($downloadId);
        try {
            $this->requireDownloadable($by, $pending?->exportJob);
        } catch (LifecycleRefused $e) {
            $this->audit->record('tenant_export.download_refused', $pending, actor: AuditActor::fromUser($by));

            throw new LifecycleRefused('This link is not valid: it was already used, has expired or belongs to someone else.');
        }

        // One atomic claim: right user, right token, link not expired, still ready. A second use finds nothing.
        $claimed = DB::connection('central')->table('tenant_export_downloads')
            ->where('id', $downloadId)->where('requested_by', $by->id)->where('status', 'ready')
            ->where('token_hash', hash('sha256', $token))->where('link_expires_at', '>', $now)
            ->update(['status' => 'downloaded', 'downloaded_at' => $now, 'ip_hash' => $ipHash, 'token_hash' => null, 'updated_at' => $now]);

        $download = ExportDownload::query()->find($downloadId);
        if ($claimed !== 1 || $download === null) {
            $this->audit->record('tenant_export.download_refused', $download, actor: AuditActor::fromUser($by));

            throw new LifecycleRefused('This link is not valid: it was already used, has expired or belongs to someone else.');
        }

        $path = $this->stagedPath($download);
        if ($path === null || ! is_file($path) || ! hash_equals((string) $download->staged_sha256, (string) hash_file('sha256', $path))) {
            $download->forceFill(['status' => 'failed', 'error' => 'The staged copy is missing or does not match its checksum.'])->save();

            throw new LifecycleRefused('The prepared copy is missing or damaged. Request a new download.');
        }

        $this->audit->recordRead('tenant_export.downloaded', $download, reason: 'Single-use link', tenant: $this->tenantOf($download->exportJob)->tenantKey(), actor: AuditActor::fromUser($by));

        return $path;
    }

    /** Deletes staged copies that were not downloaded in time (and anything left after a download). */
    public function expire(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now('UTC');
        $count = 0;
        $stale = ExportDownload::query()->where(function ($q) use ($now) {
            $q->where(fn ($r) => $r->where('status', 'ready')->where('staged_expires_at', '<=', $now))
                ->orWhere(fn ($r) => $r->whereIn('status', ['requested', 'staging'])->where('requested_at', '<=', $now->subDay()));
        })->get();

        // Security review S13-5: a bundle that failed its checksum (or any failed staging) is deleted at once.
        foreach (ExportDownload::query()->where('status', 'failed')->whereNotNull('staged_name')->get() as $download) {
            $this->deleteStaged($download);
            $download->forceFill(['staged_name' => null, 'token_hash' => null])->save();
        }

        foreach ($stale as $download) {
            $this->deleteStaged($download);
            $download->forceFill(['status' => 'expired', 'token_hash' => null])->save();
            $this->audit->record('tenant_export.download_expired', $download, actor: AuditActor::system('Export expiry'));
            $count++;
        }

        foreach (ExportDownload::query()->where('status', 'downloaded')->whereNotNull('staged_name')->get() as $download) {
            $this->deleteStaged($download);
            $download->forceFill(['staged_name' => null])->save();
        }

        return $count;
    }

    public function deleteStaged(ExportDownload $download): void
    {
        $path = $this->stagedPath($download);
        if ($path !== null && is_file($path)) {
            unlink($path);
        }
    }

    public static function stagingDir(): string
    {
        return storage_path('app/'.config('alt.tenant_export.staging_dir'));
    }

    private function stagedPath(ExportDownload $download): ?string
    {
        // Only the agent's own naming: <download id>.tar, never a path from elsewhere.
        if ($download->staged_name === null || $download->staged_name !== $download->id.'.tar') {
            return null;
        }

        return self::stagingDir().'/'.$download->staged_name;
    }

    /** S13-1: approved manual export, requested by this person, approved by another, school not Deleted. */
    public function requireDownloadable(CentralUser $by, ?ExportJob $job): void
    {
        if ($job === null || $job->trigger !== ExportTrigger::Manual || $job->requested_by === null || $job->approved_by === null
            || hash_equals($job->approved_by, $job->requested_by) || ! hash_equals($job->requested_by, $by->id)) {
            throw new LifecycleRefused('Only the person who requested an approved manual export can download it (D-45).');
        }
        if ($this->tenantOf($job)->status === TenantStatus::Deleted) {
            throw new LifecycleRefused('Exports of a deleted school are never downloaded.');
        }
    }

    private function tenantOf(ExportJob $job): Tenant
    {
        return Tenant::query()->findOrFail($job->tenant_id);
    }
}
