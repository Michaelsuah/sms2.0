<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Actions;

use App\Modules\Authorization\Access\Permissions;
use App\Modules\Authorization\Policies\FeatureGate;
use App\Modules\FeatureManagement\Runtime\FeatureAction;
use App\Modules\Identity\Models\CentralUser;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * Server-side authority for every onboarding, provisioning, profile and support action on the platform side (PLT-01,
 * PLT-02, §8.4, §16.1). Checked inside the actions, not only on routes: platform domain + permission + feature state of
 * Tenant & School Management (platform.tenancy). Support access is a foundation permission (foundation.tenancy).
 */
final class OnboardingAuthority
{
    public const MANAGE = 'onboarding.manage';

    public const APPROVE = 'onboarding.approve';

    public const CONTACTS = 'onboarding.contacts_view';

    public const PROVISION = 'tenant.provision';

    public const SUPPORT = 'support.access';

    public const AUDIT = 'audit.view';

    public const BACKUP = 'backup.manage';

    public function __construct(private readonly Permissions $permissions, private readonly FeatureGate $features) {}

    public function allows(?CentralUser $user, string $permission, FeatureAction $action = FeatureAction::View): bool
    {
        if ($user === null || $user->domain !== 'platform' || $user->isSuspended() || ! $this->permissions->has($user, $permission)) {
            return false;
        }

        return in_array($permission, [self::SUPPORT, self::AUDIT, self::BACKUP], true) || $this->features->allows('platform.tenancy', $action->value);
    }

    /** True for any of the permissions (console screens open to several roles). */
    public function allowsAny(?CentralUser $user, string ...$permissions): bool
    {
        foreach ($permissions as $permission) {
            if ($this->allows($user, $permission)) {
                return true;
            }
        }

        return false;
    }

    public function require(CentralUser $user, string $permission): void
    {
        if (! $this->allows($user, $permission, FeatureAction::Write)) {
            throw new AuthorizationException('Only an AfroLandTech platform administrator with the right permission can do this.');
        }
    }
}
