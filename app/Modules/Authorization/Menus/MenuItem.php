<?php

declare(strict_types=1);

namespace App\Modules\Authorization\Menus;

use App\Modules\Identity\Support\AuthGuard;

/** One menu entry of one guard's area. $permission null = every signed-in identity of that guard. */
final readonly class MenuItem
{
    public function __construct(
        public AuthGuard $guard,
        public string $label,
        public string $route,
        public ?string $permission = null,
    ) {}
}
