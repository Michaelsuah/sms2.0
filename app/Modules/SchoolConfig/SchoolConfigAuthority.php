<?php

declare(strict_types=1);

namespace App\Modules\SchoolConfig;

use App\Modules\Authorization\Access\Permissions;
use App\Modules\Authorization\Policies\FeatureGate;
use App\Modules\FeatureManagement\Runtime\FeatureAction;
use App\Modules\Identity\Contracts\Identity;
use App\Modules\Identity\Models\SchoolUser;
use App\Modules\Identity\Support\AuthGuard;
use App\Modules\Tenancy\Support\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * Server-side authority for the school configuration screens (§8.3, §22, PLT-04; Prompt 15 task 1): a STAFF account
 * of the resolved school, not suspended, with the permission and its feature permitting the action.
 *
 *  - config.manage (school_configuration): settings, branding, terminology, timezone, currency
 *  - users.manage (users_roles): invite staff; roles.manage (users_roles): roles and grants (§16.2)
 *  - audit.view (foundation.audit): the school audit log, including AfroLandTech support access (AUZ-05)
 */
final class SchoolConfigAuthority
{
    public const CONFIG = ['config.manage', 'school_configuration'];

    public const USERS = ['users.manage', 'users_roles'];

    public const ROLES = ['roles.manage', 'users_roles'];

    public const AUDIT = ['audit.view', 'foundation.audit'];

    public function __construct(
        private readonly Permissions $permissions,
        private readonly FeatureGate $features,
        private readonly TenantContext $context,
    ) {}

    /** @param array{0: string, 1: string} $what */
    public function allows(?Identity $user, array $what, FeatureAction $action = FeatureAction::View): bool
    {
        return $user instanceof SchoolUser && $user->authGuard() === AuthGuard::School && $user->authGuard()->userType() === 'staff'
            && ! $user->isSuspended() && $user->schoolTenantId() !== null && $user->schoolTenantId() === $this->context->tenantId()
            && $this->permissions->has($user, $what[0]) && $this->features->allows($what[1], $action->value);
    }

    /**
     * @param  array{0: string, 1: string}  $what
     *
     * @phpstan-assert SchoolUser $user
     */
    public function require(?Identity $user, array $what): void
    {
        if (! $this->allows($user, $what, FeatureAction::Write)) {
            throw new AuthorizationException('You are not permitted to do this.');
        }
    }
}
