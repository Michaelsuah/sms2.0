<?php

declare(strict_types=1);

namespace App\Modules\Authorization\Catalog;

use App\Support\Audit\AuditDomain;
use InvalidArgumentException;

/**
 * The platform-defined permission catalogs, one per authorization domain (§16, §16.3, AUZ-01, AUZ-02, ADR 0010).
 *
 * "The permission catalog itself (the full list of grantable actions) is platform-level; which roles exist and what
 * each is granted is school-level" (§16). Sources: §16.1, §16.1.1, §16.2, §8.4, §8.4.1, §8.6, §10–§11, §29.C, Prompt 07
 * task 1, and the catalog skeleton in docs/security/security-authorization-plan.md §3. Key NAMES and feature keys are
 * implementation recommendations (ADR 0010); the grantable actions themselves come from the document.
 *
 * Flags: M = requires_mfa (a D-61 category permission, Q-073: holding it makes the holder's role MFA-required);
 *        S = segregated (§16.2, §11.8: never part of an administrator template, never implied; granted explicitly).
 * Every central permission requires MFA (D-61: AfroLandTech platform staff and governance officers).
 *
 * Changing this file is a catalog change: bump VERSION. Keys are permanent; a removed key is retired, never reused.
 * The Public domain has no permissions: access is by possession of a code or credential (§15.4, §16.3 domain 4).
 */
final class PermissionCatalog
{
    public const VERSION = 7;

    /** Platform domain (§16.1 Platform Operator, §16.1.1, §8.4, §8.4.1, §8.6.5). @var array<string, array{0: string, 1: string, 2?: string}> */
    private const PLATFORM = [
        'admins.manage' => ['foundation.authorization', 'Create, change and remove AfroLandTech platform administrators and their roles (§16.1.1)'],
        'keys.manage' => ['foundation.security', 'Key management for application and backup encryption (§16.1.1, §18.5)'],
        'identity.administer' => ['foundation.authentication', 'Reset second factors, suspend and reinstate platform accounts (§18.5)'],
        'audit.view' => ['foundation.audit', 'View the platform audit log (§8.2)'],
        'tenant.provision' => ['platform.tenancy', 'Provision schools and their databases (§9.3, §16.1)'],
        // Prompt 12 (D12-2): onboarding rights are split; each is granted individually (§16.1). The approver can never
        // be the record's creator or submitter (D12-1, IMPL-REC, Q-123).
        'onboarding.manage' => ['platform.tenancy', 'Create, edit and submit school onboarding records; apply school profile change requests (§8.5)'],
        'onboarding.approve' => ['platform.tenancy', 'Approve or reject a school onboarding record another person prepared (§8.5, §15.7, PLT-02)'],
        'onboarding.contacts_view' => ['platform.tenancy', 'See Principal and first-administrator contact data and the profile photos (§8.5 "restricted to authorized platform roles")'],
        'tenant.lifecycle' => ['platform.tenancy', 'Suspend, cancel and reactivate schools (§9.10)'],
        'tenant.approve_deletion' => ['platform.tenancy', 'Approve permanent tenant deletion alongside a Super Administrator (§9.10.8, D-21, D-60)', 'S'],
        'tenant.export' => ['platform.tenancy', 'Export a school\'s full database (§8.4, §16.2, §19.1)', 'S'],
        'tenant.export_approve' => ['platform.tenancy', 'Approve a manual tenant export requested by someone else (D-45, D-60)', 'S'],
        'registry.manage' => ['platform.geography', 'Geographic administration: counties, districts, school codes (§8.5, §16.1)'],
        'features.activate' => ['platform.features', 'Activate and deactivate modules for schools (§8.7.2)'],
        'plans.manage' => ['platform.features', 'Subscription plans: their feature entitlements (Prompt 08) and pricing (§8.4.1, §13.5, §29.A.1 "Feature Management: catalog, plans, activation")'],
        'sms.allocate' => ['platform.sms', 'Allocate and adjust school SMS credits, record capacity bought and change SMS settings on the SMS credits console (with sms.view) (§12.5, §16.1)'],
        'sms.providers' => ['platform.sms', 'Configure SMS providers and sender IDs (§8.4)'],
        // Prompt 18 (catalog version 7, ADR 0023 §8): the read-only platform SMS view, granted individually (§16.1).
        'sms.view' => ['platform.sms', 'View SMS credit balances, consumption, alerts and allocation history of every school (§12.5 platform view)'],
        'devices.control' => ['platform.devices', 'Block, unblock and revoke a registered device of any school (§14.6.3, §16.2)', 'S'],
        'devices.lookup_name' => ['platform.devices', 'Audited lookup of a device owner from the opaque reference (§14.6.1)'],
        'support.access' => ['foundation.tenancy', 'Audited, time-limited support access to one school\'s data (§8.4, §16.1, AUZ-05)'],
        'location.verify' => ['platform.mapping', 'Verify a school\'s coordinates; the capturer cannot verify (§8.8.2, D-60)'],
        // Prompt 14, D14-1 (catalog version 5): the internal School Network Map (§8.8.1), granted individually (§16.1).
        'map.view' => ['platform.mapping', 'View the internal School Network Map and school list with location status (§8.8.1)'],
        'directory.moderate' => ['public.directory', 'Moderate and approve public school profile fields (§15.6)'],
        'public.content_edit' => ['public.website', 'Edit AfroLandTech public content (§15.5)'],
        'governance.users_manage' => ['governance.assignments', 'Create governance users and assign their geographic scope (§8.4.1, §8.6.4)'],
        'governance.links_manage' => ['governance.assignments', 'Request and verify the Principal\'s governance identity link (§16.3)'],
        'governance.grant_records' => ['governance.assignments', 'Grant identifiable-record access to governance users (§8.6.6, D-58, D-60)', 'S'],
        'statistics.publish' => ['governance.national_reporting', 'Publish education statistics after Ministry-level approval (§8.4.1)'],
        'learner_identity.review' => ['platform.learner_identity', 'Review possible duplicate learner identities (§16.1.1)'],
        'learner_identity.manage' => ['platform.learner_identity', 'Merge and correct learner identities with a second approver (§10.2.2 G, D-60)'],
        'billing.verify' => ['platform.billing', 'Verify subscription payments as received (§8.4.1, §13.11)'],
        'billing.allocate' => ['platform.billing', 'Allocate subscription payments (§13.11)'],
        'billing.reconcile' => ['platform.billing', 'Reconcile subscription payments (§13.11)'],
        'billing.refund' => ['platform.billing', 'Refund and reverse subscription payments (§13.11, D-60)'],
        'billing.report' => ['platform.billing', 'Subscription billing reports (§13.11)'],
        'backup.manage' => ['foundation.backup', 'Backup and restore orchestration (§19)'],
    ];

    /** Governance domain (§8.6, §16.1.1, §29.C). Every action is limited by geographic scope (§16.4). */
    private const GOVERNANCE = [
        'dashboard.view' => ['governance.assignments', 'View governance dashboards within the assigned scope (§8.6.1, §16.4)'],
        'map.view' => ['platform.mapping', 'View governance maps within the assigned scope (§8.8.1)'],
        'communication.send' => ['governance.assignments', 'Communicate with assigned Principals and officers (§8.6.1)'],
        'identity.administer' => ['foundation.authentication', 'Reset second factors, suspend and reinstate governance accounts of the same domain (§18.5, Q-073)'],
        'reports.prepare' => ['governance.school_reporting', 'Prepare a school report (§8.6.3)'],
        'reports.submit' => ['governance.school_reporting', 'Submit a school report (Principal, §8.6.3, §29.C)'],
        'reports.respond' => ['governance.school_reporting', 'Respond to a returned report or clarification (§8.6.1)'],
        'reports.district.review' => ['governance.district_reporting', 'Review school reports at district level (§8.6.3)'],
        'reports.district.return' => ['governance.district_reporting', 'Return a school report at district level (§8.6.3)'],
        'reports.district.validate' => ['governance.district_reporting', 'Validate a school report at district level (§8.6.3)'],
        'reports.district.approve' => ['governance.district_reporting', 'Approve a school report at district level (§8.6.3)'],
        'reports.district.reject' => ['governance.district_reporting', 'Reject a school report at district level (§8.6.3)'],
        'reports.district.consolidate' => ['governance.district_reporting', 'Consolidate district reports and submit to the county (§8.6.1)'],
        'reports.county.review' => ['governance.county_reporting', 'Review district reports at county level (§8.6.3)'],
        'reports.county.return' => ['governance.county_reporting', 'Return a district report at county level (§8.6.3)'],
        'reports.county.validate' => ['governance.county_reporting', 'Validate a district report at county level (§8.6.3)'],
        'reports.county.approve' => ['governance.county_reporting', 'Approve a district report at county level (§8.6.3)'],
        'reports.county.reject' => ['governance.county_reporting', 'Reject a district report at county level (§8.6.3)'],
        'reports.county.consolidate' => ['governance.county_reporting', 'Consolidate county reports and submit to the Ministry (§8.6.1)'],
        'reports.national.review' => ['governance.national_reporting', 'Review county reports at national level (§8.6.3)'],
        'reports.national.return' => ['governance.national_reporting', 'Return a county report at national level (§8.6.3)'],
        'reports.national.validate' => ['governance.national_reporting', 'Validate a county report at national level (§8.6.3)'],
        'reports.national.approve' => ['governance.national_reporting', 'Approve a county report at national level (§8.6.3)'],
        'reports.national.reject' => ['governance.national_reporting', 'Reject a county report at national level (§8.6.3)'],
        'statistics.approve_publication' => ['governance.national_reporting', 'Approve education statistics for publication (Ministry level, §8.4.1, §15.5)'],
    ];

    /** School domain (§10–§11, §16.1, §16.2, §18.2, §29.C, Prompt 07 task 1). */
    private const SCHOOL = [
        // Foundation (never deactivatable, §8.7.4).
        'users.manage' => ['users_roles', 'Create and manage school user accounts (§10.1)', 'M'],
        'roles.manage' => ['users_roles', 'Create school roles and grant or revoke permissions (§10.1, §16.2)', 'M'],
        'identity.administer' => ['foundation.authentication', 'Reset second factors, suspend and reinstate school accounts (§18.5)', 'M'],
        'devices.revoke' => ['platform.devices', 'Block and revoke the devices of the school\'s own users (§8.4, §14.6.3, §16.2, Q-076)', 'MS'],
        'config.manage' => ['school_configuration', 'School configuration: terminology, branding, preferences (§8.3, §22)', 'M'],
        'audit.view' => ['foundation.audit', 'View the school audit log, including support access history (§18.2, AUZ-05)', 'M'],
        'export.data' => ['platform.tenant_export', 'Structured self-service export of school data (§8.4, §9.10.5)', 'MS'],
        'sponsors.assign' => ['class_sponsors', 'Designate Class Sponsors and Assistant Sponsors and set assistant grants (§10.3.1)'],
        'profile.request_change' => ['platform.tenancy', 'Request changes to the school\'s onboarding profile (§8.5)'],
        'location.propose_correction' => ['platform.mapping', 'Propose a correction of the school\'s location (§8.8.2)'],
        'subscription.view' => ['platform.billing', 'View the AfroLandTech subscription account (§13.9)'],
        'subscription.initiate' => ['platform.billing', 'Initiate a subscription payment; never confirm it (§13.9, §29.C)'],
        'subscription.request_cancellation' => ['platform.tenancy', 'Request or withdraw the cancellation of the school\'s AfroLandTech service (§9.10.1, OFF-01; D13-3)', 'MS'],
        'features.request' => ['platform.features', 'See the school\'s active modules and request activation changes; never change them (§8.4.1, §29.C, Prompt 08)'],
        'portal.own_records' => ['portals.student', 'Student portal: own records only (§16.1)'],
        'portal.linked_students' => ['portals.parent', 'Parent portal: formally linked students only (§16.2)'],
        // Students, admissions.
        'students.view' => ['students', 'View student records (§10.2)'],
        'students.register' => ['students', 'Register students and check identity (§10.2.2 C, §16.1)'],
        'students.register_offline' => ['students', 'Register students offline on a registered device (§14.4.1, §16.1)'],
        'students.edit' => ['students', 'Edit student records (§10.2)'],
        'students.resolve_offline_duplicates' => ['students', 'Resolve held offline registrations (§14.4.3)'],
        'admissions.manage' => ['admissions', 'Manage applications and offers (§10.2)'],
        // Academic structure and rules.
        'academic.structure_manage' => ['academic_year', 'Manage academic years and structure (§9.11, §10.3)'],
        'academic.structure_correction_approve' => ['academic_year', 'Approve corrections of a locked academic structure (§9.11.5, D-60)'],
        'academic.manage_rules' => ['grades', 'Manage academic rules: grading formulas and promotion rules (§10.4.8, §16.2)'],
        'academic.school_wide_scope' => ['academic_year', 'School-wide academic scope: all classes and report types, without a class assignment (Principal/academic administrator, §10.3.1)'],
        'academic.approve_rules' => ['grades', 'Approve the school\'s academic rule set before activation (§10.4.8)'],
        'attendance.record' => ['attendance', 'Record attendance for assigned classes (§10.5)'],
        'attendance.view' => ['attendance', 'View attendance (§10.5)'],
        // Prompt 17 (catalog version 6, ADR 0022 §5): classes, subjects, class-subject assignments and enrolment each
        // under their own base feature. academic.structure_manage stays the academic-year permission.
        'classes.manage' => ['classes', 'Manage class levels and class sections, including graduating classes and capacity (§10.3)'],
        'subjects.manage' => ['subjects', 'Manage the school subject catalog and where each subject is taught (§10.3)'],
        'class_subjects.assign' => ['class_subjects', 'Assign subjects and their teachers to classes (§10.3, §10.3.1)'],
        'enrollment.manage' => ['students.enrollment', 'Enrol students in a class section for an academic year (§10.2, §10.2.3)'],
        'timetable.manage' => ['timetable', 'Manage the timetable (§10.3)'],
        'timetable.view' => ['timetable', 'View the timetable (§16.1)'],
        // Grades and grade sheets (§10.3.1, §10.4).
        'grades.enter' => ['grades', 'Enter marks for assigned class-subjects (§10.4.2)'],
        'grades.review' => ['grades', 'Review grades where the school configures review (§10.4.6)'],
        'grades.finalize' => ['grades', 'Finalize and lock grades (§10.4.6)'],
        'grades.authorized_correction' => ['grades', 'Authorized Correction of a finalized grade, with reason (§10.4.9, §16.2)'],
        'grades.receive_change_alerts' => ['grades', 'Receive grade change alerts (§10.4.9, §16.1)'],
        'gradesheet.master.view' => ['results', 'Master Grade Sheet: view (§10.3.1)'],
        'gradesheet.master.compile' => ['results', 'Master Grade Sheet: compile (§10.3.1)'],
        'gradesheet.master.print' => ['results', 'Master Grade Sheet: print (§10.3.1)'],
        'gradesheet.master.download' => ['results', 'Master Grade Sheet: download (§10.3.1)'],
        'gradesheet.periodic.view' => ['results', 'Periodic Grade Sheet/Report Card: view (§10.3.1)'],
        'gradesheet.periodic.compile' => ['results', 'Periodic Grade Sheet/Report Card: compile (§10.3.1)'],
        'gradesheet.periodic.print' => ['results', 'Periodic Grade Sheet/Report Card: print (§10.3.1)'],
        'gradesheet.periodic.download' => ['results', 'Periodic Grade Sheet/Report Card: download (§10.3.1)'],
        'gradesheet.final.view' => ['results', 'Final Yearly Grade Sheet/Report Card: view (§10.3.1)'],
        'gradesheet.final.compile' => ['results', 'Final Yearly Grade Sheet/Report Card: compile (§10.3.1)'],
        'gradesheet.final.print' => ['results', 'Final Yearly Grade Sheet/Report Card: print (§10.3.1)'],
        'gradesheet.final.download' => ['results', 'Final Yearly Grade Sheet/Report Card: download (§10.3.1)'],
        'promotion.approve' => ['promotion', 'Approve promotion lists (§10.4.8, §16.1)'],
        'promotion.override' => ['promotion', 'Override a promotion outcome with a reason (§10.4.13)'],
        'graduation.approve' => ['promotion', 'Approve graduation (§10.4.10, §16.1)'],
        // Documents (§10.4.10, §15.4.2).
        'documents.issue' => ['documents', 'Issue academic documents (§10.4.10)'],
        'documents.approve' => ['documents', 'Approve academic documents (§10.4.10, D-60)'],
        'documents.reissue' => ['documents', 'Correct and reissue academic documents (§10.4.10, D-60)'],
        'documents.revoke' => ['documents', 'Revoke an issued document (§10.4.10)'],
        'documents.templates_manage' => ['documents', 'Manage document templates and numbering (§10.4.10)'],
        'documents.signature_images' => ['documents', 'Manage signature and seal images (§16.2, §18.2)', 'S'],
        'documents.portal_credentials' => ['documents', 'Issue and revoke document portal credentials (§15.4.2, §16.1)'],
        // Financial holds (§10.6.3): dedicated permissions, off by default.
        'holds.enable_type' => ['finance.holds', 'Enable financial holds for a document type (§10.6.3)', 'MS'],
        'holds.place' => ['finance.holds', 'Place a financial hold (§10.6.3)', 'MS'],
        'holds.review' => ['finance.holds', 'Review a financial hold (§10.6.3)', 'MS'],
        'holds.release' => ['finance.holds', 'Release a financial hold (§10.6.3)', 'MS'],
        'holds.exception' => ['finance.holds', 'Grant an exception to a financial hold (§10.6.3)', 'MS'],
        // Transfers (§10.9.7): separate permissions.
        'transfers.initiate' => ['transfers', 'Initiate a transfer (§10.9.7)'],
        'transfers.record_consent' => ['transfers', 'Record transfer consent (§10.9.7)'],
        'transfers.approve_packet' => ['transfers', 'Approve a transfer packet (§10.9.7)'],
        'transfers.manage_codes' => ['transfers', 'Issue, renew, reissue and revoke transfer codes (§10.9.7)'],
        'transfers.verify_accept' => ['transfers', 'Verify and accept an incoming transfer (§10.9.7)'],
        // School finance (§10.6, §18.2). Finance users are a D-61 category.
        'finance.view' => ['finance', 'View school finance records (§10.6, §18.2)', 'M'],
        'finance.fees_manage' => ['finance', 'Manage fee structures (§10.6)', 'M'],
        'finance.billing_manage' => ['finance', 'Manage student billing (§10.6)', 'M'],
        'finance.payments_record' => ['finance', 'Record student payments (§10.6)', 'M'],
        'finance.payments_reverse' => ['finance', 'Reverse student payments (§10.6)', 'M'],
        'finance.income_record' => ['finance', 'Record other income (§10.6)', 'M'],
        'finance.expenditure_prepare' => ['finance', 'Prepare expenditure payments (§10.6.4)', 'M'],
        'finance.expenditure_approve' => ['finance', 'Approve expenditure payments above the threshold (§10.6.4, D-60)', 'M'],
        'finance.fund_spend' => ['finance.funds', 'Charge restricted funds (§10.6.5)', 'M'],
        'finance.fund_transfer' => ['finance.funds', 'Transfer money out of a restricted fund (§10.6.5, D-60)', 'M'],
        'finance.budget_manage' => ['finance.funds', 'Manage budgets (§10.6.4)', 'M'],
        'finance.budget_approve' => ['finance.funds', 'Approve budgets (§10.6.4)', 'M'],
        'finance.exchange_rates' => ['finance', 'Enter dated exchange rates (§10.6.2)', 'M'],
        'finance.categories_assign' => ['finance', 'Assign or change a student\'s financial category (§10.6.1)', 'M'],
        'finance.category_view' => ['finance', 'View a student\'s financial category (§10.6.1, §18.2)', 'M'],
        'finance.reports' => ['finance', 'Financial reports (§10.6)', 'M'],
        'finance.subscription_expense' => ['finance', 'Record the AfroLandTech subscription expenditure line (§10.6.8, D-71)', 'M'],
        // Payroll (§11.8, §16.2): a separate, segregated permission set.
        'payroll.process' => ['payroll', 'Process payroll (§11.8, §16.2)', 'MS'],
        'payroll.configure' => ['payroll', 'Configure payroll rules and deductions (§11.8, §16.2)', 'MS'],
        'payroll.reports' => ['payroll', 'Payroll reports (§11.8)', 'MS'],
        'payroll.approve' => ['payroll', 'Approve a payroll run (§11.8)', 'MS'],
        'payroll.own_payslip' => ['payroll', 'View own payslips (§11.8, §10.8)'],
        // Base staff records (§10.10 rows 1, 2 and 4; HR-01; Prompt 17): always available for an active school (D-49,
        // §29.B), restricted to HR and administrators (§10 Prompt 17 security). HR users are a D-61 category.
        'staff.view' => ['hr.staff_records', 'View base staff records: profile, contacts, emergency contact, employment (§10.10)', 'M'],
        'staff.manage' => ['hr.staff_records', 'Create and change base staff records and link them to sign-in accounts (§10.10)', 'M'],
        // HR (§10.10). HR users are a D-61 category.
        'hr.view' => ['hr', 'View HR records (§10.10)', 'M'],
        'hr.manage' => ['hr', 'Manage HR records (§10.10)', 'M'],
        'hr.disciplinary_view' => ['hr', 'View HR disciplinary records; reads audited (§10.10)', 'M'],
        // Communication (§10.7.1, §12).
        'sms.send' => ['sms', 'Send individual and class SMS (§12.3)'],
        'sms.send_bulk' => ['sms', 'Send bulk and school-wide SMS (§12.5)'],
        // Prompt 18 (catalog version 7): Emergency SMS is segregated (Prompt 18 §10 "the emergency permission is
        // segregated"): never in an administrator template, granted explicitly. History, credits and configuration are
        // separate rights (§12.5 school view, §22).
        'sms.emergency' => ['sms.emergency', 'Send Emergency SMS from the emergency allowance (§12.5, D-31)', 'S'],
        'sms.history_view' => ['sms', 'View all of the school\'s SMS history and delivery tracking; senders always see their own (§12.3)'],
        'sms.credits_view' => ['sms', 'View the school\'s SMS balance, usage and allocation history, set the low-balance alert and receive SMS credit alerts (§12.5 school view)'],
        'notifications.configure' => ['school_configuration', 'Edit notification templates, channel preferences and saved SMS templates (§22)'],
        'memos.issue' => ['memos', 'Issue memos (§10.7.1)'],
        'memos.address_all_staff' => ['memos', 'Address memos to all staff (§10.7.1)'],
        'memos.issue_on_behalf' => ['memos', 'Issue memos on behalf of the Principal (§10.7.1)'],
        'website.manage' => ['website', 'Manage school website content (§15.1)'],
        'website.publish' => ['website', 'Publish school website content (§15.1)'],
        // Learning (§10.11).
        'learning.lessons_manage' => ['learning', 'Manage lessons and materials for assigned classes (§10.11)'],
        'learning.assignments_manage' => ['learning', 'Manage assignments for assigned classes (§10.11)'],
        'learning.participate' => ['learning', 'Take part in lessons and assignments (§10.11)'],
        'live.host' => ['live_classes', 'Host live classes for assigned classes (§10.11)'],
        'live.join' => ['live_classes', 'Join live classes (§10.11)'],
        'recordings.manage' => ['live_classes.recording', 'Enable, record, download and delete live-class recordings (§10.11.12)'],
        // Sensitive and extended modules (§11). Isolated from unrelated staff (§16.2).
        'discipline.view' => ['discipline', 'View discipline records; reads audited (§11.5, §16.2)'],
        'discipline.manage' => ['discipline', 'Manage discipline records (§11.5)'],
        'clinic.view' => ['clinic', 'View clinic records; reads audited (§11.6, §16.2)'],
        'clinic.manage' => ['clinic', 'Manage clinic records (§11.6)'],
        'welfare.manage' => ['welfare', 'Welfare and safeguarding records, named designees only (§11.12)'],
        'guidance.notes' => ['guidance', 'Career and guidance notes (§11.17)'],
        'transport.manage' => ['transport', 'Manage transport routes, trips and rosters (§11.3)'],
        'transport.own_trips' => ['transport', 'Drivers: own trips and rosters only (§16.1.1)'],
        'library.manage' => ['library', 'Manage the library (§11)'],
        'hostel.manage' => ['hostel', 'Manage hostels (§11)'],
        'feeding.manage' => ['feeding', 'Manage school feeding (§11)'],
        'inspection.followup' => ['governance.inspection', 'Follow up inspection findings (§11.13)'],
        'inventory.manage' => ['inventory', 'Manage inventory (§11)'],
        'procurement.manage' => ['procurement', 'Manage procurement (§11.10)'],
        'alumni.manage' => ['alumni', 'Manage alumni records (§11)'],
        'idcards.issue' => ['id_cards', 'Issue ID cards (§16.1)'],
    ];

    /** @return list<PermissionDefinition> */
    public static function forDomain(AuditDomain $domain): array
    {
        $data = match ($domain) {
            AuditDomain::Platform => self::PLATFORM,
            AuditDomain::Governance => self::GOVERNANCE,
            AuditDomain::School => self::SCHOOL,
            AuditDomain::Public => [],
        };
        $central = $domain !== AuditDomain::School;
        $definitions = [];

        foreach ($data as $key => $row) {
            $flags = $row[2] ?? '';
            $definitions[] = new PermissionDefinition($domain, $key, $row[0], $row[1], $central || str_contains($flags, 'M'), str_contains($flags, 'S'));
        }

        return $definitions;
    }

    /** @return list<PermissionDefinition> */
    public static function all(): array
    {
        return [...self::forDomain(AuditDomain::Platform), ...self::forDomain(AuditDomain::Governance), ...self::forDomain(AuditDomain::School)];
    }

    public static function find(AuditDomain $domain, string $key): ?PermissionDefinition
    {
        foreach (self::forDomain($domain) as $definition) {
            if ($definition->key === $key) {
                return $definition;
            }
        }

        return null;
    }

    public static function get(AuditDomain $domain, string $key): PermissionDefinition
    {
        return self::find($domain, $key) ?? throw new InvalidArgumentException("Unknown {$domain->value} permission \"{$key}\".");
    }
}
