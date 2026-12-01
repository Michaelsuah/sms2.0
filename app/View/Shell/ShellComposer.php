<?php

declare(strict_types=1);

namespace App\View\Shell;

use App\Modules\Authorization\Menus\DomainMenu;
use App\Modules\Identity\Admin\DomainSwitch;
use App\Modules\Identity\Contracts\Identity;
use App\Modules\Identity\Support\AuthGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\View\View;

/**
 * Prepares the Shell for <x-alt.layout.app> (Prompt 09). The guard is taken from the route name ("platform.…",
 * "school.…", "student.…"), never from input, and the menu from DomainMenu, which already filters by guard,
 * permission and feature state (§16.3, §8.7.4). A governance user therefore never sees a platform entry (§30.2).
 * Presentation only: every route still authorizes on the server.
 */
final class ShellComposer
{
    private const LABELS = [
        'platform' => 'AfroLandTech Platform',
        'governance' => 'Education governance',
        'school' => 'School',
        'student' => 'Student portal',
        'parent' => 'Parent portal',
    ];

    public function __construct(private readonly Request $request, private readonly DomainMenu $menu, private readonly DomainSwitch $switch) {}

    public function compose(View $view): void
    {
        if (! array_key_exists('shell', $view->getData()) || ! $view->getData()['shell'] instanceof Shell) {
            $view->with('shell', $this->build());
        }
    }

    public function build(): Shell
    {
        $guard = $this->guard();
        $user = $guard === null ? null : auth($guard->value)->user();

        if ($guard === null || ! $user instanceof Identity || $user->authGuard() !== $guard) {
            return Shell::guest();
        }

        $menu = [];
        foreach ($this->menu->for($guard, $user) as $item) {
            if (! Route::has($item->route)) {
                continue;
            }
            $menu[] = [
                'label' => $item->label,
                'url' => route($item->route),
                'icon' => $item->icon ?? 'circle',
                'active' => $this->request->routeIs($item->route) || ($item->route !== $guard->homeRoute() && $this->request->routeIs($item->route.'.*')),
            ];
        }

        $target = $this->switch->availableTarget($guard, $user);

        return new Shell(
            domain: $guard->value,
            menuDomain: $guard->domain(),
            domainLabel: self::LABELS[$guard->value],
            userName: $user->displayName(),
            homeUrl: route($guard->homeRoute()),
            menu: $menu,
            sessionsUrl: Route::has($guard->route('sessions')) ? route($guard->route('sessions')) : null,
            logoutUrl: route($guard->route('logout')),
            switch: $target === null ? null : [
                'label' => $target === 'governance' ? 'Switch to school reporting (governance)' : 'Switch to my school',
                'url' => route($guard->route('switch-domain')),
            ],
        );
    }

    private function guard(): ?AuthGuard
    {
        $name = (string) $this->request->route()?->getName();
        $prefix = strstr($name, '.', true) ?: $name;

        return AuthGuard::tryFrom($prefix);
    }
}
