<?php

declare(strict_types=1);

namespace App\Modules\Authorization\Catalog;

use App\Support\Audit\AuditDomain;

/**
 * Baseline role templates (§16.1, §16.1.1, Prompt 07 task 2, AUZ-02). Templates are a STARTING POINT: school roles are
 * school-configurable within the school catalog (§16), and a school may change its template roles. New custom roles
 * start empty (least privilege, §16.2). Contents follow the document's "typical scope" text and §29.C; where the
 * document names no default holder, nobody holds the permission until it is granted. Contents are IMPL-REC (ADR 0010).
 *
 * Rules enforced by tests (tests/Acceptance/Prompt07/Ac4SegregatedPermissionsTest.php):
 * - No template contains a segregated permission except the role the document names for it (Payroll Officer for
 *   payroll processing/reports, §16.1 "Payroll module only"). Administrator templates never contain one (§16.2, §11.8).
 * - Teachers, registrars, students and parents hold no MFA-flagged permission (MFA optional for them, §18.5, Q-073).
 * - Platform Operator is empty: each operator permission is granted individually (§16.1, §16.1.1).
 *
 * admin_level: the identity-administration level kept from Prompt 06 (D6-2: "same or a higher level"); only roles
 * that also hold identity.administer can act on accounts.
 */
final class RoleTemplates
{
    private const GRADESHEETS_ALL = [
        'gradesheet.master.view', 'gradesheet.master.compile', 'gradesheet.master.print', 'gradesheet.master.download',
        'gradesheet.periodic.view', 'gradesheet.periodic.compile', 'gradesheet.periodic.print', 'gradesheet.periodic.download',
        'gradesheet.final.view', 'gradesheet.final.compile', 'gradesheet.final.print', 'gradesheet.final.download',
    ];

    /** @return array<string, array{name: string, admin_level: int|null, permissions: list<string>}> */
    public static function forDomain(AuditDomain $domain): array
    {
        return match ($domain) {
            AuditDomain::Platform => self::platform(),
            AuditDomain::Governance => self::governance(),
            AuditDomain::School => self::school(),
            AuditDomain::Public => [],
        };
    }

    /** @return array<string, array{name: string, admin_level: int|null, permissions: list<string>}> */
    private static function platform(): array
    {
        return [
            'platform_super_administrator' => ['name' => 'Platform Super Administrator', 'admin_level' => 100, 'permissions' => [
                'admins.manage', 'keys.manage', 'identity.administer', 'audit.view', 'governance.users_manage', 'governance.links_manage',
            ]],
            // §16.1: "granular platform permissions granted individually"; holding one never implies another.
            'platform_operator' => ['name' => 'Platform Operator', 'admin_level' => null, 'permissions' => []],
            'finance_billing_officer' => ['name' => 'AfroLandTech Finance & Billing Officer', 'admin_level' => null, 'permissions' => [
                'billing.verify', 'billing.allocate', 'billing.reconcile', 'billing.refund', 'billing.report',
            ]],
            'learner_identity_reviewer' => ['name' => 'Learner Identity Reviewer', 'admin_level' => null, 'permissions' => [
                'learner_identity.review', 'learner_identity.manage',
            ]],
        ];
    }

    /** @return array<string, array{name: string, admin_level: int|null, permissions: list<string>}> */
    private static function governance(): array
    {
        $level = fn (string $l) => array_map(fn ($a) => "reports.{$l}.{$a}", ['review', 'return', 'validate', 'approve', 'reject']);

        return [
            'ministry_administrator' => ['name' => 'Ministry-level education administrator', 'admin_level' => null, 'permissions' => [
                'dashboard.view', 'map.view', ...$level('national'), 'statistics.approve_publication',
            ]],
            'county_education_officer' => ['name' => 'County Education Officer', 'admin_level' => null, 'permissions' => [
                'dashboard.view', 'map.view', 'communication.send', ...$level('county'), 'reports.county.consolidate',
            ]],
            'district_education_officer' => ['name' => 'District Education Officer', 'admin_level' => null, 'permissions' => [
                'dashboard.view', 'map.view', 'communication.send', ...$level('district'), 'reports.district.consolidate',
            ]],
            // §16.3: the only role a person may hold in a second domain; assignable only with a verified link.
            'principal_reporting' => ['name' => 'Principal (school reporting)', 'admin_level' => null, 'permissions' => [
                'dashboard.view', 'reports.prepare', 'reports.submit', 'reports.respond',
            ]],
        ];
    }

    /** @return array<string, array{name: string, admin_level: int|null, permissions: list<string>}> */
    private static function school(): array
    {
        $role = fn (string $name, array $permissions, ?int $level = null) => ['name' => $name, 'admin_level' => $level, 'permissions' => $permissions];

        return [
            // §16.1 "Full administrative control within their own school's tenant" — but never the segregated
            // permissions (payroll, signature images, export, device revocation, holds) unless granted explicitly.
            'school_administrator' => $role('School Administrator', [
                'users.manage', 'roles.manage', 'identity.administer', 'config.manage', 'audit.view', 'sponsors.assign',
                'profile.request_change', 'location.propose_correction', 'subscription.view', 'subscription.initiate', 'features.request',
                'students.view', 'students.register', 'students.edit', 'students.resolve_offline_duplicates', 'admissions.manage',
                'academic.structure_manage', 'academic.school_wide_scope', 'attendance.view', 'timetable.manage', 'timetable.view', 'grades.finalize',
                'classes.manage', 'subjects.manage', 'class_subjects.assign', 'enrollment.manage', 'staff.view', 'staff.manage',
                ...self::GRADESHEETS_ALL, 'promotion.override', 'documents.issue', 'documents.templates_manage',
                'documents.portal_credentials', 'transfers.initiate', 'transfers.record_consent', 'transfers.manage_codes',
                'transfers.verify_accept', 'finance.view', 'finance.category_view', 'hr.view', 'hr.manage', 'memos.issue',
                'sms.send', 'sms.send_bulk', 'sms.history_view', 'sms.credits_view', 'notifications.configure', 'website.manage', 'website.publish', 'recordings.manage',
            ], 100),
            'principal' => $role('Principal', [
                'audit.view', 'profile.request_change', 'location.propose_correction', 'subscription.view', 'subscription.initiate', 'features.request',
                'students.view', 'attendance.view', 'timetable.view', ...self::GRADESHEETS_ALL, 'academic.school_wide_scope',
                'grades.authorized_correction', 'grades.receive_change_alerts', 'promotion.approve', 'graduation.approve', 'documents.approve',
                'transfers.approve_packet', 'academic.approve_rules', 'academic.structure_correction_approve',
                'finance.view', 'finance.budget_approve', 'finance.expenditure_approve', 'hr.view', 'staff.view',
                'memos.issue', 'memos.address_all_staff',
            ]),
            'vice_principal_academics' => $role('Vice Principal (Academics)', [
                'students.view', 'attendance.view', 'timetable.view', ...self::GRADESHEETS_ALL, 'academic.school_wide_scope',
                'grades.authorized_correction', 'grades.receive_change_alerts', 'promotion.approve', 'academic.manage_rules', 'memos.issue',
            ]),
            'bursar' => $role('Bursar', [
                'finance.view', 'finance.fees_manage', 'finance.billing_manage', 'finance.payments_record', 'finance.payments_reverse',
                'finance.income_record', 'finance.expenditure_prepare', 'finance.fund_spend', 'finance.budget_manage',
                'finance.exchange_rates', 'finance.categories_assign', 'finance.category_view', 'finance.reports',
                'finance.subscription_expense', 'subscription.view', 'subscription.initiate',
            ]),
            'finance_staff' => $role('Finance Staff', [
                'finance.view', 'finance.fees_manage', 'finance.billing_manage', 'finance.payments_record', 'finance.income_record',
                'finance.expenditure_prepare', 'finance.category_view', 'finance.reports',
            ]),
            // Teacher scope is limited by assignments (§10.3.1, AUZ-03). Sponsorship is "an assignment, not a separate
            // role" (§10.3.1, §16.1), so the template holds every grade-sheet permission and the ACTIVE assignment decides
            // the reach: a subject teacher gets their own subject's Master sheet only (no compile), a Class Sponsor all
            // three sheets of their class, an Assistant Sponsor only what is granted (architecture review C-1).
            'teacher' => $role('Teacher', [
                'students.view', 'attendance.record', 'attendance.view', 'timetable.view', 'grades.enter',
                ...self::GRADESHEETS_ALL, 'payroll.own_payslip',
            ]),
            'registrar' => $role('Registrar / Records Officer', [
                'students.view', 'students.register', 'students.register_offline', 'students.edit', 'students.resolve_offline_duplicates',
                'admissions.manage', 'enrollment.manage', 'documents.issue', 'documents.portal_credentials', 'transfers.initiate',
                'transfers.record_consent', 'transfers.verify_accept', 'idcards.issue',
            ]),
            // §16.1 "Payroll module only"; payroll configuration is a separate grant (§11.8).
            'payroll_officer' => $role('Payroll Officer', ['payroll.process', 'payroll.reports']),
            'hr_officer' => $role('HR Officer', ['hr.view', 'hr.manage', 'hr.disciplinary_view', 'staff.view', 'staff.manage']),
            'discipline_guidance_staff' => $role('Discipline/Guidance Staff', ['discipline.view', 'discipline.manage']),
            'librarian' => $role('Librarian', ['library.manage']),
            'hostel_warden' => $role('Hostel Warden', ['hostel.manage']),
            'transport_coordinator' => $role('Transport Coordinator', ['transport.manage']),
            'driver' => $role('Driver', ['transport.own_trips']),
            'clinic_staff' => $role('Clinic Staff', ['clinic.view', 'clinic.manage']),
            'feeding_coordinator' => $role('Feeding Coordinator', ['feeding.manage']),
            'welfare_lead' => $role('Welfare Lead', ['welfare.manage']),
            'guidance_counsellor' => $role('Guidance Counsellor', ['guidance.notes']),
            'inspection_followup_officer' => $role('Inspection follow-up officer', ['inspection.followup']),
            'online_learning_teacher' => $role('Online Learning Teacher', ['learning.lessons_manage', 'learning.assignments_manage', 'live.host']),
            'online_learning_student' => $role('Online Learning Student', ['learning.participate', 'live.join']),
            // §29.C "Subscription payment initiation": ST = I, PG = I (initiate only; never confirm, §13.9).
            'student' => $role('Student', ['portal.own_records', 'subscription.initiate']),
            'parent' => $role('Parent/Guardian', ['portal.linked_students', 'subscription.initiate']),
        ];
    }
}
