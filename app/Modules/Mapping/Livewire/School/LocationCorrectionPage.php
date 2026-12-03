<?php

declare(strict_types=1);

namespace App\Modules\Mapping\Livewire\School;

use App\Modules\Authorization\Livewire\AuthorizesComponent;
use App\Modules\FeatureManagement\Runtime\FeatureGatedComponent;
use App\Modules\Identity\Models\SchoolUser;
use App\Modules\Mapping\Actions\LocationRefused;
use App\Modules\Mapping\Actions\MapAuthority;
use App\Modules\Mapping\Actions\SchoolLocations;
use App\Modules\Mapping\Livewire\LocationForm;
use App\Modules\Mapping\Models\LocationCorrectionRequest;
use App\Modules\Mapping\Models\SchoolLocation;
use App\Modules\Onboarding\Models\SchoolProfile;
use App\Modules\Tenancy\Support\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * The school's own location and its correction requests (§8.8.2 "A school can submit a correction (new coordinates,
 * reason, optional photo) but never overwrite an approved location", MAP-01). Only the RESOLVED school: nothing from
 * the request selects a school (TEN-03). The coordinates themselves stay in the central database (§8.5).
 */
#[Layout('platform-admin::layout')]
#[Title('School location')]
final class LocationCorrectionPage extends Component
{
    use AuthorizesComponent;
    use FeatureGatedComponent;
    use LocationForm;
    use WithFileUploads;

    public string $reason = '';

    /** @var TemporaryUploadedFile|null */
    public $photo = null;

    public ?string $notice = null;

    protected function featureKey(): string
    {
        return MapAuthority::FEATURE;
    }

    protected function authorizeComponent(): bool
    {
        $user = auth('school')->user();

        return $user instanceof SchoolUser && app(MapAuthority::class)->allows($user, MapAuthority::PROPOSE);
    }

    public function submit(SchoolLocations $locations): void
    {
        $this->requireWritable();
        $this->resetErrorBag();
        $this->notice = null;
        $this->validate(['photo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:2048']], [], ['photo' => 'photo']);
        $user = auth('school')->user();
        abort_unless($user instanceof SchoolUser, 403);
        try {
            $photo = $this->photo instanceof TemporaryUploadedFile ? (string) file_get_contents($this->photo->getRealPath()) : null;
            $locations->proposeCorrection($user, $this->locationInput(), $this->reason, $photo, $this->photo?->getClientOriginalExtension());
        } catch (LocationRefused $e) {
            foreach ($e->errors as $field => $message) {
                $this->addError($field, $message);
            }
            $this->keepWarnings($e->errors);
            $this->addError('form', $e->getMessage());

            return;
        } catch (AuthorizationException) {
            $this->addError('form', 'You are not permitted to propose a location correction.');

            return;
        }
        $this->resetLocationForm();
        $this->reset(['reason', 'photo']);
        $this->notice = 'Your correction is sent. AfroLandTech will check it; until then the current location stays.';
        $this->dispatch('alt-toast', type: 'success', message: $this->notice);
    }

    public function withdraw(string $id, SchoolLocations $locations): void
    {
        $this->requireWritable();
        $user = auth('school')->user();
        abort_unless($user instanceof SchoolUser, 403);
        $location = $this->ownLocations()->firstWhere('id', $id);
        if ($location === null) {
            return;
        }
        try {
            $locations->withdraw($user, $location, 'Withdrawn by the school');
        } catch (LocationRefused|AuthorizationException $e) {
            $this->addError('form', $e->getMessage());

            return;
        }
        $this->notice = 'Your correction is withdrawn.';
    }

    public function render(): View
    {
        $profile = $this->profile();
        $user = auth('school')->user();

        return view('mapping::school.location', [
            'profile' => $profile,
            'corrections' => $this->ownLocations(),
            'userId' => $user instanceof SchoolUser ? $user->identityId() : null,
            'styleUrl' => rtrim((string) config('alt.mapping.tiles.url'), '/').'/styles/'.config('alt.mapping.tiles.style').'/style.json',
        ]);
    }

    private function profile(): ?SchoolProfile
    {
        $tenantId = app(TenantContext::class)->tenantId();

        return $tenantId === null ? null : SchoolProfile::forTenant($tenantId);
    }

    /** @return Collection<int, SchoolLocation> this school's own correction requests, newest first */
    private function ownLocations(): Collection
    {
        $tenantId = app(TenantContext::class)->tenantId();
        if ($tenantId === null) {
            return collect();
        }
        $ids = LocationCorrectionRequest::query()->where('tenant_id', $tenantId)->pluck('school_location_id');

        return SchoolLocation::query()->with('correction')->whereIn('id', $ids)->orderByDesc('submitted_at')->limit(20)->get();
    }
}
