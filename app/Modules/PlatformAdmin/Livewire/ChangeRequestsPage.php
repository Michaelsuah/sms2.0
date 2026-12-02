<?php

declare(strict_types=1);

namespace App\Modules\PlatformAdmin\Livewire;

use App\Modules\Onboarding\Actions\OnboardingAuthority;
use App\Modules\Onboarding\Models\ProfileChangeRequest;
use App\Modules\Registry\Models\School;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;

/** Open school profile change requests across schools (§8.5, PLT-03). Each is decided on its school's page. */
#[Title('Profile change requests')]
final class ChangeRequestsPage extends ConsoleScreen
{
    protected function permissions(): array
    {
        return [OnboardingAuthority::MANAGE];
    }

    public function render(): View
    {
        $requests = ProfileChangeRequest::query()->with('profile')->where('status', ProfileChangeRequest::SUBMITTED)->orderBy('requested_at')->limit(200)->get();
        $schools = School::query()->whereIn('id', $requests->map(fn ($r) => $r->profile->school_id)->unique())->get()->keyBy('id');

        return view('platform-admin::livewire.change-requests', ['requests' => $requests, 'schools' => $schools]);
    }
}
