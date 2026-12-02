<?php

declare(strict_types=1);

namespace App\Modules\PlatformAdmin\Livewire;

use App\Modules\Onboarding\Provisioning\ProvisionSchool;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;

/**
 * Platform configuration: the global defaults in force (§8.2 "Platform Configuration — global defaults", PLT-01),
 * read-only. They are implementation recommendations set in configuration (ADRs 0008, 0009, 0017) and change only by
 * a reviewed deployment, never from this page. No secret is ever shown.
 */
#[Title('Platform configuration')]
final class ConfigPage extends ConsoleScreen
{
    protected function permissions(): array
    {
        return ['admins.manage', 'audit.view'];
    }

    protected function featureKey(): string
    {
        return 'foundation.authorization';
    }

    public function render(): View
    {
        return view('platform-admin::livewire.config', ['groups' => [
            'Currencies (§10.6.2)' => ['Supported currencies' => 'LRD, USD', 'Operating currency' => 'Chosen per school at onboarding (no default)'],
            'Support access (AUZ-05)' => [
                'Default length' => config('alt.tenancy.support_access_default_minutes').' minutes',
                'Longest length' => config('alt.tenancy.support_access_max_minutes').' minutes',
                'Access' => 'Read-only; never welfare, clinic, discipline or HR disciplinary records',
            ],
            'Accounts (§18.3, §18.5)' => [
                'Activation link valid for' => config('alt.auth.activation.expire_hours').' hours',
                'Password reset link valid for' => config('alt.auth.reset.expire_minutes').' minutes',
                'Shortest password' => config('alt.auth.password.min_length').' characters',
            ],
            'Document numbering (§10.4.10)' => ['Default pattern' => ProvisionSchool::DEFAULT_PATTERN, 'Edited by' => 'Each school (Prompt 27)'],
        ]]);
    }
}
