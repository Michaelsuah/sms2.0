<?php

declare(strict_types=1);

namespace App\Modules\PlatformAdmin\Livewire;

use App\Modules\Backup\Models\BackupRun;
use App\Modules\Backup\Models\RestoreDrill;
use App\Modules\Onboarding\Actions\OnboardingAuthority;
use App\Modules\Tenancy\Models\TenantDatabase;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;

/**
 * Platform monitoring view (§8.2 "Platform Monitoring — uptime, performance, error rates across all tenants, plus
 * per-school database health and capacity", PLT-01; P11-F8 backup status and restore history, read-only). Per-school
 * database health comes from the tenant registry. Database size and capacity come from the backup runs (db_size_bytes)
 * and the mysqld exporter (ADR 0015): the web tier's database account cannot see school schemas (by design).
 * Uptime and error rates live in Prometheus and Alertmanager (ADR 0015); this page links to them, it does not copy
 * them. Never shows credentials.
 */
#[Title('Monitoring')]
final class MonitoringPage extends ConsoleScreen
{
    protected function permissions(): array
    {
        return [OnboardingAuthority::PROVISION, OnboardingAuthority::BACKUP, 'tenant.lifecycle'];
    }

    protected function featureKey(): string
    {
        return 'foundation.monitoring';
    }

    public function render(): View
    {
        $databases = TenantDatabase::query()->with('tenant')->orderBy('database')->get();

        return view('platform-admin::livewire.monitoring', [
            'databases' => $databases,
            'backups' => $this->can(OnboardingAuthority::BACKUP) || $this->can(OnboardingAuthority::PROVISION) ? BackupRun::query()->orderByDesc('started_at')->limit(30)->get() : collect(),
            'drills' => $this->can(OnboardingAuthority::BACKUP) ? RestoreDrill::query()->orderByDesc('created_at')->limit(10)->get() : collect(),
            'lastSuccess' => BackupRun::query()->where('status', 'succeeded')->max('finished_at'),
        ]);
    }
}
