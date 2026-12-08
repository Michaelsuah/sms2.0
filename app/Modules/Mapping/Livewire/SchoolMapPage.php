<?php

declare(strict_types=1);

namespace App\Modules\Mapping\Livewire;

use App\Modules\Mapping\Actions\MapAuthority;
use App\Modules\Mapping\Geo\PlatformSchoolGeo;
use App\Modules\PlatformAdmin\Livewire\ConsoleScreen;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;

/** The internal School Network Map with its list alternative (§8.8.1, MAP-03; D14-1: platform map.view). */
#[Title('School Network Map')]
final class SchoolMapPage extends ConsoleScreen
{
    use MapFilters;

    protected function permissions(): array
    {
        return [MapAuthority::VIEW];
    }

    protected function featureKey(): string
    {
        return MapAuthority::FEATURE;
    }

    public function render(): View
    {
        return view('mapping::platform.map', [
            'rows' => (new PlatformSchoolGeo(CarbonImmutable::now('UTC')))->page($this->filters(), (int) config('alt.mapping.geo.list_page_size')),
            'options' => $this->filterOptions(true),
            'geoUrl' => route('api.platform.schools.geo'),
            'styleUrl' => $this->styleUrl(),
            'query' => $this->filterQuery(),
            'canVerify' => $this->can(MapAuthority::VERIFY),
        ]);
    }
}
