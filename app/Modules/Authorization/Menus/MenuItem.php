<?php

declare(strict_types=1);

namespace App\Modules\Authorization\Menus;

use App\Modules\Identity\Support\AuthGuard;

/**
 * One menu entry of one guard's area. $permission null = every signed-in identity of that guard. $feature is the
 * catalog key whose state must permit viewing (§8.7.4 "Inactive: module hidden from menus"); when null, the feature
 * of $permission is used; with neither, the entry is a foundation page (sign-in, sessions). $icon: a Lucide icon
 * name shown beside the label in the sidebar (Prompt 09, D-64); presentation only.
 */
final readonly class MenuItem
{
    public function __construct(
        public AuthGuard $guard,
        public string $label,
        public string $route,
        public ?string $permission = null,
        public ?string $feature = null,
        public ?string $icon = null,
    ) {}
}
