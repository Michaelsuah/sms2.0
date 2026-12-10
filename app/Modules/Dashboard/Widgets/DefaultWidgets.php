<?php

declare(strict_types=1);

namespace App\Modules\Dashboard\Widgets;

use App\Modules\ClassSponsors\Livewire\SponsoredClassWidget;
use App\Modules\ClassSponsors\Livewire\UnsponsoredClassesWidget;
use App\Modules\Dashboard\Groups\DashboardGroup as G;
use App\Modules\Dashboard\Livewire\FeatureOverviewWidget;
use App\Modules\Dashboard\Livewire\SetupChecklistWidget;
use App\Modules\Timetable\Livewire\MyLessonsTodayWidget;

/**
 * The widgets of the twelve §30.2 dashboards. Three work now (setup checklist, feature overview, school modules);
 * the rest are PLACEHOLDERS for modules built later. They carry the module's real permission, feature and scope so
 * their visibility is already tested, but they show only to developers (WidgetVisibility::placeholdersEnabled)
 * and are labelled "Coming in Prompt NN". Each owning prompt replaces its placeholder with a working widget
 * (WidgetRegistry::replace) and lists it in its own evidence.
 *
 * Permissions are keys of the viewer's own domain catalog; the feature is the catalog key of the module the data
 * belongs to (§8.7.1). Scope: Teachers see only assigned classes, Class Sponsors only the sponsored class,
 * governance officers only their district/county/national assignment, parents only linked students (§16.2, §16.4).
 */
final class DefaultWidgets
{
    /** @return list<Widget> */
    public static function all(): array
    {
        $livewire = fn (string $class) => 'livewire:'.$class;
        $ph = fn (string $key, string $title, array $groups, ?string $permission, ?string $feature, int $prompt, string $description, string $icon, WidgetScope $scope = WidgetScope::None) => new Widget($key, $title, $groups, $permission, $feature, $scope, null, $prompt, $description, $icon);

        return [
            // ── Working widgets ─────────────────────────────────────────────────────────────────────────────────
            new Widget('school.setup_checklist', 'Getting your school ready', [G::SchoolAdministrator], 'config.manage', 'dashboard',
                view: $livewire(SetupChecklistWidget::class), description: 'Guided setup steps and what to do next (§30.3).', icon: 'list-checks', size: 'lg'),
            new Widget('platform.feature_overview', 'Feature catalog', [G::PlatformAdministrator], 'features.activate', 'platform.features',
                view: $livewire(FeatureOverviewWidget::class), description: 'How many modules are in development, in pilot or generally available.', icon: 'toggle-right', size: 'lg'),
            new Widget('school.unsponsored_classes', 'Classes without a Class Sponsor', [G::SchoolAdministrator], 'sponsors.assign', 'class_sponsors',
                view: $livewire(UnsponsoredClassesWidget::class), description: 'Classes of the year with no active Class Sponsor (§10.3.1).', icon: 'triangle-alert'),
            new Widget('school.modules', 'Your school\'s modules', [G::SchoolAdministrator, G::Principal], 'features.request', 'platform.features',
                view: 'dashboard::widgets.school-modules', description: 'See which modules are switched on and ask AfroLandTech for changes.', icon: 'toggle-right'),

            // ── AfroLandTech Platform Administrator (§30.2; never shown to governance users) ──────────────────────
            $ph('platform.schools', 'Schools and onboarding', [G::PlatformAdministrator], 'tenant.provision', 'platform.tenancy', 12, 'Schools by status, applications waiting for approval.', 'school'),
            $ph('platform.billing', 'Subscription payments', [G::PlatformAdministrator], 'billing.report', 'platform.billing', 26, 'Payments to verify, allocations and reconciliation.', 'wallet'),
            $ph('platform.sms_credits', 'SMS credits', [G::PlatformAdministrator], 'sms.allocate', 'platform.sms', 18, 'Central SMS balance and school allocations.', 'mail'),
            $ph('platform.learner_identity', 'Learner identity reviews', [G::PlatformAdministrator], 'learner_identity.review', 'platform.learner_identity', 16, 'Possible duplicate learners waiting for review.', 'users'),
            $ph('platform.backups', 'Backups and monitoring', [G::PlatformAdministrator], 'backup.manage', 'foundation.backup', 11, 'Last backup per school and active alerts.', 'shield-check'),

            // ── Principal (school leadership + school reporting, §16.3) ───────────────────────────────────────────
            $ph('principal.approvals', 'Waiting for your approval', [G::Principal], 'promotion.approve', 'promotion', 22, 'Promotion lists, results and documents to approve.', 'circle-check'),
            $ph('principal.attendance', 'Attendance today', [G::Principal], 'attendance.view', 'attendance', 19, 'Students and staff present today, by class.', 'calendar-check'),
            $ph('principal.results', 'Results overview', [G::Principal], 'gradesheet.final.view', 'results', 21, 'Grade sheets submitted and finalised this period.', 'chart-column'),
            $ph('principal.finance', 'Fees collected', [G::Principal], 'finance.view', 'finance', 23, 'Fees collected and outstanding, in LRD and USD.', 'banknote'),
            $ph('principal.school_reporting', 'School reports to the district', [G::Principal], 'reports.prepare', 'governance.school_reporting', 34, 'Reports to prepare, submit or correct.', 'file-text'),

            // ── School Administrator ──────────────────────────────────────────────────────────────────────────────
            $ph('admin.students', 'Students', [G::SchoolAdministrator], 'students.view', 'students', 16, 'Enrolled students by class and new admissions.', 'users'),
            $ph('admin.staff_accounts', 'Staff and user accounts', [G::SchoolAdministrator], 'users.manage', 'users_roles', 17, 'Staff without an account, accounts waiting for a role.', 'user'),
            $ph('admin.subscription', 'Subscription', [G::SchoolAdministrator], 'subscription.view', 'platform.billing', 26, 'Your plan, amount due and payment status.', 'wallet'),

            // ── Finance Officer ───────────────────────────────────────────────────────────────────────────────────
            $ph('finance.collections', 'Payments today', [G::FinanceOfficer], 'finance.payments_record', 'finance', 23, 'Payments recorded today, by currency.', 'banknote'),
            $ph('finance.outstanding', 'Outstanding fees', [G::FinanceOfficer], 'finance.reports', 'finance', 23, 'Balances by class and the oldest unpaid bills.', 'wallet'),
            $ph('finance.expenditure', 'Spending waiting for approval', [G::FinanceOfficer], 'finance.expenditure_prepare', 'finance', 24, 'Expenditure you prepared and its approval status.', 'clipboard-list'),

            // ── Registrar ─────────────────────────────────────────────────────────────────────────────────────────
            $ph('registrar.admissions', 'Admissions', [G::Registrar], 'admissions.manage', 'admissions', 16, 'New applications and students waiting for a class.', 'clipboard-list'),
            $ph('registrar.transfers', 'Transfers', [G::Registrar], 'transfers.initiate', 'transfers', 28, 'Transfers in and out waiting for action.', 'repeat'),
            $ph('registrar.documents', 'Documents to issue', [G::Registrar], 'documents.issue', 'documents', 27, 'Report cards, transcripts and certificates requested.', 'file-text'),

            // ── Teacher (assigned classes only) ───────────────────────────────────────────────────────────────────
            new Widget('teacher.classes', 'My classes today', [G::Teacher], 'timetable.view', 'timetable', WidgetScope::ClassSubjectAssignment,
                view: $livewire(MyLessonsTodayWidget::class), description: 'Your lessons today from the timetable.', icon: 'calendar'),
            $ph('teacher.attendance', 'Attendance to take', [G::Teacher], 'attendance.record', 'attendance', 19, 'Classes where today\'s attendance is not yet taken.', 'calendar-check', WidgetScope::ClassSubjectAssignment),
            $ph('teacher.grades', 'Grades due', [G::Teacher], 'grades.enter', 'grades', 20, 'Assessments still waiting for your grades.', 'pencil', WidgetScope::ClassSubjectAssignment),

            // ── Class Sponsor (the sponsored class only, §10.3.1) ─────────────────────────────────────────────────
            new Widget('sponsor.class', 'My sponsored class', [G::ClassSponsor], 'students.view', 'class_sponsors', WidgetScope::ClassSponsorAssignment,
                view: $livewire(SponsoredClassWidget::class), description: 'Your class and its learners; attendance at a glance comes with attendance.', icon: 'users'),
            $ph('sponsor.gradesheets', 'Grade sheets to compile', [G::ClassSponsor], 'gradesheet.master.compile', 'results', 21, 'Subjects submitted for your class and sheets to compile.', 'clipboard-list', WidgetScope::ClassSponsorAssignment),

            // ── Student (own records) ─────────────────────────────────────────────────────────────────────────────
            $ph('student.results', 'My results', [G::Student], 'portal.own_records', 'portals.student', 29, 'Your latest grades and report cards.', 'chart-column', WidgetScope::OwnRecords),
            $ph('student.learning', 'My lessons and assignments', [G::Student], 'learning.participate', 'learning', 31, 'Lessons to read and assignments due.', 'book-open', WidgetScope::OwnRecords),

            // ── Parent (linked students only) ─────────────────────────────────────────────────────────────────────
            $ph('parent.children', 'My children', [G::Parent], 'portal.linked_students', 'portals.parent', 29, 'Attendance, results and notices for each child.', 'users', WidgetScope::LinkedStudents),
            $ph('parent.fees', 'Fees and payments', [G::Parent], 'portal.linked_students', 'portals.parent', 29, 'What is due and what you have paid.', 'wallet', WidgetScope::LinkedStudents),

            // ── District Education Officer (assigned district only) ───────────────────────────────────────────────
            $ph('deo.reports', 'School reports to review', [G::DistrictEducationOfficer], 'reports.district.review', 'governance.district_reporting', 34, 'Reports submitted by schools in your district.', 'file-text', WidgetScope::GeoDistrict),
            // Prompt 14 (D14-3): working widgets that open the scoped governance map.
            new Widget('deo.map', 'Schools in my district', [G::DistrictEducationOfficer], 'map.view', 'platform.mapping', WidgetScope::GeoDistrict,
                view: 'dashboard::widgets.governance-map', description: 'Map and list of the schools you oversee.', icon: 'map-pinned'),

            // ── County Education Officer (assigned county only) ───────────────────────────────────────────────────
            $ph('ceo.reports', 'District reports to review', [G::CountyEducationOfficer], 'reports.county.review', 'governance.county_reporting', 34, 'Consolidated district reports in your county.', 'file-text', WidgetScope::GeoCounty),
            new Widget('ceo.map', 'Schools in my county', [G::CountyEducationOfficer], 'map.view', 'platform.mapping', WidgetScope::GeoCounty,
                view: 'dashboard::widgets.governance-map', description: 'Map and list of the schools in your county.', icon: 'map-pinned'),

            // ── Ministry / National ───────────────────────────────────────────────────────────────────────────────
            $ph('national.reports', 'County reports to review', [G::MinistryNational], 'reports.national.review', 'governance.national_reporting', 34, 'Consolidated county reports.', 'landmark', WidgetScope::GeoNational),
            $ph('national.statistics', 'Statistics for publication', [G::MinistryNational], 'statistics.approve_publication', 'governance.national_reporting', 34, 'National statistics waiting for approval (small counts suppressed).', 'chart-column', WidgetScope::GeoNational),
        ];
    }
}
