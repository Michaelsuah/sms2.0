<?php

declare(strict_types=1);

namespace Tests\Fixtures\FeatureManagement;

use App\Modules\FeatureManagement\Runtime\FeatureGatedComponent;
use Livewire\Component;

/** A Livewire screen of the sample module: declares its feature key; its action is a new transaction. */
final class SampleLoanComponent extends Component
{
    use FeatureGatedComponent;

    public string $title = 'Atlas';

    protected function featureKey(): string
    {
        return SampleModule::FEATURE;
    }

    public function save(): void
    {
        $this->requireWritable();
        SampleModule::add($this->title);
    }

    public function render(): string
    {
        return '<div>Loans: {{ '.SampleModule::count().' }}</div>';
    }
}
