<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Livewire;

use App\Modules\Onboarding\Actions\OnboardingAuthority;
use App\Modules\PlatformAdmin\Livewire\ConsoleScreen;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;

/** School onboarding: the list of records and the way to start one (Prompt 12 task 1, §8.5 Figure 6). */
#[Title('School onboarding')]
final class OnboardingIndex extends ConsoleScreen
{
    protected function permissions(): array
    {
        return [OnboardingAuthority::MANAGE, OnboardingAuthority::APPROVE, OnboardingAuthority::PROVISION];
    }

    public function render(): View
    {
        return view('platform-admin::livewire.onboarding-index', ['canCreate' => $this->can(OnboardingAuthority::MANAGE)]);
    }
}
