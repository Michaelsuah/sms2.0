<?php

declare(strict_types=1);

namespace App\Modules\Identity\Auth;

use App\Modules\Identity\Models\SchoolUser;
use App\Modules\Identity\Sessions\RequestSession;
use App\Modules\Identity\Support\SchoolScope;
use App\Modules\Tenancy\Http\Middleware\ResolveTenant;
use App\Modules\Tenancy\Support\TenantContext;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\UserProvider;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Hashing\Hasher;

/**
 * Loads a school identity of one user type (staff, student, parent) from ONE school database (TEN-03, §11 of
 * Prompt 06): the school bound to the session at sign-in (ResolveTenant::SESSION_KEY). Nothing in the request can
 * choose another school. When a different school is already resolved in this request, nothing is returned, so a
 * session issued for school A can never load a user under school B (AC5).
 */
final class SchoolUserProvider implements UserProvider
{
    public function __construct(
        private readonly Container $container,
        private readonly Hasher $hasher,
        private readonly string $userType,
    ) {}

    public function retrieveById($identifier): ?Authenticatable
    {
        if (! is_string($identifier) || $identifier === '') {
            return null;
        }

        $bound = $this->sessionTenantId();
        $active = $this->container->make(TenantContext::class)->raw()?->tenantId;
        $find = fn () => SchoolUser::query()->where('user_type', $this->userType)->find($identifier);

        if ($active !== null) {
            return $bound === $active ? $find() : null;
        }

        $tenant = $this->container->make(SchoolScope::class)->tenantById($bound);

        return $tenant === null ? null : $this->container->make(SchoolScope::class)->run($tenant, $find);
    }

    public function retrieveByToken($identifier, #[\SensitiveParameter] $token): ?Authenticatable
    {
        return null;
    }

    public function updateRememberToken(Authenticatable $user, #[\SensitiveParameter] $token): void {}

    /**
     * Only inside an already resolved school (the sign-in flow resolves it from the school code first).
     *
     * @param  array<string, mixed>  $credentials
     */
    public function retrieveByCredentials(#[\SensitiveParameter] array $credentials): ?Authenticatable
    {
        $identifier = $credentials['identifier'] ?? null;

        if (! is_string($identifier) || $this->container->make(TenantContext::class)->raw() === null) {
            return null;
        }

        return SchoolIdentifier::find($this->userType, $identifier);
    }

    /** @param array<string, mixed> $credentials */
    public function validateCredentials(Authenticatable $user, #[\SensitiveParameter] array $credentials): bool
    {
        return is_string($credentials['password'] ?? null) && $this->hasher->check($credentials['password'], $user->getAuthPassword());
    }

    /** @param array<string, mixed> $credentials */
    public function rehashPasswordIfRequired(Authenticatable $user, #[\SensitiveParameter] array $credentials, bool $force = false): void {}

    private function sessionTenantId(): ?string
    {
        if (! $this->container->bound('request')) {
            return null;
        }

        $request = $this->container->make('request');
        $value = RequestSession::of($request)->get(ResolveTenant::SESSION_KEY);

        return is_string($value) ? $value : null;
    }
}
