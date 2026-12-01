<?php

declare(strict_types=1);

namespace Tests\Fixtures\FeatureManagement;

use App\Modules\FeatureManagement\Preview\PendingItem;
use App\Modules\FeatureManagement\Preview\PendingItemsProvider;

/** The sample module's pending items: loans still "pending" (test suite only). */
final class SamplePendingItems implements PendingItemsProvider
{
    public function featureKey(): string
    {
        return SampleModule::FEATURE;
    }

    public function pendingItems(): array
    {
        return SampleModule::db()->table(SampleModule::TABLE)->where('status', 'pending')->orderBy('id')->get()
            ->map(fn ($row) => new PendingItem(SampleModule::FEATURE, 'sample_loan', (string) $row->id, 'Pending loan request '.substr((string) $row->id, -4)))
            ->all();
    }

    public function cancel(PendingItem $item, string $reason): void
    {
        // Cancelled, never deleted.
        SampleModule::db()->table(SampleModule::TABLE)->where('id', $item->reference)->update(['status' => 'cancelled', 'cancel_reason' => $reason]);
    }
}
