<?php

declare(strict_types=1);

namespace App\Modules\FeatureManagement\Activation;

use App\Modules\Authorization\Access\Permissions;
use App\Modules\Identity\Models\CentralUser;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * Server-side authority for every feature-management change (§10 security: "Only the platform feature.activate
 * permission changes states"; the catalog key is features.activate, Prompt 07). Checked in the services themselves,
 * not only on routes, so a console, job or future API path cannot skip it. Schools can never self-activate.
 */
final class PlatformAuthority
{
    public const ACTIVATE = 'features.activate';

    public const PLANS = 'plans.manage';

    public function __construct(private readonly Permissions $permissions) {}

    public function require(CentralUser $actor, string $permission = self::ACTIVATE): void
    {
        if ($actor->domain !== 'platform' || ! $this->permissions->has($actor, $permission)) {
            throw new AuthorizationException('Only an AfroLandTech platform administrator with the right permission can do this.');
        }
    }

    public function allows(CentralUser $actor, string $permission = self::ACTIVATE): bool
    {
        return $actor->domain === 'platform' && $this->permissions->has($actor, $permission);
    }
}
