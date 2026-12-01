<?php

declare(strict_types=1);

namespace App\Modules\FeatureManagement\Preview;

use Illuminate\Contracts\Container\Container;

final class PendingItemsRegistry
{
    public function __construct(private readonly Container $container) {}

    /**
     * @param  list<string>  $featureKeys
     * @return list<PendingItemsProvider>
     */
    public function for(array $featureKeys): array
    {
        $providers = [];
        foreach ($this->container->tagged(PendingItemsProvider::TAG) as $provider) {
            if ($provider instanceof PendingItemsProvider && in_array($provider->featureKey(), $featureKeys, true)) {
                $providers[] = $provider;
            }
        }

        return $providers;
    }

    /**
     * Current pending items of these features in the resolved school, by ref.
     *
     * @param  list<string>  $featureKeys
     * @return array<string, array{item: PendingItem, provider: PendingItemsProvider}>
     */
    public function collect(array $featureKeys): array
    {
        $out = [];
        foreach ($this->for($featureKeys) as $provider) {
            foreach ($provider->pendingItems() as $item) {
                $out[$item->ref()] = ['item' => $item, 'provider' => $provider];
            }
        }

        return $out;
    }
}
