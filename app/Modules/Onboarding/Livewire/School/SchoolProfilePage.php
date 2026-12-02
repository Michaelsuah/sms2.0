<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Livewire\School;

use App\Modules\Authorization\Livewire\AuthorizesComponent;
use App\Modules\Dashboard\Setup\SetupChecklist;
use App\Modules\FeatureManagement\Runtime\FeatureGatedComponent;
use App\Modules\Identity\Models\SchoolUser;
use App\Modules\Onboarding\Actions\OnboardingRefused;
use App\Modules\Onboarding\Actions\ProfileChanges;
use App\Modules\Onboarding\Models\ProfileChangeRequest;
use App\Modules\Onboarding\Models\SchoolCategory;
use App\Modules\Onboarding\Models\SchoolLevel;
use App\Modules\Registry\Actions\CurrentDistrict;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * The school's own central profile, read-only, and the change-request form (§8.5 source of truth, PLT-03, AC5;
 * Prompt 12 task 7). Only the RESOLVED school's profile is shown: nothing from the request selects a school
 * (TEN-03). The Principal's contact details are not shown here (restricted to authorized platform roles, §8.5):
 * the school sees the current Principal's name only.
 */
#[Layout('platform-admin::layout')]
#[Title('School profile')]
final class SchoolProfilePage extends Component
{
    use AuthorizesComponent;
    use FeatureGatedComponent;

    public string $field = 'principal';

    public string $name = '';

    public string $phone = '';

    public string $email = '';

    public string $address = '';

    public string $category_id = '';

    /** @var list<string> */
    public array $level_ids = [];

    public string $estimated_enrolment = '';

    public string $message = '';

    public ?string $notice = null;

    protected function featureKey(): string
    {
        return 'platform.tenancy';
    }

    protected function authorizeComponent(): bool
    {
        $user = auth('school')->user();

        return $user instanceof SchoolUser && app(ProfileChanges::class)->mayRequest($user);
    }

    public function submit(ProfileChanges $changes): void
    {
        $this->requireWritable();
        $this->notice = null;
        $this->resetErrorBag();
        $user = auth('school')->user();
        abort_unless($user instanceof SchoolUser, 403);
        $proposed = ['name' => $this->name, 'phone' => $this->phone, 'email' => $this->email, 'address' => $this->address,
            'category_id' => $this->category_id, 'level_ids' => $this->level_ids, 'estimated_enrolment' => $this->estimated_enrolment];

        try {
            $request = $changes->submit($user, $this->field, $proposed, $this->message);
        } catch (OnboardingRefused $e) {
            $this->addError('form', $e->getMessage());

            return;
        }

        $this->reset(['name', 'phone', 'email', 'address', 'category_id', 'level_ids', 'estimated_enrolment', 'message']);
        $this->notice = 'Your request '.$request->reference.' was sent to AfroLandTech. You will see the outcome below.';
        $this->dispatch('alt-toast', type: 'success', message: 'Change request sent.');
    }

    /** Guided setup (§30.3, P09-F1): the school confirms its profile is right; the checklist step is then done. */
    public function confirmProfile(ProfileChanges $changes): void
    {
        $this->requireWritable();
        $user = auth('school')->user();
        abort_unless($user instanceof SchoolUser && $changes->ownProfile() !== null, 403);
        app(SetupChecklist::class)->complete('school_profile', $user);
        $this->notice = 'Thank you. The "School profile" step of your setup checklist is done.';
    }

    public function render(ProfileChanges $changes): View
    {
        $profile = $changes->ownProfile();
        $school = $profile?->school()->first();

        return view('platform-admin::school.profile', [
            'profile' => $profile,
            'school' => $school,
            'district' => $school === null ? null : app(CurrentDistrict::class)->currentDistrictOn($school),
            'levels' => $profile?->levels()->pluck('name')->all() ?? [],
            'principal' => $profile?->currentPrincipal()?->name,
            'requests' => $changes->ownRequests(),
            'fields' => ProfileChangeRequest::FIELDS,
            'categories' => SchoolCategory::options(),
            'levelOptions' => SchoolLevel::options(),
        ]);
    }
}
