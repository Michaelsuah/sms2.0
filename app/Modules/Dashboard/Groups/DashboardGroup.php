<?php

declare(strict_types=1);

namespace App\Modules\Dashboard\Groups;

use App\Modules\Identity\Support\AuthGuard;

/**
 * The user groups that each get their own dashboard (§30.2: "Each user group gets its own dashboard ... There is
 * never one identical dashboard for everyone"). The twelve named in §30.2, plus StaffGeneral for school staff whose
 * roles match none of them (custom or specialised roles such as Librarian): they still get their own widgets by
 * permission, under a neutral heading.
 */
enum DashboardGroup: string
{
    case PlatformAdministrator = 'platform_administrator';
    case Principal = 'principal';
    case SchoolAdministrator = 'school_administrator';
    case FinanceOfficer = 'finance_officer';
    case Registrar = 'registrar';
    case Teacher = 'teacher';
    case ClassSponsor = 'class_sponsor';
    case Student = 'student';
    case Parent = 'parent';
    case DistrictEducationOfficer = 'district_education_officer';
    case CountyEducationOfficer = 'county_education_officer';
    case MinistryNational = 'ministry_national';
    case StaffGeneral = 'staff_general';

    /** The twelve §30.2 groups (StaffGeneral is the fallback, not one of them). */
    public const NAMED = 12;

    public function label(): string
    {
        return match ($this) {
            self::PlatformAdministrator => 'AfroLandTech platform administration',
            self::Principal => 'School leadership',
            self::SchoolAdministrator => 'School administration',
            self::FinanceOfficer => 'Finance',
            self::Registrar => 'Records and admissions',
            self::Teacher => 'Teaching',
            self::ClassSponsor => 'My sponsored class',
            self::Student => 'My school work',
            self::Parent => 'My children',
            self::DistrictEducationOfficer => 'District education',
            self::CountyEducationOfficer => 'County education',
            self::MinistryNational => 'National education',
            self::StaffGeneral => 'My work',
        };
    }

    /** The guard (§16.3 domain) whose identities can belong to the group. Principal belongs to two (§16.3). */
    public function allowsGuard(AuthGuard $guard): bool
    {
        return match ($this) {
            self::PlatformAdministrator => $guard === AuthGuard::Platform,
            self::DistrictEducationOfficer, self::CountyEducationOfficer, self::MinistryNational => $guard === AuthGuard::Governance,
            self::Principal => $guard === AuthGuard::School || $guard === AuthGuard::Governance,
            self::Student => $guard === AuthGuard::Student,
            self::Parent => $guard === AuthGuard::Parent,
            default => $guard === AuthGuard::School,
        };
    }
}
