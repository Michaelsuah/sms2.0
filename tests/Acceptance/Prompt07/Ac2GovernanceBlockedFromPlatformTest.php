<?php

declare(strict_types=1);

use App\Modules\Authorization\Catalog\RoleTemplates;
use App\Modules\Identity\Models\CentralRole;
use App\Support\Audit\AuditDomain;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\Fixtures\Identity\Identities;

// AC2 (§33.6 "governance roles blocked from every platform route", §16.3 "even if a URL is typed directly", D-03):
// every governance role gets 403 on every /platform/* route — pages, sign-in pages, form posts, JSON and Livewire-style
// requests — and is never shown a platform menu. Prompt 07 §13 manual check: DEO pastes a /platform URL → 403.

uses(RefreshDatabase::class);

/** @return list<LaravelRoute> */
function platformRoutes(): array
{
    return array_values(array_filter(Route::getRoutes()->getRoutes(), fn (LaravelRoute $r) => preg_match('#^platform(/|$)#', $r->uri()) === 1));
}

function samplePlatformUri(LaravelRoute $route): string
{
    return '/'.preg_replace_callback('/\{(\w+)\??\}/', fn ($m) => match ($m[1]) {
        'token' => Str::random(48), 'user' => (string) Str::ulid(), 'action' => 'mfa-reset', default => 'x',
    }, $route->uri());
}

test('AC2: there are platform routes to check', function () {
    expect(count(platformRoutes()))->toBeGreaterThanOrEqual(10);
});

test('AC2: every governance role gets 403 on every platform route, however the request is made', function (string $roleKey) {
    Identities::centralCatalog();
    $officer = Identities::central('governance');
    $officer->roles()->attach(CentralRole::query()->where('key', $roleKey)->value('id'));
    Identities::fullySignedIn($officer);

    // The officer is fully signed in to governance.
    $this->get(route('governance.home'))->assertOk();

    foreach (platformRoutes() as $route) {
        $method = collect($route->methods())->reject(fn ($m) => $m === 'HEAD')->first();
        $uri = samplePlatformUri($route);

        Identities::fresh();
        $this->call($method, $uri, ['reason' => 'Typed URL attempt'])->assertForbidden();
        Identities::fresh();
        $this->json($method, $uri, ['reason' => 'Typed URL attempt'])->assertForbidden();
        Identities::fresh();
        $this->withHeader('X-Livewire', 'true')->call($method, $uri)->assertForbidden();
    }

    // A refusal never shows platform content or menus.
    Identities::fresh();
    expect($this->get('/platform')->assertForbidden()->getContent())->not->toContain('data-menu="platform"');
})->with(array_keys(RoleTemplates::forDomain(AuditDomain::Governance)));

test('AC2: platform staff are equally kept out of governance and school routes', function () {
    Identities::centralCatalog();
    $staff = Identities::central('platform');
    $staff->roles()->attach(CentralRole::query()->where('key', 'platform_super_administrator')->value('id'));
    Identities::fullySignedIn($staff);

    foreach (['/governance', '/governance/login', '/school', '/school/login', '/school/student', '/school/parent/sessions'] as $uri) {
        Identities::fresh();
        $this->get($uri)->assertForbidden();
    }
});
