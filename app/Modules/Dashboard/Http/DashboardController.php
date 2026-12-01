<?php

declare(strict_types=1);

namespace App\Modules\Dashboard\Http;

use App\Modules\Dashboard\Widgets\DashboardBuilder;
use App\Modules\Dashboard\Widgets\WidgetVisibility;
use App\Modules\Identity\Contracts\Identity;
use App\Modules\Identity\Mfa\MfaRequirement;
use App\Modules\Identity\Support\AuthGuard;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\View\View;

/**
 * The signed-in home of every domain: the person's role dashboard (§30.2). Authorization is in the route middleware
 * (domain, auth, tenant, session, device, MFA); each widget is filtered by DashboardBuilder (group, permission,
 * scope, feature state) and each Livewire widget authorizes itself again.
 */
final class DashboardController
{
    public function __invoke(string $guard, DashboardBuilder $dashboards, MfaRequirement $mfa): View
    {
        $guard = AuthGuard::from($guard);
        $user = auth($guard->value)->user();
        if (! $user instanceof Identity || $user->authGuard() !== $guard) {
            throw new AuthenticationException;
        }

        return view('dashboard::home', [
            'guard' => $guard,
            'user' => $user,
            'sections' => $dashboards->for($user),
            'offerMfa' => ! $mfa->hasConfirmedFactor($user),
            'mfaUrl' => route($guard->route('mfa.enrol')),
            'sessionsUrl' => route($guard->route('sessions')),
            'devPlaceholders' => WidgetVisibility::placeholdersEnabled(),
        ]);
    }
}
