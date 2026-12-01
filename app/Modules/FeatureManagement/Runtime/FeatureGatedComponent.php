<?php

declare(strict_types=1);

namespace App\Modules\FeatureManagement\Runtime;

/**
 * Livewire components declare their feature key (Prompt 08 task 6, §8.7.3). Every Livewire request is a public
 * endpoint: the feature must permit viewing when the component is created (mount) and at the start of every later
 * request (hydrate). Any action that creates or changes something calls requireWritable() first, which refuses in
 * Read-only and Inactive states. Combine with AuthorizesComponent (permission) and policies (scope).
 */
trait FeatureGatedComponent
{
    /** The catalog key of the feature this component belongs to. */
    abstract protected function featureKey(): string;

    public function mountFeatureGatedComponent(): void
    {
        $this->requireFeature(FeatureAction::View);
    }

    public function hydrateFeatureGatedComponent(): void
    {
        $this->requireFeature(FeatureAction::View);
    }

    protected function requireWritable(): void
    {
        $this->requireFeature(FeatureAction::Write);
    }

    protected function featureIsWritable(): bool
    {
        return app(RuntimeFeatureGate::class)->permits($this->featureKey(), FeatureAction::Write);
    }

    private function requireFeature(FeatureAction $action): void
    {
        $gate = app(RuntimeFeatureGate::class);
        if ($gate->permits($this->featureKey(), $action)) {
            return;
        }

        $readOnly = $action === FeatureAction::Write && $gate->permits($this->featureKey(), FeatureAction::View);

        throw $readOnly ? FeatureUnavailable::readOnly() : FeatureUnavailable::notActive();
    }
}
