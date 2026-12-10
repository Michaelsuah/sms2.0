<?php

declare(strict_types=1);

namespace App\Modules\Staff\Api;

use App\Modules\Authorization\Access\Permissions;
use App\Modules\Identity\Models\SchoolUser;
use App\Modules\Staff\Models\StaffMember;
use App\Modules\Staff\Models\StaffStatus;
use Illuminate\Support\Collection;

/**
 * "A sponsor is a staff member who already holds a teaching role" (§10.3.1). ADR 0022 §3 (implementation
 * recommendation): the staff record is Active and linked to an active staff sign-in account of the school, and one of
 * that account's roles grants grades.enter, the permission every teaching role holds (the Teacher template, or a
 * school role built with it). The same rule applies to subject teachers of class-subject assignments, because the
 * assignment scope is evaluated for the account (§16.2).
 */
final class TeachingStaff
{
    public const TEACHING_PERMISSION = 'grades.enter';

    public function __construct(private readonly Permissions $permissions) {}

    public function isTeaching(StaffMember $staff): bool
    {
        if ($staff->status !== StaffStatus::Active || $staff->user_id === null) {
            return false;
        }
        $user = SchoolUser::query()->find($staff->user_id);

        return $user instanceof SchoolUser && $user->user_type === 'staff' && ! $user->isSuspended()
            && $this->permissions->has($user, self::TEACHING_PERMISSION);
    }

    /** Active teaching staff, for assignment pickers. @return Collection<int, StaffMember> */
    public function all(): Collection
    {
        return StaffMember::query()->where('status', StaffStatus::Active->value)->whereNotNull('user_id')
            ->orderBy('last_name')->orderBy('first_name')->get()->filter(fn (StaffMember $s) => $this->isTeaching($s))->values();
    }

    /** The staff record linked to a sign-in account, if any. */
    public static function forUser(SchoolUser $user): ?StaffMember
    {
        return StaffMember::query()->where('user_id', $user->id)->where('status', StaffStatus::Active->value)->first();
    }
}
