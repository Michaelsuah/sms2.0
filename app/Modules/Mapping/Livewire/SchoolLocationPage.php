<?php

declare(strict_types=1);

namespace App\Modules\Mapping\Livewire;

use App\Modules\Mapping\Actions\LocationRefused;
use App\Modules\Mapping\Actions\MapAuthority;
use App\Modules\Mapping\Actions\SchoolLocations;
use App\Modules\Mapping\Models\SchoolLocationHistory;
use App\Modules\Onboarding\Models\SchoolProfile;
use App\Modules\PlatformAdmin\Livewire\ConsoleScreen;
use App\Modules\Registry\Models\School;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;

/**
 * One school's location: the location in force and its status, a capture waiting for verification, the full history
 * (§8.8.2), and the capture form for onboarding.manage holders (D14-4). Works without the map (typed coordinates).
 */
#[Title('School location')]
final class SchoolLocationPage extends ConsoleScreen
{
    use LocationForm;

    #[Locked]
    public string $code = '';

    protected function permissions(): array
    {
        return [MapAuthority::VIEW, MapAuthority::CAPTURE, MapAuthority::VERIFY];
    }

    protected function featureKey(): string
    {
        return MapAuthority::FEATURE;
    }

    public function mount(string $code): void
    {
        $this->authorizeBeforeLookup();
        abort_unless(preg_match('/^\d{8}$/', $code) === 1 && $this->profile($code) !== null, 404);
        $this->code = $code;
    }

    public function capture(SchoolLocations $locations): void
    {
        $this->requireWritable();
        $this->resetErrorBag();
        $this->notice = null;
        $profile = $this->profile($this->code) ?? abort(404);
        try {
            $locations->capture($this->actor(), $profile, $this->locationInput());
        } catch (LocationRefused $e) {
            foreach ($e->errors as $field => $message) {
                $this->addError($field, $message);
            }
            $this->keepWarnings($e->errors);
            $this->addError('form', $e->getMessage());

            return;
        } catch (AuthorizationException) {
            $this->addError('form', 'Only an AfroLandTech person who manages onboarding can capture a location.');

            return;
        }
        $this->resetLocationForm();
        $this->notice = 'The location is saved and waits for a different person to verify it.';
        $this->dispatch('alt-toast', type: 'success', message: $this->notice);
    }

    public function render(SchoolLocations $locations): View
    {
        $profile = $this->profile($this->code) ?? abort(404);

        return view('mapping::platform.school-location', [
            'profile' => $profile,
            'pending' => $locations->pendingFor($profile),
            'history' => SchoolLocationHistory::query()->where('school_profile_id', $profile->id)->orderByDesc('occurred_at')->orderByDesc('id')->limit(100)->get(),
            'canCapture' => $this->can(MapAuthority::CAPTURE),
            'canVerify' => $this->can(MapAuthority::VERIFY),
            'styleUrl' => rtrim((string) config('alt.mapping.tiles.url'), '/').'/styles/'.config('alt.mapping.tiles.style').'/style.json',
        ]);
    }

    private function profile(string $code): ?SchoolProfile
    {
        $school = School::query()->where('code', $code)->first();

        return $school === null ? null : SchoolProfile::query()->with('school')->where('school_id', $school->id)->first();
    }
}
