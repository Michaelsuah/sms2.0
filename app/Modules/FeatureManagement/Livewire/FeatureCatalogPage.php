<?php

declare(strict_types=1);

namespace App\Modules\FeatureManagement\Livewire;

use App\Modules\FeatureManagement\Activation\CatalogAdministration;
use App\Modules\FeatureManagement\Catalog\CatalogRepository;
use App\Modules\FeatureManagement\Catalog\FeatureCatalog;
use App\Modules\FeatureManagement\Catalog\ReleaseStatus;
use App\Modules\FeatureManagement\Models\FeatureDependency;
use App\Modules\FeatureManagement\Models\TenantFeatureState;
use App\Modules\FeatureManagement\Runtime\FeatureState;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;

/**
 * The catalog: entries, release status, dependencies and adoption (how many schools use each feature), §8.7.1, §8.7.2.
 */
#[Title('Feature catalog')]
final class FeatureCatalogPage extends PlatformScreen
{
    public string $search = '';

    public string $releaseKey = '';

    public string $releaseStatus = '';

    public string $releaseReason = '';

    public string $dependencyKey = '';

    public string $dependencyRequires = '';

    public string $dependencyReason = '';

    public function setRelease(): void
    {
        $this->attempt(fn () => app(CatalogAdministration::class)->setReleaseStatus(
            $this->actor(), $this->releaseKey, ReleaseStatus::tryFrom($this->releaseStatus) ?? ReleaseStatus::InDevelopment, $this->releaseReason,
        ), 'Release status changed.', 'release');
        $this->releaseReason = '';
    }

    public function addDependency(): void
    {
        $this->attempt(fn () => app(CatalogAdministration::class)->addDependency($this->actor(), $this->dependencyKey, $this->dependencyRequires, $this->dependencyReason),
            'Dependency added.', 'dependency');
        $this->dependencyReason = '';
    }

    public function removeDependency(string $id): void
    {
        $dependency = FeatureDependency::query()->findOrFail($id);
        $this->attempt(fn () => app(CatalogAdministration::class)->removeDependency($this->actor(), $dependency, $this->dependencyReason),
            'Dependency removed.', 'dependency');
    }

    public function render(CatalogRepository $catalog): View
    {
        $features = $catalog->features();
        if ($this->search !== '') {
            $needle = mb_strtolower($this->search);
            $features = array_filter($features, fn ($f) => str_contains(mb_strtolower($f->key.' '.$f->name), $needle));
        }

        $adoption = [];
        foreach (TenantFeatureState::query()->whereIn('state', [FeatureState::Active->value, FeatureState::ReadOnly->value, FeatureState::Scheduled->value])
            ->selectRaw('feature_key, state, count(*) as schools')->groupBy('feature_key', 'state')->get() as $row) {
            $adoption[(string) $row->getAttribute('feature_key')][(string) $row->getAttribute('state')] = (int) $row->getAttribute('schools');
        }

        $dependencies = [];
        foreach (FeatureDependency::query()->orderBy('requires_key')->get() as $dependency) {
            $dependencies[$dependency->feature_key][] = $dependency;
        }

        return view('features::livewire.catalog', [
            'features' => $features,
            'all' => $catalog->features(),
            'dependencies' => $dependencies,
            'adoption' => $adoption,
            'statuses' => ReleaseStatus::cases(),
            'fixed' => array_keys(array_filter(FeatureCatalog::all(), fn ($d) => FeatureCatalog::isFixed($d->key))),
        ]);
    }
}
