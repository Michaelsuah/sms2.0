<?php

declare(strict_types=1);

namespace App\Modules\Authorization\Menus;

use App\Modules\Authorization\Access\Permissions;
use App\Modules\Authorization\Catalog\PermissionCatalog;
use App\Modules\Authorization\Policies\FeatureGate;
use App\Modules\Identity\Contracts\Identity;
use App\Modules\Identity\Support\AuthGuard;

/**
 * Menus per domain, built from the signed-in identity's permissions (§16.3 "each domain has its own ... menus", AUZ-01).
 * PRESENTATION ONLY: hiding an entry is never the control (§8.7.3); the route middleware and policies are. A menu is
 * built only from items registered for the identity's own guard, so a governance officer can never be shown a
 * platform entry. Modules register their items in their service providers. Permissions are resolved per call
 * (request/job scoped), never kept in this long-lived registry (code review S7).
 * Prompt 08 (AC4, §8.7.4): an entry appears only when its feature's state permits viewing for the current school,
 * so inactive modules show no menus. Still presentation only: the feature gate is enforced server-side.
 */
final class DomainMenu
{
    /** @var list<MenuItem> */
    private array $items = [];

    public function register(MenuItem $item): void
    {
        $this->items[] = $item;
    }

    /** @return list<MenuItem> */
    public function for(AuthGuard $guard, Identity $user): array
    {
        if ($user->authGuard() !== $guard) {
            return [];
        }

        return array_values(array_filter($this->items, fn (MenuItem $item) => $item->guard === $guard
            && ($item->permission === null || app(Permissions::class)->hasAny($user, explode('|', $item->permission)))
            && $this->featureVisible($user, $item)));
    }

    private function featureVisible(Identity $user, MenuItem $item): bool
    {
        $feature = $item->feature;
        if ($feature === null && $item->permission !== null) {
            // "a|b" (Prompt 12): any of several permissions opens the screen; the first names the feature.
            $feature = PermissionCatalog::find($user->authGuard()->auditDomain(), explode('|', $item->permission)[0])?->featureKey;
            if ($feature === null) {
                return false;
            }
        }

        return $feature === null || app(FeatureGate::class)->allows($feature, 'view');
    }
}
