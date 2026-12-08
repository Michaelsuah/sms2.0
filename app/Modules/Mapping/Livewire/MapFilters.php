<?php

declare(strict_types=1);

namespace App\Modules\Mapping\Livewire;

use App\Modules\Mapping\Geo\GeoFilters;
use App\Modules\Mapping\Models\LocationStatus;
use App\Modules\Onboarding\Models\SchoolCategory;
use App\Modules\Onboarding\Models\SchoolLevel;
use App\Modules\Registry\Models\County;
use App\Modules\Registry\Models\District;
use App\Modules\Tenancy\Models\TenantStatus;
use Livewire\Attributes\Url;
use Livewire\WithPagination;

/**
 * Filters and list of a map screen (§8.8.1 filters; "a searchable list/table alternative"). The same validated
 * GeoFilters drive the list here and the map's GeoJSON request in the browser, so the list and the map always show the
 * same schools; the server applies scope in both.
 */
trait MapFilters
{
    use WithPagination;

    #[Url(except: '')]
    public string $q = '';

    #[Url(except: '')]
    public string $county = '';

    #[Url(except: '')]
    public string $district = '';

    #[Url(except: '')]
    public string $category = '';

    #[Url(except: '')]
    public string $level = '';

    #[Url(except: '')]
    public string $onboarding = '';

    #[Url(except: '')]
    public string $tenant_status = '';

    #[Url(except: '')]
    public string $verification = '';

    public function updated(string $property): void
    {
        if (in_array($property, ['q', 'county', 'district', 'category', 'level', 'onboarding', 'tenant_status', 'verification'], true)) {
            if ($property === 'county') {
                $this->district = '';
            }
            $this->resetPage();
            $this->dispatch('alt-map-filters', query: $this->filterQuery());
        }
    }

    protected function filters(): GeoFilters
    {
        return GeoFilters::fromInput($this->filterInput());
    }

    /** @return array<string, string> */
    protected function filterInput(): array
    {
        return array_filter(['q' => $this->q, 'county' => $this->county, 'district' => $this->district, 'category' => $this->category, 'level' => $this->level,
            'onboarding' => $this->onboarding, 'tenant_status' => $this->tenant_status, 'verification' => $this->verification], fn ($v) => $v !== '');
    }

    protected function filterQuery(): string
    {
        return http_build_query($this->filterInput());
    }

    /** @return array<string, array<string, string>> */
    protected function filterOptions(bool $platform): array
    {
        $counties = County::query()->orderBy('code')->get(['id', 'code', 'name']);
        $countyId = $counties->firstWhere('code', $this->county)?->id;
        $options = [
            'county' => $counties->mapWithKeys(fn ($c) => [$c->code => "{$c->name} ({$c->code})"])->all(),
            'district' => $countyId === null ? [] : District::query()->where('county_id', $countyId)->orderBy('code')->get(['code', 'name'])
                ->mapWithKeys(fn ($d) => [$d->code => "{$d->name} ({$d->code})"])->all(),
            'category' => SchoolCategory::query()->orderBy('position')->pluck('name', 'key')->all(),
            'level' => SchoolLevel::query()->orderBy('position')->pluck('name', 'key')->all(),
        ];
        if ($platform) {
            $options['onboarding'] = ['provisioned' => 'Provisioned', 'submitted' => 'Submitted', 'approved' => 'Approved', 'provisioning' => 'Being provisioned'];
            $options['tenant_status'] = collect(TenantStatus::cases())->mapWithKeys(fn (TenantStatus $s) => [$s->value => ucfirst(str_replace('_', ' ', $s->value))])->all();
            $options['verification'] = [LocationStatus::Verified->value => 'Verified', LocationStatus::Pending->value => 'Not verified yet', LocationStatus::Rejected->value => 'Rejected', 'none' => 'No location'];
        }

        return $options;
    }

    protected function styleUrl(): string
    {
        return rtrim((string) config('alt.mapping.tiles.url'), '/').'/styles/'.config('alt.mapping.tiles.style').'/style.json';
    }
}
