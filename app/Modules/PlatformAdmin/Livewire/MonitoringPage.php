<?php

declare(strict_types=1);

namespace App\Modules\PlatformAdmin\Livewire;

use App\Modules\Backup\Models\BackupRun;
use App\Modules\Backup\Models\RestoreDrill;
use App\Modules\Onboarding\Actions\OnboardingAuthority;
use App\Modules\Tenancy\Models\TenantDatabase;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Title;

/**
 * Platform monitoring view (§8.2 "Platform Monitoring — uptime, performance, error rates across all tenants, plus
 * per-school database health and capacity", PLT-01; P11-F8 backup status and restore history, read-only). Per-school
 * database health and size come from the tenant registry and MySQL's own statistics (no school data is read).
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
        $sizes = DB::connection('central')->table('information_schema.TABLES')
            ->whereIn('TABLE_SCHEMA', $databases->pluck('database')->all())
            ->groupBy('TABLE_SCHEMA')->selectRaw('TABLE_SCHEMA as db, sum(DATA_LENGTH + INDEX_LENGTH) as bytes')->pluck('bytes', 'db')->all();

        return view('platform-admin::livewire.monitoring', [
            'databases' => $databases,
            'sizes' => $sizes,
            'backups' => $this->can(OnboardingAuthority::BACKUP) || $this->can(OnboardingAuthority::PROVISION) ? BackupRun::query()->orderByDesc('started_at')->limit(30)->get() : collect(),
            'drills' => $this->can(OnboardingAuthority::BACKUP) ? RestoreDrill::query()->orderByDesc('created_at')->limit(10)->get() : collect(),
            'lastSuccess' => BackupRun::query()->where('status', 'succeeded')->max('finished_at'),
        ]);
    }
}
