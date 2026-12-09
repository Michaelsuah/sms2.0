<?php

declare(strict_types=1);

namespace App\Modules\LearnerIdentity\Service;

use App\Modules\Authorization\Access\Permissions;
use App\Modules\Authorization\Policies\FeatureGate;
use App\Modules\FeatureManagement\Runtime\FeatureAction;
use App\Modules\Identity\Contracts\Identity;
use App\Modules\Identity\Models\CentralUser;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * Platform-side authority of the Learner Identity Service (§16.1.1 Learner Identity Reviewer, §10.2.2 G, D-60 row 3):
 * a PLATFORM account, not suspended, holding the permission, with the Learner Identity Service released. Governance and
 * school accounts are always refused.
 *
 *  - learner_identity.review: see the review queue and dismiss an item as "not the same learner".
 *  - learner_identity.manage: propose, approve and execute corrections, merges and unmerges (never the same person
 *    for propose and approve; ApprovalService refuses self-approval).
 */
final class IdentityAuthority
{
    public const FEATURE = 'platform.learner_identity';

    public const REVIEW = 'learner_identity.review';

    public const MANAGE = 'learner_identity.manage';

    public function __construct(
        private readonly Permissions $permissions,
        private readonly FeatureGate $features,
    ) {}

    public function allows(?Identity $user, string $permission, FeatureAction $action = FeatureAction::View): bool
    {
        return $user instanceof CentralUser && $user->domain === 'platform' && ! $user->isSuspended()
            && $this->permissions->has($user, $permission) && $this->features->allows(self::FEATURE, $action->value);
    }

    public function allowsAny(?Identity $user): bool
    {
        return $this->allows($user, self::REVIEW) || $this->allows($user, self::MANAGE);
    }

    /** @phpstan-assert CentralUser $user */
    public function require(?Identity $user, string $permission): void
    {
        if (! $this->allows($user, $permission, FeatureAction::Write)) {
            throw new AuthorizationException('You are not permitted to do this.');
        }
    }
}
