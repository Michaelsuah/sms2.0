<?php

declare(strict_types=1);

namespace App\Modules\Classes\Support;

use App\Modules\Authorization\Access\Permissions;
use App\Modules\Authorization\Policies\FeatureGate;
use App\Modules\FeatureManagement\Runtime\FeatureAction;
use App\Modules\Identity\Contracts\Identity;
use App\Modules\Identity\Models\SchoolUser;
use App\Modules\Identity\Support\AuthGuard;
use App\Modules\Tenancy\Support\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * Server-side authority for the Prompt 17 school records (§16, §16.2, §18.5; HR-01, CLS-01–CLS-03, STU-05; ADR 0022 §5):
 * a STAFF account of the school resolved for this request (TEN-03), not suspended, holding the permission, with the
 * feature that permission belongs to permitting the action. Checked inside every action, never only by hiding a
 * control. All these features are in the base record set (D-49): they are Active for an active school and Read-only
 * while it is suspended or archived.
 */
final class SchoolRecordsAuthority
{
    public const STAFF_VIEW = 'staff.view';

    public const STAFF_MANAGE = 'staff.manage';

    public const CLASSES = 'classes.manage';

    public const SUBJECTS = 'subjects.manage';

    public const CLASS_SUBJECTS = 'class_subjects.assign';

    public const ENROLLMENT = 'enrollment.manage';

    public const TIMETABLE_MANAGE = 'timetable.manage';

    public const TIMETABLE_VIEW = 'timetable.view';

    public const SPONSORS = 'sponsors.assign';

    /** The feature each permission is exercised under (the catalog mapping of PermissionCatalog). */
    public const FEATURES = [
        self::STAFF_VIEW => 'hr.staff_records', self::STAFF_MANAGE => 'hr.staff_records',
        self::CLASSES => 'classes', self::SUBJECTS => 'subjects', self::CLASS_SUBJECTS => 'class_subjects',
        self::ENROLLMENT => 'students.enrollment', self::TIMETABLE_MANAGE => 'timetable', self::TIMETABLE_VIEW => 'timetable',
        self::SPONSORS => 'class_sponsors',
    ];

    public function __construct(
        private readonly Permissions $permissions,
        private readonly FeatureGate $features,
        private readonly TenantContext $context,
    ) {}

    public function allows(?Identity $user, string $permission, FeatureAction $action = FeatureAction::View): bool
    {
        $feature = self::FEATURES[$permission] ?? null;

        return $feature !== null && $this->isSchoolStaff($user) && $this->permissions->has($user, $permission)
            && $this->features->allows($feature, $action->value);
    }

    /** @phpstan-assert SchoolUser $user */
    public function require(?Identity $user, string $permission): void
    {
        if (! $this->allows($user, $permission, FeatureAction::Write)) {
            throw new AuthorizationException('You are not permitted to do this.');
        }
    }

    public function featureAllows(string $permission, FeatureAction $action): bool
    {
        return $this->features->allows(self::FEATURES[$permission], $action->value);
    }

    /** @phpstan-assert-if-true SchoolUser $user */
    public function isSchoolStaff(?Identity $user): bool
    {
        return $user instanceof SchoolUser && $user->authGuard() === AuthGuard::School && $user->authGuard()->userType() === 'staff'
            && ! $user->isSuspended() && $user->schoolTenantId() !== null && $user->schoolTenantId() === $this->context->tenantId();
    }
}
