<?php

declare(strict_types=1);

namespace App\Modules\SchoolConfig\Livewire;

use App\Modules\SchoolConfig\SchoolConfigAuthority;
use App\Modules\SchoolConfig\Settings\SchoolConfiguration;
use App\Support\Files\FileStore;
use App\Support\Files\TenantFileObject;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/** School settings: display name and branding, logo, timezone display, operating currency, terminology (§8.3, §15.1, §22; PLT-04). */
#[Layout('platform-admin::layout')]
#[Title('School settings')]
final class SettingsPage extends Component
{
    use ConfigPage;
    use WithFileUploads;

    public string $display_name = '';

    public string $primary_colour = '';

    public string $accent_colour = '';

    /** @var TemporaryUploadedFile|null */
    public $logo = null;

    public string $timezone = '';

    public string $currency = '';

    /** @var array<string, string> */
    public array $terms = [];

    protected function access(): array
    {
        return SchoolConfigAuthority::CONFIG;
    }

    public function mount(SchoolConfiguration $config): void
    {
        $b = $config->branding();
        $this->display_name = $b['display_name'];
        $this->primary_colour = $b['primary_colour'];
        $this->accent_colour = $b['accent_colour'];
        $this->timezone = $config->timezone();
        $this->currency = $config->operatingCurrency();
        $this->terms = $config->terminology();
    }

    public function saveBranding(SchoolConfiguration $config): void
    {
        $this->attempt(fn () => $config->saveBranding($this->user(), $this->display_name, $this->primary_colour, $this->accent_colour), 'Branding saved.');
    }

    public function saveLogo(SchoolConfiguration $config): void
    {
        $this->validate(['logo' => ['required', 'file', 'mimes:png,jpg,jpeg,webp', 'max:512']], [], ['logo' => 'logo']);
        $file = $this->logo;
        if ($this->attempt(fn () => $file instanceof TemporaryUploadedFile
            ? $config->saveLogo($this->user(), (string) file_get_contents($file->getRealPath()), $file->getClientOriginalExtension())
            : ['logo' => 'Choose a picture.'], 'Logo saved.')) {
            $this->logo = null;
        }
    }

    public function saveTimezone(SchoolConfiguration $config): void
    {
        $this->attempt(fn () => $config->saveTimezone($this->user(), $this->timezone), 'Timezone saved.');
    }

    public function saveCurrency(SchoolConfiguration $config): void
    {
        $this->attempt(fn () => $config->saveCurrency($this->user(), $this->currency), 'Operating currency saved.');
    }

    public function saveTerminology(SchoolConfiguration $config): void
    {
        $this->attempt(fn () => $config->saveTerminology($this->user(), $this->terms), 'Words saved.');
    }

    public function render(SchoolConfiguration $config, FileStore $files): View
    {
        $logoId = $config->branding()['logo_file_id'];
        $logo = $logoId === null ? null : TenantFileObject::query()->find($logoId);

        return view('school-config::settings', [
            'logoUrl' => $logo === null ? null : $files->temporaryUrl($logo, $this->user()),
            'timezones' => array_combine($zones = array_merge(\DateTimeZone::listIdentifiers(\DateTimeZone::AFRICA), ['UTC']), $zones),
            'termHelp' => array_map(fn (array $t) => $t[1], SchoolConfiguration::TERMS),
            'writable' => $this->featureIsWritable(),
        ]);
    }
}
