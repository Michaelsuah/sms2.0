<?php

declare(strict_types=1);

namespace App\Modules\Mapping\Actions;

use App\Modules\Authorization\Access\Permissions;
use App\Modules\Authorization\Policies\FeatureGate;
use App\Modules\FeatureManagement\Runtime\FeatureAction;
use App\Modules\Identity\Contracts\Identity;
use App\Modules\Identity\Models\CentralUser;
use App\Modules\Identity\Models\SchoolUser;
use App\Modules\Identity\Support\AuthGuard;
use App\Modules\Tenancy\Support\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * Server-side authority for every School Network Mapping action (§8.8, §16, MAP-01, MAP-03): the domain, the
 * permission, an unsuspended account and the feature state of School Network Mapping (platform.mapping), checked
 * inside each action and endpoint, never only by hiding a control (§8.8.1 "Restrictions are enforced on the server").
 *
 *  - platform map.view (D14-1): the internal map and list; location.verify: verify or reject (D-60, maker ≠ checker);
 *    onboarding.manage: capture or update a location (D14-4).
 *  - governance map.view: the map within the assigned scope (GeoScope, D-39).
 *  - school location.propose_correction: propose a correction of the RESOLVED school's own location.
 */
final class MapAuthority
{
    public const FEATURE = 'platform.mapping';

    public const VIEW = 'map.view';

    public const VERIFY = 'location.verify';

    public const CAPTURE = 'onboarding.manage';

    public const PROPOSE = 'location.propose_correction';

    public function __construct(
        private readonly Permissions $permissions,
        private readonly FeatureGate $features,
        private readonly TenantContext $context,
    ) {}

    public function allows(?Identity $user, string $permission, FeatureAction $action = FeatureAction::View): bool
    {
        if ($user === null || $user->isSuspended() || ! $this->permissions->has($user, $permission)) {
            return false;
        }
        if ($user instanceof SchoolUser && ! $this->ownSchool($user)) {
            return false;
        }

        return $this->features->allows(self::FEATURE, $action->value);
    }

    public function allowsPlatform(?CentralUser $user, string $permission, FeatureAction $action = FeatureAction::View): bool
    {
        return $user !== null && $user->domain === 'platform' && $this->allows($user, $permission, $action);
    }

    public function allowsGovernance(?CentralUser $user): bool
    {
        return $user !== null && $user->domain === 'governance' && $this->allows($user, self::VIEW);
    }

    public function require(Identity $user, string $permission, string $domain): void
    {
        $inDomain = $user instanceof CentralUser ? $user->domain === $domain : $domain === 'school';
        if (! $inDomain || ! $this->allows($user, $permission, FeatureAction::Write)) {
            throw new AuthorizationException('You are not permitted to do this.');
        }
    }

    /** A school user acts only for the school resolved for this request (TEN-03); nothing from the request picks one. */
    private function ownSchool(SchoolUser $user): bool
    {
        return $user->authGuard() === AuthGuard::School && $user->schoolTenantId() !== null && $user->schoolTenantId() === $this->context->tenantId();
    }
}
