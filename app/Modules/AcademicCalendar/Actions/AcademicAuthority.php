<?php

declare(strict_types=1);

namespace App\Modules\AcademicCalendar\Actions;

use App\Modules\Authorization\Access\Permissions;
use App\Modules\Authorization\Policies\FeatureGate;
use App\Modules\FeatureManagement\Runtime\FeatureAction;
use App\Modules\Identity\Contracts\Identity;
use App\Modules\Identity\Models\SchoolUser;
use App\Modules\Identity\Support\AuthGuard;
use App\Modules\Tenancy\Support\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * Server-side authority for every academic calendar action (§16, §18.5; ACS-01–ACS-07): a school STAFF account of the
 * school resolved for this request (TEN-03), not suspended, holding the permission, with the Academic Year & Session
 * feature (academic_year) permitting the action. Checked inside every action, never only by hiding a control.
 *
 *  - academic.structure_manage: years, structures, levels, curriculum, and REQUESTING a correction.
 *  - academic.structure_correction_approve: approving or rejecting a correction (D-60; never the requester).
 */
final class AcademicAuthority
{
    public const FEATURE = 'academic_year';

    public const MANAGE = 'academic.structure_manage';

    public const APPROVE = 'academic.structure_correction_approve';

    public function __construct(
        private readonly Permissions $permissions,
        private readonly FeatureGate $features,
        private readonly TenantContext $context,
    ) {}

    public function allows(?Identity $user, string $permission, FeatureAction $action = FeatureAction::View): bool
    {
        return $user instanceof SchoolUser && $user->authGuard() === AuthGuard::School && $user->authGuard()->userType() === 'staff'
            && ! $user->isSuspended() && $user->schoolTenantId() !== null && $user->schoolTenantId() === $this->context->tenantId()
            && $this->permissions->has($user, $permission) && $this->features->allows(self::FEATURE, $action->value);
    }

    /** May view the academic screens at all (either permission). */
    public function allowsAny(?Identity $user): bool
    {
        return $this->allows($user, self::MANAGE) || $this->allows($user, self::APPROVE);
    }

    /** @phpstan-assert SchoolUser $user */
    public function require(?Identity $user, string $permission): void
    {
        if (! $this->allows($user, $permission, FeatureAction::Write)) {
            throw new AuthorizationException('You are not permitted to do this.');
        }
    }
}
