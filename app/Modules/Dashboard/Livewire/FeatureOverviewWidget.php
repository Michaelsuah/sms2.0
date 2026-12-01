<?php

declare(strict_types=1);

namespace App\Modules\Dashboard\Livewire;

use App\Modules\Authorization\Access\Permissions;
use App\Modules\Authorization\Livewire\AuthorizesComponent;
use App\Modules\FeatureManagement\Catalog\CatalogRepository;
use App\Modules\FeatureManagement\Catalog\ReleaseStatus;
use App\Modules\FeatureManagement\Runtime\FeatureGatedComponent;
use App\Modules\Identity\Models\CentralUser;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Lazy;
use Livewire\Component;

/**
 * Platform dashboard: how far the feature catalog is released (§8.7, §30.2 "summary cards and key statistics").
 * Central data only (the catalog), read through the Feature Management repository; no school data.
 */
#[Lazy]
final class FeatureOverviewWidget extends Component
{
    use AuthorizesComponent;
    use FeatureGatedComponent;

    protected function featureKey(): string
    {
        return 'platform.features';
    }

    protected function authorizeComponent(): bool
    {
        $user = auth('platform')->user();

        return $user instanceof CentralUser && app(Permissions::class)->has($user, 'features.activate');
    }

    public function placeholder(): View
    {
        return view('dashboard::widgets.loading', ['title' => 'Feature catalog']);
    }

    public function render(CatalogRepository $catalog): View
    {
        $counts = array_fill_keys(array_map(fn (ReleaseStatus $s) => $s->value, ReleaseStatus::cases()), 0);
        foreach ($catalog->features() as $feature) {
            $counts[$feature->release_status->value]++;
        }

        return view('dashboard::widgets.feature-overview', [
            'stats' => array_map(fn (ReleaseStatus $s) => ['label' => $s->label(), 'value' => $counts[$s->value]], ReleaseStatus::cases()),
            'catalogUrl' => route('platform.features.catalog'),
        ]);
    }
}
