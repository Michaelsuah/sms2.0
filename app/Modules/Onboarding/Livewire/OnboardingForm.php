<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Livewire;

use App\Modules\Onboarding\Actions\OnboardingAuthority;
use App\Modules\Onboarding\Actions\OnboardingService;
use App\Modules\Onboarding\Models\OnboardingRecord;
use App\Modules\PlatformAdmin\Livewire\ConsoleScreen;
use App\Support\Audit\AuditActor;
use App\Support\Audit\AuditLogger;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Create or edit a DRAFT onboarding record (Prompt 12 task 1, §8.5 profile table, GEO-04). The form is in sections
 * with plain labels (§30.3). Contacts are personal data: on an existing record they are shown and changed only by
 * holders of onboarding.contacts_view; anyone else saves the record without touching them.
 */
#[Title('Onboarding record')]
final class OnboardingForm extends ConsoleScreen
{
    use WithFileUploads;

    #[Locked]
    public ?string $reference = null;

    public string $school_name = '';

    public string $county_id = '';

    public string $district_id = '';

    public string $category_id = '';

    /** @var list<string> */
    public array $level_ids = [];

    public string $address = '';

    public string $latitude = '';

    public string $longitude = '';

    /** Prompt 14: device | pin | manual (§8.8.2). */
    public string $location_method = '';

    public string $location_accuracy_m = '';

    public string $estimated_enrolment = '';

    public string $operating_currency = '';

    public string $plan_key = '';

    public string $principal_name = '';

    public string $principal_phone = '';

    public string $principal_email = '';

    public string $admin_name = '';

    public string $admin_email = '';

    public string $admin_phone = '';

    /** @var TemporaryUploadedFile|null */
    public $principalPhoto = null;

    /** @var TemporaryUploadedFile|null */
    public $schoolPhoto = null;

    protected function permissions(): array
    {
        return [OnboardingAuthority::MANAGE];
    }

    public function mount(?string $reference = null): void
    {
        $this->authorizeBeforeLookup();
        if ($reference === null) {
            return;
        }

        $record = $this->record($reference);
        abort_unless($record->status->editable(), 404);
        $this->reference = $record->reference;
        foreach (['school_name', 'county_id', 'district_id', 'category_id', 'address', 'latitude', 'longitude', 'location_method', 'location_accuracy_m', 'operating_currency', 'plan_key'] as $field) {
            $this->{$field} = (string) $record->{$field};
        }
        $this->estimated_enrolment = (string) $record->estimated_enrolment;
        $this->level_ids = array_map('strval', $record->level_ids ?? []);
        if ($this->showContacts()) {
            app(AuditLogger::class)->recordRead('onboarding.contacts_viewed', $record, actor: AuditActor::fromUser($this->actor())); // S12-6
            foreach (['principal_name', 'principal_phone', 'principal_email', 'admin_name', 'admin_email', 'admin_phone'] as $field) {
                $this->{$field} = (string) $record->{$field};
            }
        }
    }

    public function updatedCountyId(): void
    {
        $this->district_id = '';
    }

    public function save(OnboardingService $service): void
    {
        $data = [];
        foreach (OnboardingService::FIELDS as $field) {
            $data[$field] = $this->{$field};
        }
        $data['level_ids'] = $this->level_ids;
        if ($this->reference !== null && ! $this->showContacts()) {
            $data = array_diff_key($data, array_flip(['principal_name', 'principal_phone', 'principal_email', 'admin_name', 'admin_email', 'admin_phone']));
        }

        $this->validate([
            'principalPhoto' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'schoolPhoto' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ], [], ['principalPhoto' => 'Principal photo', 'schoolPhoto' => 'school photo']);

        $record = null;
        $ok = $this->attempt(function () use ($service, $data, &$record) {
            $record = $this->reference === null
                ? $service->createDraft($this->actor(), $data)
                : $service->update($this->actor(), $this->record($this->reference), $data);
            foreach (['principal' => $this->principalPhoto, 'school' => $this->schoolPhoto] as $kind => $upload) {
                if ($upload instanceof TemporaryUploadedFile) {
                    $service->attachPhoto($this->actor(), $record, $kind, (string) file_get_contents($upload->getRealPath()), $upload->getClientOriginalExtension());
                }
            }
        }, 'Saved.');

        if ($ok && $record instanceof OnboardingRecord) {
            session()->flash('alt.toast', ['type' => 'success', 'message' => 'The onboarding record is saved as a draft.']);
            $this->redirectRoute('platform.onboarding.show', ['reference' => $record->reference]);
        }
    }

    public function render(OnboardingService $service): View
    {
        return view('platform-admin::livewire.onboarding-form', [
            'options' => $service->options($this->county_id),
            'showContacts' => $this->reference === null || $this->showContacts(),
            'styleUrl' => rtrim((string) config('alt.mapping.tiles.url'), '/').'/styles/'.config('alt.mapping.tiles.style').'/style.json',
        ]);
    }

    private function showContacts(): bool
    {
        return $this->can(OnboardingAuthority::CONTACTS);
    }

    private function record(string $reference): OnboardingRecord
    {
        return OnboardingRecord::query()->where('reference', $reference)->first() ?? abort(404);
    }
}
