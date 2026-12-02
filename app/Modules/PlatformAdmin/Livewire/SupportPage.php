<?php

declare(strict_types=1);

namespace App\Modules\PlatformAdmin\Livewire;

use App\Modules\Onboarding\Actions\OnboardingAuthority;
use App\Modules\Onboarding\Models\SupportSessionRecord;
use App\Modules\PlatformAdmin\Support\SupportSessions;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;

/** The signed-in person's support sessions (AUZ-05, AC4). Sessions are started from a school's console page. */
#[Title('My support sessions')]
final class SupportPage extends ConsoleScreen
{
    protected function permissions(): array
    {
        return [OnboardingAuthority::SUPPORT];
    }

    protected function featureKey(): string
    {
        return 'foundation.tenancy';
    }

    public function render(SupportSessions $sessions): View
    {
        $sessions->closeExpired();

        return view('platform-admin::livewire.support', [
            'sessions' => SupportSessionRecord::query()->with('tenant')->where('staff_id', $this->actor()->id)->orderByDesc('started_at')->limit(50)->get(),
        ]);
    }
}
