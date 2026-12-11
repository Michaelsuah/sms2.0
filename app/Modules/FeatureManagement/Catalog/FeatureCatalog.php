<?php

declare(strict_types=1);

namespace App\Modules\FeatureManagement\Catalog;

use InvalidArgumentException;

/**
 * The complete AfroLandTech feature catalog (FEA-01, §8.7.1, §29.A.1–A.4, §29.B, §10, §11, §21, §21.1, D-04, D-49).
 *
 * Sources: one entry per §29.A module row (A.1 platform, A.2 governance, A.3 school, A.4 public), split into the
 * submodules and capabilities the document names as separately activated or as dependency targets (§10.11.13 Online
 * Learning / Live Classroom; §10.4.11 Assessment Components; §10.4.12 Descriptive Assessment; §10.6.3 Financial
 * Holds; §12.5 Emergency SMS; §10.4.9 parent grade-change SMS; §11.8 Payroll; §29.B base record set).
 * Foundations (§29.A.6) are NOT entries (Foundations::KEYS). Dependencies are those of §21, §21.1 and §29.A that name a
 * catalog entry; the Notification Engine, document template engine and file storage are platform infrastructure, not
 * catalog entries, so they are not listed (ADR 0011 §2). Conditional dependencies ("only if fees are billed") are not
 * hard dependencies. A platform service (P) depends only on other platform services: it is never activated per school
 * (only its release status counts), and §29 lists mutual links between P services and the school modules they serve
 * (Learner Identity ↔ Student Management, Transfer Verification ↔ Student Transfers), which as hard dependencies would
 * be cycles. Those links are named in the description instead (ADR 0011 §2).
 *
 * Every entry starts "in development" (Prompt 08 task 1) except Feature Management itself, built and accepted in this
 * prompt (pilot), and Dashboard (Prompt 09). The prompt that builds a module moves it to pilot. Keys are PERMANENT: a removed entry is retired,
 * never reused. Changing this file is a catalog change: bump VERSION.
 *
 * Decisions D8-2 (Enrollment is part of the base Student record set) and D8-3 (governance modules without a school
 * context are evaluated on release status only) are in docs/decisions/2026-12-01-prompt-08-decisions.md.
 */
final class FeatureCatalog
{
    public const VERSION = 9;

    private const P = 'platform';

    private const G = 'governance';

    private const S = 'school';

    private const PUB = 'public';

    /**
     * key => [name, level, parent, class, domain, description, sections, dependencies, options]
     * options: fixed (cannot be deactivated or have its release status changed), gate (EV ID: refused in production
     * while the external validation is open), release (initial release status), jobs.
     *
     * @var array<string, array<int, mixed>>
     */
    private const ENTRIES = [
        // ── §29.A.1 AfroLandTech Central Platform (P) ──────────────────────────────────────────────────────────
        'platform.tenancy' => ['Tenant & School Management', 'module', null, 'platform', self::P, 'Onboarding approval, provisioning, lifecycle, offboarding', '§29.A.1, §9.3, §9.10', ['platform.geography'], ['release' => 'pilot', 'jobs' => ['lifecycle:tick (grace, archive, final warning, deletion request; Prompt 13)', 'School provisioning runs (Prompt 12)']]],
        'platform.geography' => ['Global Registries & Codes', 'module', null, 'platform', self::P, 'Counties, districts, schools, current-district history', '§29.A.1, §8.5', [], ['release' => 'pilot', 'jobs' => ['registries:flag-vacancies (daily)']]],
        'platform.features' => ['Feature Management', 'module', null, 'platform', self::P, 'Catalog, plans, activation, history (depends on the tenant registry, part of the tenancy foundation)', '§29.A.1, §8.7', [], ['fixed' => true, 'release' => 'pilot', 'jobs' => ['features:apply-schedules (scheduled activation and deactivation)', 'Impact preview and deactivation per school', 'Feature change notices to school administrators']]],
        'platform.billing' => ['Subscription Billing & Mobile Money', 'module', null, 'platform', self::P, 'Per-student charges, payments, allocation, reconciliation (uses the Student Management snapshot)', '§29.A.1, §13', ['platform.learner_identity'], ['jobs' => ['Subscription charge generation', 'Subscription synchronization']]],
        'platform.billing.automated_mobile_money' => ['Automated mobile money confirmation', 'capability', 'platform.billing', 'platform', self::P, 'Provider API confirmation of subscription payments; manual verification always stays available', '§13.4, §33.5, D-33', [], ['gate' => 'EV-09']],
        // Prompt 18 built the central SMS credit ledger and moved this entry to pilot (catalog version 9).
        'platform.sms' => ['SMS Credit Allocation', 'module', null, 'platform', self::P, 'Credit ledger', '§29.A.1, §12.5, D-29, D-31', [], ['release' => 'pilot', 'jobs' => ['sms:reconcile (nightly balance check, stale reservations, unusual-consumption alerts)']]],
        // Prompt 14 built location verification and the internal/governance map and moved this entry to pilot (catalog version 5).
        'platform.mapping' => ['School Network Mapping', 'module', null, 'platform', self::P, 'Coordinates, verification, tiles', '§29.A.1, §8.8', ['platform.tenancy'], ['release' => 'pilot']],
        // Prompt 16 built the Learner Identity Service and moved this entry to pilot (catalog version 7).
        'platform.learner_identity' => ['Learner Identity Service', 'module', null, 'platform', self::P, 'Learner IDs, duplicate review, merges (serves Student Management)', '§29.A.1, §10.2.2', [], ['release' => 'pilot']],
        'platform.transfer_verification' => ['Transfer Verification Service', 'module', null, 'platform', self::P, 'Cross-school packet release (serves Student Transfers)', '§29.A.1, §10.9.5', []],
        'platform.tenant_export' => ['Tenant Database Export', 'module', null, 'platform', self::P, 'Backup, moves, offboarding (depends on the resolver, part of the tenancy foundation)', '§29.A.1, §19.1, §9.10.5', [], ['release' => 'pilot', 'jobs' => ['Manual tenant exports (D-45 approval, D-46 notice)', 'Pre-deletion backup (§9.10.5)', 'Structured self-service export', 'exports:expire (links, staged bundles, expired exports)']]],
        'platform.devices' => ['Device & Installation Management', 'module', null, 'platform', self::P, 'Registry, block/revoke', '§29.A.1, §14.6', []],
        'platform.learning_services' => ['Online Learning Service Allocation', 'module', null, 'platform', self::P, 'Media config, quotas, health (serves Online Learning)', '§29.A.1, §10.11.9', []],

        // ── §29.A.2 Education Governance ───────────────────────────────────────────────────────────────────────
        'governance.assignments' => ['Governance Assignments', 'module', null, 'platform', self::G, 'Principal/DEO/County Education Officer/Ministry scope', '§29.A.2, §8.6.4', ['platform.geography'], ['release' => 'pilot']],
        'governance.school_reporting' => ['School Reporting (Principal)', 'module', null, 'central', self::G, 'Prepare and submit reports', '§29.A.2, §8.6.3', ['governance.assignments']],
        'governance.district_reporting' => ['District Reporting', 'module', null, 'central', self::G, 'Review, consolidate', '§29.A.2, §8.6.3', ['governance.school_reporting']],
        'governance.county_reporting' => ['County Reporting', 'module', null, 'central', self::G, 'Review, consolidate', '§29.A.2, §8.6.3', ['governance.district_reporting']],
        'governance.national_reporting' => ['National Reporting', 'module', null, 'central', self::G, 'National dashboards, publication approval', '§29.A.2, §8.6.3', ['governance.county_reporting']],
        'governance.analytics' => ['Analytics & Intelligence', 'module', null, 'central', self::G, 'Indicators, trends, compliance', '§29.A.2, §17.3', ['governance.assignments'], ['jobs' => ['Aggregation snapshots']]],
        'governance.inspection' => ['School Inspection & Supervision', 'module', null, 'central', self::G, 'Visits, findings, follow-up', '§29.A.2, §11.13', ['governance.assignments', 'infrastructure']],

        // ── §29.A.3 School Management: base school record set (B, D-49, §29.B) ─────────────────────────────────
        // Prompt 09 built the role dashboard shells and moved this entry to pilot (catalog version 2).
        'dashboard' => ['Dashboard', 'module', null, 'base', self::S, 'Role-specific landing view', '§29.A.3, §10.1', [], ['release' => 'pilot']],
        // Prompt 15 built the school configuration base set and the staff accounts and roles screens and moved these two
        // entries to pilot (catalog version 6).
        'school_configuration' => ['School Configuration', 'module', null, 'base', self::S, 'Base administration: terminology, branding, preferences', '§29.A.3, §22', [], ['release' => 'pilot']],
        'users_roles' => ['Users & Roles', 'module', null, 'base', self::S, 'School user accounts, roles and permission grants', '§29.A.3, §10.1, §16.2', [], ['release' => 'pilot']],
        // Prompt 16 built student records, guardians and the admissions foundation and moved these three entries to pilot
        // (catalog version 7). Prompt 17 built enrolment (class placement) and moved Enrollment to pilot (catalog version 8).
        'students' => ['Student Management', 'module', null, 'base', self::S, 'Core records, identity references', '§29.A.3, §10.2', ['platform.learner_identity'], ['release' => 'pilot']],
        'students.enrollment' => ['Enrollment Management', 'submodule', 'students', 'base', self::S, 'Assigning students to a class/section for an academic year (base per D8-2, Q-106)', '§10.2, §21', ['classes', 'academic_year'], ['release' => 'pilot']],
        'guardians' => ['Parents/Guardians', 'module', null, 'base', self::S, 'Guardian records and linkage to students', '§29.A.3, §10.2', ['students'], ['release' => 'pilot']],
        // Prompt 15 built academic years, structures, levels and curriculum and moved this entry to pilot (catalog version 6).
        'academic_year' => ['Academic Year & Session', 'module', null, 'base', self::S, 'Configurable Year/Semester/Period hierarchy', '§29.A.3, §9.11, §10.3', [], ['release' => 'pilot']],
        // Prompt 17 built classes, subjects, class-subject assignments, the timetable and Class Sponsors and moved these
        // entries to pilot (catalog version 8).
        'classes' => ['Classes', 'module', null, 'base', self::S, 'Class/grade levels and sections', '§29.A.3, §10.3', ['academic_year'], ['release' => 'pilot']],
        'subjects' => ['Subjects', 'module', null, 'base', self::S, 'Subject catalog for the school', '§29.A.3, §10.3', [], ['release' => 'pilot']],
        'class_subjects' => ['Class-Subject', 'module', null, 'base', self::S, 'Assigns subjects and teachers to classes', '§29.A.3, §10.3', ['classes', 'subjects'], ['release' => 'pilot']],
        'timetable' => ['Timetable', 'module', null, 'base', self::S, 'Weekly class schedule', '§29.A.3, §10.3, §21', ['class_subjects'], ['release' => 'pilot']],
        'class_sponsors' => ['Class Sponsors', 'module', null, 'base', self::S, 'Class Sponsor and Assistant Sponsor assignment', '§29.A.3, §10.3.1, §21', ['classes', 'academic_year', 'users_roles', 'hr.staff_records'], ['release' => 'pilot']],

        // ── §29.A.3 School Management: centrally activated (C) ─────────────────────────────────────────────────
        // Q-148: §29.A.3 says Admissions depends on Website, §21 the other way round. Kept as recorded until AfroLandTech answers.
        'admissions' => ['Admissions', 'module', null, 'central', self::S, 'Applications, offers', '§29.A.3, §10.2', ['website'], ['release' => 'pilot']],
        'attendance' => ['Attendance (student, staff)', 'module', null, 'central', self::S, 'Daily/period attendance', '§29.A.3, §10.5, §21', ['timetable'], ['jobs' => ['Absence notifications']]],
        'grades' => ['Assessment (Grade Submission, Examinations, Grading)', 'module', null, 'central', self::S, 'Period grades, semester examinations, grading scales and formulas', '§29.A.3, §10.4, §21', ['academic_year', 'class_subjects', 'timetable']],
        'grades.assessment_components' => ['Assessment Components', 'submodule', 'grades', 'central', self::S, 'Configurable assessment components', '§10.4.11, §21.1', []],
        'grades.descriptive' => ['Descriptive Assessment', 'submodule', 'grades', 'central', self::S, 'Descriptive assessment for early childhood, kindergarten and lower primary', '§10.4.12, §21.1', ['classes']],
        'results' => ['Results, Grade Sheets & Report Cards, Ranking, Grade Change Alerts', 'module', null, 'central', self::S, 'Results', '§29.A.3, §10.4.4–§10.4.9, §21', ['grades', 'class_sponsors', 'guardians'], ['jobs' => ['Grade change alerts']]],
        'results.parent_grade_change_sms' => ['Parent grade-change SMS', 'capability', 'results', 'central', self::S, 'SMS to parents/guardians when a finalized grade changes (school-enabled)', '§10.4.9, §21', ['sms']],
        'promotion' => ['Promotion & Graduation', 'module', null, 'central', self::S, 'Promotion engine, simulation, graduation', '§29.A.3, §10.4.8, §10.4.13, §21', ['results', 'subjects', 'classes']],
        'documents' => ['Academic Documents & Verification', 'module', null, 'central', self::S, 'Issuance, registry', '§29.A.3, §10.4.10, §21', ['results']],
        'transfers' => ['Student Transfers', 'module', null, 'central', self::S, 'Lifecycle', '§29.A.3, §10.9, §21', ['documents', 'students', 'attendance', 'finance', 'platform.transfer_verification']],
        'finance' => ['Finance', 'module', null, 'central', self::S, 'Billing, collections, categories, currency, income, expenditure, incl. the manual subscription payment line (D-71)', '§29.A.3, §10.6, §21', ['academic_year']],
        'finance.funds' => ['Fund Management, Budgets, Accounting Foundation', 'submodule', 'finance', 'central', self::S, 'Funds and control; full GL deferred (D-56)', '§29.A.3, §10.6.4–§10.6.6, §21.1', []],
        'finance.holds' => ['Document Financial Holds', 'capability', 'finance', 'central', self::S, 'Optional, school-controlled holds on releasing documents (off by default)', '§29.A.3, §10.6.3, §21, D-40', ['documents'], ['gate' => 'EV-02']],
        'hr' => ['Human Resources', 'module', null, 'central', self::S, 'Staff, contracts, leave, workload (records are base)', '§29.A.3, §10.10, §21.1', []],
        // Prompt 17 built the base staff records and moved this entry to pilot (catalog version 8); the rest of HR is Prompt 25.
        'hr.staff_records' => ['HR staff records', 'submodule', 'hr', 'base', self::S, 'Basic staff records needed for class and subject assignments', '§29.B, §10.10', [], ['release' => 'pilot']],
        'payroll' => ['Payroll', 'module', null, 'central', self::S, 'Payroll runs', '§29.A.3, §11.8, §21, §21.1', ['hr', 'finance']],
        'communication' => ['Communication (Notifications, Notice Board, Chat, Email)', 'module', null, 'central', self::S, 'Messaging', '§29.A.3, §10.7', []],
        'memos' => ['Internal Memos', 'submodule', 'communication', 'central', self::S, 'Official, numbered internal memos', '§10.7.1, §21', ['hr.staff_records', 'users_roles']],
        // Prompt 18 built SMS sending through the Notification Engine and Emergency SMS and moved both to pilot (catalog
        // version 9). Parent grade-change SMS stays in development until its sender exists (Prompt 21).
        'sms' => ['SMS', 'module', null, 'central', self::S, 'SMS through the Notification Engine (activated separately, §29.A.3)', '§29.A.3, §10.7, §12', ['platform.sms'], ['release' => 'pilot', 'jobs' => ['Scheduled SMS sending']]],
        'sms.emergency' => ['Emergency SMS', 'capability', 'sms', 'central', self::S, 'Highest-priority SMS within the per-term emergency allowance', '§12.5, §21.1, D-31', [], ['release' => 'pilot']],
        'portals' => ['Portals and Homework', 'module', null, 'central', self::S, 'Self-service', '§29.A.3, §10.8', []],
        'portals.student' => ['Student Portal', 'submodule', 'portals', 'central', self::S, 'Own records only', '§10.8, §16.2', ['students']],
        'portals.parent' => ['Parent Portal', 'submodule', 'portals', 'central', self::S, 'Formally linked students only', '§10.8, §16.2', ['guardians']],
        'portals.teacher' => ['Teacher Portal', 'submodule', 'portals', 'central', self::S, 'Teacher-facing aggregation of classes, marks, attendance, homework, memos', '§10.8', []],
        'portals.homework' => ['Homework', 'submodule', 'portals', 'central', self::S, 'Simple assignment register for schools without Online Learning', '§10.8', []],
        'learning' => ['Online Learning', 'module', null, 'central', self::S, 'Lessons, materials, assignments, quizzes, discussions, progress', '§29.A.3, §10.11, §21.1', ['classes', 'subjects', 'class_subjects', 'students'], ['jobs' => ['Notifications', 'Deadline reminders', 'Progress aggregation', 'Quiz marking', 'Metadata processing', 'Reports']]],
        'live_classes' => ['Live Virtual Classroom', 'module', null, 'central', self::S, 'Live audio-first classes on the separate media server (D-53, D-54)', '§29.A.3, §10.11.2, §10.11.13, §21.1', ['learning'], ['gate' => 'EV-14', 'jobs' => ['Live session reminders']]],
        'live_classes.recording' => ['Live class recordings', 'capability', 'live_classes', 'central', self::S, 'Recording of live classes (off by default)', '§10.11.12, D-55', [], ['gate' => 'EV-03']],
        'transport' => ['Transportation', 'module', null, 'central', self::S, 'Vehicles, routes, trips, safety', '§29.A.3, §11.3, §21.1', ['students', 'hr', 'finance']],
        'library' => ['Library Management', 'module', null, 'central', self::S, 'Library catalog and loans', '§29.A.3, §11.1', ['students'], ['jobs' => ['Overdue notices']]],
        'hostel' => ['Hostel Management', 'module', null, 'central', self::S, 'Hostel rooms and allocations', '§29.A.3, §11.2', ['students']],
        'inventory' => ['Inventory Management', 'module', null, 'central', self::S, 'Stock and assets', '§29.A.3, §11.4', []],
        'procurement' => ['Procurement', 'module', null, 'central', self::S, 'Purchase requests, approvals, orders, goods received, suppliers', '§29.A.3, §11.10, §21.1', ['finance', 'finance.funds', 'inventory']],
        'feeding' => ['School Feeding', 'module', null, 'central', self::S, 'Feeding days, meals, beneficiaries, food stock', '§29.A.3, §11.11', ['students', 'inventory', 'finance.funds']],
        'infrastructure' => ['School Infrastructure & Facilities', 'module', null, 'central', self::S, 'Buildings, classrooms, facilities, condition, repairs', '§29.A.3, §11.9', ['inventory', 'finance']],
        'welfare' => ['Student Welfare & Safeguarding', 'module', null, 'central', self::S, 'Sensitive care records', '§29.A.3, §11.12', ['students']],
        'discipline' => ['Discipline Management', 'module', null, 'central', self::S, 'Sensitive care records', '§29.A.3, §11.5', ['students']],
        'clinic' => ['School Clinic / Health', 'module', null, 'central', self::S, 'Sensitive care records', '§29.A.3, §11.6', ['students']],
        'grants' => ['School Grants Management', 'module', null, 'central', self::S, 'Grant applications, awards, tranches, spending', '§29.A.3, §11.14', ['finance.funds']],
        'alumni' => ['Alumni Management', 'module', null, 'central', self::S, 'Alumni records, events, contributions', '§29.A.3, §11.15', ['promotion', 'communication', 'finance.funds']],
        'extracurricular' => ['Extracurricular Activities & Sports', 'module', null, 'central', self::S, 'Clubs, teams, events, achievements', '§29.A.3, §11.16', ['students', 'communication']],
        'guidance' => ['Career & Guidance Services', 'module', null, 'central', self::S, 'Guidance sessions, career interests, destinations', '§29.A.3, §11.17', ['students']],
        'id_cards' => ['Student ID Cards', 'module', null, 'central', self::S, 'Student identification cards', '§29.A.3, §11.7, §21', ['students', 'students.enrollment']],
        'website' => ['School Website & Public Profile', 'module', null, 'central', self::S, 'School site, profile fields', '§29.A.3, §15', ['public.directory']],
        'website.document_portal' => ['School Public Websites & Document Portal', 'submodule', 'website', 'central', self::S, 'School sites; graduate document retrieval', '§29.A.4, §15.4, §21', ['documents']],

        // ── §29.A.4 Public Website and Public Services (P) ─────────────────────────────────────────────────────
        'public.website' => ['Central Public Education Website', 'module', null, 'platform', self::PUB, 'News, notices, calendars, statistics, resources', '§29.A.4, §15.5', []],
        'public.directory' => ['Public School Directory & Map', 'module', null, 'platform', self::PUB, 'Search, profiles, map, list', '§29.A.4, §15.6', ['platform.mapping']],
        'public.onboarding' => ['Public Onboarding Information & Applications', 'module', null, 'platform', self::PUB, 'Join AfroLandTech', '§29.A.4, §15.7', ['platform.tenancy']],
        'public.document_verification' => ['Public Document Verification', 'module', null, 'platform', self::PUB, 'Verify documents (index of Academic Documents)', '§29.A.4, D-51', []],
        'public.transfer_status' => ['Public Transfer Status', 'module', null, 'platform', self::PUB, 'Check status (index of Student Transfers)', '§29.A.4', []],
    ];

    /** @var array<string, FeatureDefinition>|null */
    private static ?array $definitions = null;

    /** @return array<string, FeatureDefinition> */
    public static function all(): array
    {
        if (self::$definitions !== null) {
            return self::$definitions;
        }

        $out = [];
        foreach (self::ENTRIES as $key => $e) {
            /** @var array{fixed?: bool, gate?: string, release?: string, jobs?: list<string>} $options */
            $options = $e[8] ?? [];
            /** @var list<string> $dependsOn */
            $dependsOn = $e[7];
            $class = ActivationClass::from((string) $e[3]);
            $out[$key] = new FeatureDefinition(
                key: $key,
                name: (string) $e[0],
                level: FeatureLevel::from((string) $e[1]),
                parent: $e[2] === null ? null : (string) $e[2],
                class: $class,
                domain: (string) $e[4],
                description: (string) $e[5],
                sections: (string) $e[6],
                dependsOn: $dependsOn,
                // Base entries can never be deactivated (D-49); platform services are not school-activated at all.
                deactivatable: $class === ActivationClass::Central && ! ($options['fixed'] ?? false),
                initialRelease: ReleaseStatus::from($options['release'] ?? ReleaseStatus::InDevelopment->value),
                productionGate: $options['gate'] ?? null,
                jobs: $options['jobs'] ?? [],
            );
        }

        return self::$definitions = $out;
    }

    public static function find(string $key): ?FeatureDefinition
    {
        return self::all()[$key] ?? null;
    }

    public static function get(string $key): FeatureDefinition
    {
        return self::find($key) ?? throw new InvalidArgumentException("Unknown feature [{$key}].");
    }

    /** Catalog entries plus foundations: every feature key a permission may name. */
    public static function isKnownKey(string $key): bool
    {
        return isset(self::all()[$key]) || Foundations::has($key);
    }

    /** Keys locked against release-status changes and deactivation in the UI. */
    public static function isFixed(string $key): bool
    {
        $options = self::ENTRIES[$key][8] ?? [];

        return is_array($options) && ($options['fixed'] ?? false) === true;
    }
}
