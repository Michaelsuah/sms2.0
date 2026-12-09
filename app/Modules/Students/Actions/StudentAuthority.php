<?php

declare(strict_types=1);

namespace App\Modules\Students\Actions;

use App\Modules\Authorization\Access\Permissions;
use App\Modules\Authorization\Policies\FeatureGate;
use App\Modules\FeatureManagement\Runtime\FeatureAction;
use App\Modules\Identity\Contracts\Identity;
use App\Modules\Identity\Models\SchoolUser;
use App\Modules\Identity\Support\AuthGuard;
use App\Modules\Tenancy\Support\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * Server-side authority for every student, guardian, form-field and admissions action (§16, §8.7.3; STU-01–STU-04,
 * LID-02–LID-04): a school STAFF account of the school resolved for this request (TEN-03), not suspended, holding the
 * permission, with the module's feature state permitting the action. Checked inside every action, never only by
 * hiding a control (ADR 0021 §12).
 */
final class StudentAuthority
{
    public const FEATURE = 'students';

    public const GUARDIANS_FEATURE = 'guardians';

    public const ADMISSIONS_FEATURE = 'admissions';

    public const CONFIG_FEATURE = 'school_configuration';

    public const IDENTITY_FEATURE = 'platform.learner_identity';

    public const VIEW = 'students.view';

    public const REGISTER = 'students.register';

    public const EDIT = 'students.edit';

    public const ADMISSIONS = 'admissions.manage';

    public const CONFIGURE = 'config.manage';

    /**
     * Viewing student records is school-wide only for these (reviews C16-3, F16-7, S16-8; AfroLandTech decision D16-2). STU-01 says
     * teachers view ASSIGNED students and guardian contacts are restricted; class assignments arrive with enrolment
     * (Prompt 17). Until then a holder of students.view alone (a Teacher) sees no student records at all: the safe
     * side, never all of the school's learners, guardian phones and photos.
     */
    public const SCHOOL_WIDE = ['academic.school_wide_scope', self::REGISTER, self::EDIT, self::ADMISSIONS];

    /** The feature each permission is exercised under. */
    private const FEATURES = [
        self::VIEW => self::FEATURE, self::REGISTER => self::FEATURE, self::EDIT => self::FEATURE,
        self::ADMISSIONS => self::ADMISSIONS_FEATURE, self::CONFIGURE => self::CONFIG_FEATURE,
    ];

    public function __construct(
        private readonly Permissions $permissions,
        private readonly FeatureGate $features,
        private readonly TenantContext $context,
    ) {}

    public function allows(?Identity $user, string $permission, FeatureAction $action = FeatureAction::View): bool
    {
        $feature = self::FEATURES[$permission] ?? null;

        return $feature !== null && $user instanceof SchoolUser && $user->authGuard() === AuthGuard::School
            && $user->authGuard()->userType() === 'staff' && ! $user->isSuspended()
            && $user->schoolTenantId() !== null && $user->schoolTenantId() === $this->context->tenantId()
            && $this->permissions->has($user, $permission) && $this->features->allows($feature, $action->value)
            && ($permission !== self::VIEW || $this->schoolWide($user));
    }

    private function schoolWide(SchoolUser $user): bool
    {
        foreach (self::SCHOOL_WIDE as $permission) {
            if ($this->permissions->has($user, $permission)) {
                return true;
            }
        }

        return false;
    }

    /** @phpstan-assert SchoolUser $user */
    public function require(?Identity $user, string $permission): void
    {
        if (! $this->allows($user, $permission, FeatureAction::Write)) {
            throw new AuthorizationException('You are not permitted to do this.');
        }
    }

    /** @phpstan-assert SchoolUser $user */
    public function requireView(?Identity $user, string $permission = self::VIEW): void
    {
        if (! $this->allows($user, $permission)) {
            throw new AuthorizationException('You are not permitted to do this.');
        }
    }

    /** Registration also needs the central Learner Identity Service to be released (§29.A.1). */
    public function requireRegistration(?Identity $user): void
    {
        $this->require($user, self::REGISTER);
        if (! $this->features->allows(self::IDENTITY_FEATURE, FeatureAction::Write->value)) {
            throw new AuthorizationException('The Learner Identity Service is not available. Try again later.');
        }
    }

    /** Guardian changes: the student permission under the Parents/Guardians feature too. */
    public function requireGuardians(?Identity $user): void
    {
        $this->require($user, self::EDIT);
        if (! $this->features->allows(self::GUARDIANS_FEATURE, FeatureAction::Write->value)) {
            throw new AuthorizationException('You are not permitted to do this.');
        }
    }
}
