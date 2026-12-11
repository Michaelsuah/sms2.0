<?php

declare(strict_types=1);

namespace App\Modules\FeatureManagement\Preview;

/**
 * Implemented by a module that has work in progress which deactivation must not silently drop (Prompt 08 task 5,
 * §8.7.4, FEA-04). Register it in the module's service provider:
 *
 *     $this->app->tag([PayrollPendingItems::class], PendingItemsProvider::TAG);
 *
 * Both methods run INSIDE the school's own context (a tenant-aware job, ResolutionPurpose::Job); they read and change
 * only that school's database. Each pending item is then completed in the module, cancelled with a reason (cancel()),
 * or carried into Read-only (the item stays as it is, readable, and the module's jobs stop).
 * The first provider is the Notification Engine's scheduled SMS (Prompt 18, ScheduledSmsPendingItems); later modules
 * add their own.
 */
interface PendingItemsProvider
{
    public const TAG = 'features.pending_items';

    /** The catalog feature this provider reports for. */
    public function featureKey(): string;

    /** @return list<PendingItem> */
    public function pendingItems(): array;

    /** Cancel one item with the administrator's reason (audited by the module in the school log). */
    public function cancel(PendingItem $item, string $reason): void;
}
