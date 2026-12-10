<?php

declare(strict_types=1);

namespace Tests\Authorization\Support;

use App\Modules\Authorization\Catalog\RoleTemplates;
use App\Modules\Identity\Contracts\Identity;
use App\Modules\Identity\Models\CentralRole;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Models\SchoolUser;
use App\Modules\Identity\Support\AuthGuard;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\Audit\AuditDomain;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\Fixtures\FeatureManagement\Features;
use Tests\Fixtures\Identity\Identities;
use Tests\TestCase;

/**
 * Drives tests/Authorization/matrix.php (Prompt 07 task 10, AC6): every role template of every domain, plus "guest",
 * against every route of the application.
 *
 * A role is written "<bucket>:<role key>", the bucket being the guard the identity signs in with (platform,
 * governance, school, student, parent). Expected statuses are looked up most specific first: "<bucket>:<role>", then
 * "<bucket>", then "*".
 */
final class MatrixRunner
{
    public const BUCKETS = ['guest', 'platform', 'governance', 'school', 'student', 'parent'];

    /** @return array<string, array{0: string, 1: string}> label => [bucket, role key] */
    public static function roles(): array
    {
        $roles = ['guest' => ['guest', '']];

        foreach ([AuditDomain::Platform, AuditDomain::Governance, AuditDomain::School] as $domain) {
            foreach (array_keys(RoleTemplates::forDomain($domain)) as $key) {
                $bucket = match (true) {
                    $domain !== AuditDomain::School => $domain->value,
                    $key === 'student' => 'student',
                    $key === 'parent' => 'parent',
                    default => 'school',
                };
                $roles["{$bucket}:{$key}"] = [$bucket, $key];
            }
        }

        return $roles;
    }

    /** Every application route, keyed by name, or "METHOD uri" for the few unnamed framework routes. @return array<string, LaravelRoute> */
    public static function routes(): array
    {
        $routes = [];

        foreach (Route::getRoutes()->getRoutes() as $route) {
            // Registered only inside Livewire's own test helpers, never in the application.
            if (str_starts_with($route->uri(), 'livewire-unit-test-endpoint')) {
                continue;
            }

            $method = collect($route->methods())->reject(fn ($m) => $m === 'HEAD')->first();
            // Livewire's asset prefix is a per-installation hash; unnamed routes are keyed with it normalised.
            $routes[$route->getName() ?? $method.' '.preg_replace('/^livewire-[0-9a-f]+/', 'livewire-*', $route->uri())] = $route;
        }

        ksort($routes);

        return $routes;
    }

    /** Signs in a fresh identity holding exactly the given template role; null for guest. */
    public static function signIn(string $bucket, string $roleKey, ?Tenant $school): ?Identity
    {
        // Prompt 08: the real feature catalog, as seeded in every environment. Routes of unreleased features answer 404.
        Features::catalog();

        if ($bucket === 'guest') {
            return null;
        }

        if ($bucket === 'platform' || $bucket === 'governance') {
            Identities::centralCatalog();
            $user = Identities::central($bucket);
            // Attached directly: the matrix tests what each template can reach, not the grant rules (RoleManager
            // refuses principal_reporting without a verified link; that is tested in Ac1).
            $user->roles()->attach(CentralRole::query()->where('key', $roleKey)->value('id'));
            Identities::fullySignedIn($user);

            return $user;
        }

        $type = ['school' => 'staff', 'student' => 'student', 'parent' => 'parent'][$bucket];
        $user = Identities::in($school, function () use ($type, $roleKey) {
            $user = SchoolUser::factory()->create(['user_type' => $type]);
            $user->roles()->attach(Role::query()->where('key', $roleKey)->value('id'));

            return $user;
        });
        Identities::fullySignedIn($user, $school);

        return $user;
    }

    /**
     * Sends one request for $route as the current session and returns the status. Parameters get syntactically valid
     * values that match no record. Sign-out routes of the identity's own guard should be sent last.
     */
    public static function status(TestCase $test, LaravelRoute $route): int
    {
        $method = collect($route->methods())->reject(fn ($m) => $m === 'HEAD')->first();
        $samples = [
            'token' => Str::random(48), 'school' => 'ZZ1', 'user' => (string) Str::ulid(), 'action' => 'mfa-reset',
            'scope' => 'central', 'file' => (string) Str::ulid(), 'component' => 'x', 'filename' => 'x.png',
            // Prompt 12: well-formed values that match no record.
            'reference' => 'ONB-ZZZZZZZZ', 'kind' => 'school', 'code' => '99999999', 'session' => strtolower((string) Str::ulid()),
            // Prompt 14: a well-formed capture id that matches no record.
            'location' => (string) Str::ulid(),
            // Prompt 15: a well-formed structure id that matches no record (the permitted role then gets 404).
            'structure' => strtolower((string) Str::ulid()),
            // Prompt 16: well-formed student and applicant ids that match no record.
            'student' => strtolower((string) Str::ulid()), 'applicant' => strtolower((string) Str::ulid()),
            // Prompt 17: a well-formed staff record id that matches no record.
            'staff' => strtolower((string) Str::ulid()),
        ];
        $uri = '/'.ltrim(preg_replace_callback('/\{(\w+)\??\}/', fn ($m) => $samples[$m[1]] ?? 'x', $route->uri()), '/');

        Identities::fresh();

        return $test->call($method, $uri, $method === 'GET' ? [] : ['reason' => 'Permission matrix check'])->getStatusCode();
    }

    /** @param array<string, int> $expect */
    public static function expected(array $expect, string $label): ?int
    {
        [$bucket] = explode(':', $label.':');

        return $expect[$label] ?? $expect[$bucket] ?? $expect['*'] ?? null;
    }

    public static function guardOf(string $bucket): ?AuthGuard
    {
        return $bucket === 'guest' ? null : AuthGuard::from($bucket);
    }
}
