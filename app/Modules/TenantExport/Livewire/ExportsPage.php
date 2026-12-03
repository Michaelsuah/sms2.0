<?php

declare(strict_types=1);

namespace App\Modules\TenantExport\Livewire;

use App\Modules\Backup\Models\ExportJob;
use App\Modules\Identity\Models\CentralUser;
use App\Modules\PlatformAdmin\Livewire\ConsoleScreen;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\TenantExport\ExportDownloads;
use App\Modules\TenantExport\ManualExports;
use App\Modules\TenantExport\Models\ExportDownload;
use App\Modules\TenantExport\Models\StructuredExport;
use App\Modules\TenantLifecycle\Actions\LifecycleAuthority;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;

/**
 * Tenant database exports of one school (Prompt 13 task 9, P11-F1; §19.1, EXP-01, D-45–D-47): request a manual export
 * (tenant.export, mandatory reason and category), approve or reject one requested by someone else
 * (tenant.export_approve, D-45), the full export history with every download, and single-use downloads of the
 * encrypted copy (D13-1). Also shows the school's own structured export log (§9.10.7).
 */
#[Title('Tenant exports')]
final class ExportsPage extends ConsoleScreen
{
    public const PERMISSIONS = [LifecycleAuthority::EXPORT, LifecycleAuthority::EXPORT_APPROVE];

    #[Locked]
    public string $code = '';

    public string $category = '';

    public string $reason = '';

    public bool $includeFiles = false;

    public string $expiryDays = '7';

    /** @var array<string, string> export id => decision reason */
    public array $decision = [];

    protected function permissions(): array
    {
        return self::PERMISSIONS;
    }

    public function mount(string $code): void
    {
        $this->authorizeBeforeLookup();
        abort_unless(preg_match('/^\d{8}$/', $code) === 1, 404);
        $this->tenant($code);
        $this->code = $code;
    }

    public function requestExport(ManualExports $exports): void
    {
        $this->validate(['category' => 'required|string', 'reason' => 'required|string|min:10|max:500', 'expiryDays' => 'nullable|integer|min:1']);
        if ($this->attempt(fn () => $exports->request($this->actor(), $this->tenant($this->code), $this->category, $this->reason, $this->includeFiles, $this->expiryDays === '' ? null : (int) $this->expiryDays),
            'Export requested. A different person with export approval rights must approve it before it runs.', 'reason')) {
            $this->reset('reason', 'category', 'includeFiles');
        }
    }

    public function approve(string $id, ManualExports $exports): void
    {
        $this->attempt(fn () => $exports->approve($this->actor(), $this->job($id), (string) ($this->decision[$id] ?? '')), 'Export approved and queued. Unless this is a legal hold or investigation, a notice is shown on the school\'s offboarding page (SMS and email delivery starts with Prompt 18).', 'decision-'.$id);
    }

    public function reject(string $id, ManualExports $exports): void
    {
        $this->attempt(fn () => $exports->reject($this->actor(), $this->job($id), (string) ($this->decision[$id] ?? '')), 'Export rejected.', 'decision-'.$id);
    }

    public function requestDownload(string $id, ExportDownloads $downloads): void
    {
        $this->attempt(fn () => $downloads->request($this->actor(), $this->job($id)), 'Download requested. The encrypted copy is prepared by the backup service; this page shows when it is ready.', 'download-'.$id);
    }

    public function download(string $downloadId, ExportDownloads $downloads): void
    {
        $download = ExportDownload::query()->whereKey($downloadId)->whereIn('export_job_id', ExportJob::query()->where('tenant_id', $this->tenant($this->code)->id)->select('id'))->first() ?? abort(404);
        $url = null;
        if ($this->attempt(function () use ($downloads, $download, &$url) {
            $url = $downloads->issueLink($this->actor(), $download);
        }, 'Your single-use link is ready. It works once, for '.config('alt.tenant_export.download_link_minutes').' minutes.', 'download-'.$download->export_job_id) && is_string($url)) {
            $this->redirect($url);
        }
    }

    public function render(): View
    {
        $tenant = $this->tenant($this->code);
        $authority = app(LifecycleAuthority::class);
        $actor = $this->actor();
        $jobs = ExportJob::query()->with('downloads')->where('tenant_id', $tenant->id)->orderByDesc('created_at')->limit(40)->get();
        $names = CentralUser::query()->whereIn('id', $jobs->flatMap(fn (ExportJob $j) => [$j->requested_by, $j->approved_by, ...$j->downloads->pluck('requested_by')])->filter()->unique())->pluck('name', 'id');

        return view('tenant-export::exports', [
            'tenant' => $tenant,
            'jobs' => $jobs,
            'names' => $names,
            'structured' => StructuredExport::query()->where('tenant_id', $tenant->id)->orderByDesc('requested_at')->limit(20)->get(),
            'categories' => (array) config('alt.tenant_export.reason_categories'),
            'maxExpiry' => (int) config('alt.tenant_export.manual_max_expiry_days'),
            'mayRequest' => $authority->allows($actor, LifecycleAuthority::EXPORT),
            'mayApprove' => $authority->allows($actor, LifecycleAuthority::EXPORT_APPROVE),
            'me' => $actor->id,
        ]);
    }

    private function tenant(string $code): Tenant
    {
        return Tenant::query()->where('school_code', $code)->first() ?? abort(404);
    }

    /** An export of THIS school only: an id from the browser never reaches another school's export. */
    private function job(string $id): ExportJob
    {
        return ExportJob::query()->whereKey($id)->where('tenant_id', $this->tenant($this->code)->id)->first() ?? abort(404);
    }
}
