<?php

declare(strict_types=1);

namespace App\Modules\Mapping\Livewire;

use App\Modules\Authorization\Livewire\AuthorizesComponent;
use App\Modules\FeatureManagement\Runtime\FeatureGatedComponent;
use App\Modules\Identity\Models\CentralUser;
use App\Modules\Mapping\Actions\MapAuthority;
use App\Modules\Mapping\Governance\GovernanceSchoolGeo;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * The governance School Network Map within the assigned scope (§8.8.1, §16.4, D14-3): verified schools only, minimum
 * fields; the list and the map use the same scoped repository on the server.
 */
#[Layout('platform-admin::layout')]
#[Title('School map')]
final class GovernanceMapPage extends Component
{
    use AuthorizesComponent;
    use FeatureGatedComponent;
    use MapFilters;

    protected function featureKey(): string
    {
        return MapAuthority::FEATURE;
    }

    protected function authorizeComponent(): bool
    {
        $user = auth('governance')->user();

        return $user instanceof CentralUser && app(MapAuthority::class)->allowsGovernance($user);
    }

    public function render(): View
    {
        $user = auth('governance')->user();
        abort_unless($user instanceof CentralUser, 403);
        $repository = new GovernanceSchoolGeo($user, CarbonImmutable::now('UTC'));

        return view('mapping::governance.map', [
            'rows' => $repository->page($this->filters(), (int) config('alt.mapping.geo.list_page_size')),
            'options' => $this->filterOptions(false),
            'geoUrl' => route('api.governance.schools.geo'),
            'styleUrl' => $this->styleUrl(),
            'query' => $this->filterQuery(),
        ]);
    }
}
