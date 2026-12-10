<?php

declare(strict_types=1);

namespace App\Modules\Dashboard\Groups;

use App\Modules\Authorization\Scope\AssignmentType;
use App\Modules\Authorization\Scope\ScopeEvaluator;
use App\Modules\Identity\Contracts\Identity;
use App\Modules\Identity\Models\CentralUser;
use App\Modules\Identity\Models\SchoolUser;
use App\Modules\Identity\Support\AuthGuard;
use App\Modules\Tenancy\Support\TenantContext;
use Carbon\CarbonImmutable;

/**
 * Which dashboard groups an identity belongs to (§30.2). IMPL-REC (ADR 0012 §5): groups follow the baseline role
 * templates (§16.1, RoleTemplates) for staff and governance users, the guard for students and parents, and the
 * ACTIVE sponsor assignment for Class Sponsors (sponsorship is an assignment, not a role, §10.3.1). A person with
 * several roles sees several sections. The group only chooses what to OFFER: every widget is still filtered by
 * permission, scope and feature state (WidgetVisibility), and the routes authorize on the server.
 */
final class GroupResolver
{
    /** Template role key → group, per domain. */
    private const SCHOOL_ROLES = [
        'principal' => DashboardGroup::Principal,
        'school_administrator' => DashboardGroup::SchoolAdministrator,
        'bursar' => DashboardGroup::FinanceOfficer,
        'finance_staff' => DashboardGroup::FinanceOfficer,
        'registrar' => DashboardGroup::Registrar,
        'teacher' => DashboardGroup::Teacher,
    ];

    private const GOVERNANCE_ROLES = [
        'district_education_officer' => DashboardGroup::DistrictEducationOfficer,
        'county_education_officer' => DashboardGroup::CountyEducationOfficer,
        'ministry_administrator' => DashboardGroup::MinistryNational,
        'principal_reporting' => DashboardGroup::Principal,
    ];

    /** @return list<DashboardGroup> in §30.2 order, without duplicates */
    public function groupsOf(Identity $user, ?CarbonImmutable $on = null): array
    {
        $guard = $user->authGuard();

        // A school identity counts only inside its own resolved school (TEN-03, SEC9-05), as in Permissions.
        if ($user->isSuspended() || (! $guard->isCentral() && ($user->schoolTenantId() === null || $user->schoolTenantId() !== app(TenantContext::class)->tenantId()))) {
            return [];
        }

        $groups = match ($guard) {
            AuthGuard::Platform => [DashboardGroup::PlatformAdministrator],
            AuthGuard::Student => [DashboardGroup::Student],
            AuthGuard::Parent => [DashboardGroup::Parent],
            AuthGuard::Governance => $this->fromRoles($user, self::GOVERNANCE_ROLES),
            AuthGuard::School => $this->schoolGroups($user, $on),
        };

        $ordered = array_values(array_filter(DashboardGroup::cases(), fn (DashboardGroup $g) => in_array($g, $groups, true)));

        return array_values(array_filter($ordered, fn (DashboardGroup $g) => $g->allowsGuard($guard)));
    }

    /** @return list<DashboardGroup> */
    private function schoolGroups(Identity $user, ?CarbonImmutable $on): array
    {
        $groups = $this->fromRoles($user, self::SCHOOL_ROLES);

        if ($user instanceof SchoolUser && $this->sponsorsAClass($user, $on ?? CarbonImmutable::now('UTC'))) {
            $groups[] = DashboardGroup::ClassSponsor;
        }

        return $groups === [] ? [DashboardGroup::StaffGeneral] : $groups;
    }

    private function sponsorsAClass(SchoolUser $user, CarbonImmutable $on): bool
    {
        foreach (app(ScopeEvaluator::class)->activeAssignments($user, $on) as $assignment) {
            if (in_array($assignment->type, [AssignmentType::ClassSponsor, AssignmentType::AssistantSponsor], true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, DashboardGroup>  $map
     * @return list<DashboardGroup>
     */
    private function fromRoles(Identity $user, array $map): array
    {
        $roles = $user->roles();
        if ($user instanceof CentralUser) {
            $roles->where('central_roles.domain', $user->domain);
        }

        $groups = [];
        foreach ($roles->pluck($roles->getRelated()->getTable().'.key') as $key) {
            if (isset($map[(string) $key])) {
                $groups[] = $map[(string) $key];
            }
        }

        return $groups;
    }
}
