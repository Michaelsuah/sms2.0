<?php

declare(strict_types=1);

namespace App\Modules\TenantLifecycle\Actions;

use App\Modules\Authorization\Policies\FeatureGate;
use App\Modules\FeatureManagement\Runtime\FeatureAction;
use App\Modules\Identity\Models\CentralUser;
use App\Modules\Onboarding\Actions\OnboardingAuthority;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * Server-side authority for every platform lifecycle, deletion and tenant export action (§9.10, §19.1, §16.1): the
 * platform domain, the permission, an unsuspended account and the Tenant & School Management feature state, checked
 * inside each action (OnboardingAuthority does the domain + permission + feature check).
 */
final class LifecycleAuthority
{
    public const LIFECYCLE = 'tenant.lifecycle';

    public const APPROVE_DELETION = 'tenant.approve_deletion';

    public const EXPORT = 'tenant.export';

    public const EXPORT_APPROVE = 'tenant.export_approve';

    public const SUPER_ADMIN_ROLE = 'platform_super_administrator';

    public function __construct(private readonly OnboardingAuthority $authority) {}

    public function allows(?CentralUser $user, string $permission, FeatureAction $action = FeatureAction::View): bool
    {
        return $this->authority->allows($user, $permission, $action);
    }

    public function require(CentralUser $user, string $permission): void
    {
        if (! $this->allows($user, $permission, FeatureAction::Write)) {
            throw new AuthorizationException('Only an AfroLandTech platform administrator with the right permission can do this.');
        }
    }

    /** D-21 / D-25 / D-23: holds the Platform Super Administrator role (and may act on the platform side at all). */
    public function isSuperAdministrator(?CentralUser $user): bool
    {
        return $user !== null && $user->domain === 'platform' && ! $user->isSuspended()
            && $user->roles()->where('key', self::SUPER_ADMIN_ROLE)->exists()
            && app(FeatureGate::class)->allows('platform.tenancy', FeatureAction::Write->value);
    }

    public function requireSuperAdministrator(CentralUser $user): void
    {
        if (! $this->isSuperAdministrator($user)) {
            throw new AuthorizationException('Only a Platform Super Administrator can do this.');
        }
    }
}
