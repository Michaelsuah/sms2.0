<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Route;
use Tests\Fixtures\Identity\Identities;

// Prompt 06 (§16.3, D-61, AC1): every route of a signed-in domain runs auth → (tenant) → session → device → MFA for
// ONE guard. Only sign-in, password reset, MFA enrolment/challenge and sign-out may skip the MFA gate. A new route
// that forgets a control fails here.

uses(RefreshDatabase::class);

const P06_PUBLIC_IDENTITY_ROUTES = ['/\.login$/', '/\.password\.(request|reset)$/', '/\.activate$/']; // Prompt 12: activation links (D6-5)
const P06_MFA_PENDING_ROUTES = ['/\.mfa\.(enrol|challenge)$/', '/\.logout$/'];

/** @return list<LaravelRoute> */
function domainRoutes(): array
{
    return array_values(array_filter(Route::getRoutes()->getRoutes(), fn (LaravelRoute $r) => preg_match('#^(platform|governance|school)(/|$)#', $r->uri()) === 1));
}

function matchesAny(string $name, array $patterns): bool
{
    foreach ($patterns as $pattern) {
        if (preg_match($pattern, $name) === 1) {
            return true;
        }
    }

    return false;
}

test('the scan finds the domain routes', function () {
    expect(count(domainRoutes()))->toBeGreaterThan(40);
});

test('every domain route is a named web route', function () {
    foreach (domainRoutes() as $route) {
        expect($route->getName())->not->toBeNull()
            ->and($route->gatherMiddleware())->toContain('web');
    }
});

test('every signed-in route authenticates with one guard and runs the session, device and MFA controls for it', function () {
    $checked = 0;

    foreach (domainRoutes() as $route) {
        $name = (string) $route->getName();

        if (matchesAny($name, P06_PUBLIC_IDENTITY_ROUTES)) {
            continue;
        }

        $middleware = $route->gatherMiddleware();
        $auth = array_values(array_filter($middleware, fn ($m) => is_string($m) && str_starts_with($m, 'auth:')));
        expect($auth)->toHaveCount(1, "{$name} must authenticate with exactly one guard");
        $guard = substr($auth[0], 5);

        expect($middleware)->toContain("identity.session:{$guard}", "identity.device:{$guard}");

        if (! in_array($guard, ['platform', 'governance'], true)) {
            expect(array_intersect($middleware, ['tenant', 'tenant:subscription', ...($guard === 'school' ? ['tenant:offboarding'] : [])]))->not->toBeEmpty("{$name} must resolve the school");
        }

        if (! matchesAny($name, P06_MFA_PENDING_ROUTES)) {
            expect($middleware)->toContain("identity.mfa:{$guard}");
            $checked++;
        }
    }

    expect($checked)->toBeGreaterThan(15);
});

test('every sensitive action needs recent re-authentication', function () {
    foreach (domainRoutes() as $route) {
        if (matchesAny((string) $route->getName(), ['/sessions\.others$/', '/identity\.administer$/', '/switch-domain$/'])) {
            expect(collect($route->gatherMiddleware())->contains(fn ($m) => is_string($m) && str_starts_with($m, 'identity.recent:')))->toBeTrue();
        }
    }
});

test('a governance or school session never opens a platform route, and the reverse', function () {
    $staff = Identities::central('platform');
    $officer = Identities::central('governance');

    $this->actingAs($officer, 'governance')->get(route('platform.home'))->assertRedirect(route('platform.login'));
    $this->actingAs($staff, 'platform')->get(route('governance.home'))->assertRedirect(route('governance.login'));
});
