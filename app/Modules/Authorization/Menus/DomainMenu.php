<?php

declare(strict_types=1);

namespace App\Modules\Authorization\Menus;

use App\Modules\Authorization\Access\Permissions;
use App\Modules\Identity\Contracts\Identity;
use App\Modules\Identity\Support\AuthGuard;

/**
 * Menus per domain, built from the signed-in identity's permissions (§16.3 "each domain has its own ... menus", AUZ-01).
 * PRESENTATION ONLY: hiding an entry is never the control (§8.7.3); the route middleware and policies are. A menu is
 * built only from items registered for the identity's own guard, so a governance officer can never be shown a
 * platform entry. Modules register their items in their service providers.
 */
final class DomainMenu
{
    /** @var list<MenuItem> */
    private array $items = [];

    public function __construct(private readonly Permissions $permissions) {}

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
            && ($item->permission === null || $this->permissions->has($user, $item->permission))));
    }
}
