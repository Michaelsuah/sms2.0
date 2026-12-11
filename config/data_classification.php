<?php

declare(strict_types=1);

/*
| §9.10.4 data classification for deletion (OFF-04, Prompt 13, ADR 0018). Every table of a school database and every
| class of school file is classified BEFORE any deletion can run:
|
|   1 = deletable: purged at Permanent Deletion, with a deletion audit entry and verification
|   2 = legally/contractually retained: kept in the restricted archive (the school database itself, D13-4) and never
|       deleted while EV-01 / EV-24 are open
|   3 = backup copies: age out under the backup retention policy (§19); not live data (listed for completeness)
|
| retention_verified (Category 1 only, required; Q-134, AfroLandTech 3 December 2026): true only when AfroLandTech has
| verified that no legal or contractual retention applies. Only verified Category 1 objects are ever purged; an
| unverified one is kept ("retained_unverified") until EV-01 legal review verifies it. Marked verified now: purely
| technical data (sessions, reset/activation tokens, recovery codes, second factors, idempotency keys, the permission
| catalog copy, the set-up checklist). A later prompt marks its own table verified only with AfroLandTech's written
| confirmation, recorded in docs/decisions/.
|
| academic_record = true marks academic records: §9.10.6 row 1 blocks their PRODUCTION deletion while EV-01 is open,
| so they are kept like Category 2 until legal counsel sets the periods.
|
| Every module prompt that adds a tenant table (database/migrations/tenant) or a file class MUST add it here.
| tests/Arch/DataClassificationTest.php fails for an unclassified table, and the deletion job refuses to run when the
| live school database holds a table that is not listed. Keys: "table:<name>" or "files:<class>".
*/

return [
    // Laravel's migration repository of the school database: kept so the archive stays a readable schema.
    'table:migrations' => ['category' => 2, 'module' => 'tenancy', 'description' => 'Schema version of the retained archive'],

    // Prompt 04 foundations.
    'table:audit_events' => ['category' => 2, 'module' => 'audit', 'description' => 'School audit log (§18.2); Category 2 until legal review (config alt.audit.retention, EV-01)'],
    'table:idempotency_keys' => ['category' => 1, 'retention_verified' => true, 'module' => 'foundation', 'description' => 'Replay protection keys (IR-03)'],
    'table:file_objects' => ['category' => 1, 'retention_verified' => false, 'module' => 'files', 'description' => 'Metadata of the school\'s private files'],

    // Prompt 06 identity.
    'table:users' => ['category' => 1, 'retention_verified' => false, 'module' => 'identity', 'description' => 'School user accounts'],
    'table:roles' => ['category' => 1, 'retention_verified' => false, 'module' => 'identity', 'description' => 'School roles'],
    'table:user_roles' => ['category' => 1, 'retention_verified' => false, 'module' => 'identity', 'description' => 'Role assignments'],
    'table:recovery_codes' => ['category' => 1, 'retention_verified' => true, 'module' => 'identity', 'description' => 'MFA recovery codes (hashed)'],
    'table:login_events' => ['category' => 1, 'retention_verified' => false, 'module' => 'identity', 'description' => 'Sign-in history'],
    'table:user_sessions' => ['category' => 1, 'retention_verified' => true, 'module' => 'identity', 'description' => 'Session list'],
    'table:password_resets' => ['category' => 1, 'retention_verified' => true, 'module' => 'identity', 'description' => 'Password reset tokens (hashed)'],
    'table:mfa_factors' => ['category' => 1, 'retention_verified' => true, 'module' => 'identity', 'description' => 'Second factors (encrypted)'],
    'table:account_activations' => ['category' => 1, 'retention_verified' => true, 'module' => 'identity', 'description' => 'Single-use activation links (hashed)'],

    // Prompt 07 authorization.
    'table:permissions' => ['category' => 1, 'retention_verified' => true, 'module' => 'authorization', 'description' => 'School copy of the permission catalog'],
    'table:role_permissions' => ['category' => 1, 'retention_verified' => false, 'module' => 'authorization', 'description' => 'Role grants'],
    'table:approval_requests' => ['category' => 2, 'module' => 'authorization', 'description' => 'Maker-checker requests (D-60): audit and financial control records'],
    'table:approval_decisions' => ['category' => 2, 'module' => 'authorization', 'description' => 'Maker-checker decisions (D-60)'],

    // Prompt 09 / 12 school set-up.
    'table:setup_checklist_items' => ['category' => 1, 'retention_verified' => true, 'module' => 'dashboard', 'description' => 'Guided set-up checklist'],
    'table:school_settings' => ['category' => 1, 'retention_verified' => false, 'module' => 'onboarding', 'description' => 'Currency and other school settings'],
    'table:document_number_patterns' => ['category' => 2, 'module' => 'onboarding', 'description' => 'Document number counters: numbers are never reused and stay verifiable (§10.4.10, D-26)'],
    'table:student_id_sequences' => ['category' => 2, 'module' => 'onboarding', 'description' => 'Student ID counters: identifiers are never reused (§8.5, §10.2.2)'],

    // Prompt 16 students, guardians and admissions (STU-01–STU-04, LID-03, ADR 0021). Student records, their lifecycle,
    // identifiers and previous schools are academic records; guardians, form fields and applications are Category 1 and
    // stay unverified until AfroLandTech confirms no retention applies (EV-01).
    'table:students' => ['category' => 1, 'retention_verified' => false, 'academic_record' => true, 'module' => 'students', 'description' => 'Student records with the Learner ID reference and Student ID (§10.2, §10.2.2)'],
    'table:student_identifiers' => ['category' => 1, 'retention_verified' => false, 'academic_record' => true, 'module' => 'students', 'description' => 'Learner ID, Student ID and external identifier history (§10.2.2 A, E)'],
    'table:student_status_history' => ['category' => 1, 'retention_verified' => false, 'academic_record' => true, 'module' => 'students', 'description' => 'Append-only student lifecycle (§10.2.3)'],
    'table:previous_school_references' => ['category' => 1, 'retention_verified' => false, 'academic_record' => true, 'module' => 'students', 'description' => 'Previous school references (§10.2.2 F)'],
    'table:guardians' => ['category' => 1, 'retention_verified' => false, 'module' => 'guardians', 'description' => 'Parents and guardians (§10.2)'],
    'table:student_guardians' => ['category' => 1, 'retention_verified' => false, 'module' => 'guardians', 'description' => 'Student–guardian links with relationship and main contact (§10.2)'],
    'table:custom_field_definitions' => ['category' => 1, 'retention_verified' => false, 'module' => 'students', 'description' => 'School-defined student and application form fields (§10.2.1)'],
    'table:custom_field_values' => ['category' => 1, 'retention_verified' => false, 'module' => 'students', 'description' => 'Values of the school-defined fields (§10.2.1)'],
    'table:applicants' => ['category' => 1, 'retention_verified' => false, 'module' => 'admissions', 'description' => 'Applications to the school (§10.2)'],
    'table:applicant_reviews' => ['category' => 1, 'retention_verified' => false, 'module' => 'admissions', 'description' => 'Append-only application review steps (§10.2)'],
    // Prompt 15 academic calendar (ACS-01–ACS-07, ADR 0020). The structure, levels and curriculum give meaning to every
    // grade, attendance and examination record (§9.11.6), so they are academic records, kept like those records.
    'table:academic_levels' => ['category' => 1, 'retention_verified' => false, 'academic_record' => true, 'module' => 'academic_calendar', 'description' => 'Academic levels offered, with grading model type (§10.3.2)'],
    'table:academic_years' => ['category' => 1, 'retention_verified' => false, 'academic_record' => true, 'module' => 'academic_calendar', 'description' => 'Academic years (§9.11.1)'],
    'table:academic_structures' => ['category' => 1, 'retention_verified' => false, 'academic_record' => true, 'module' => 'academic_calendar', 'description' => 'Versioned academic structures per year (§9.11.3)'],
    'table:academic_structure_levels' => ['category' => 1, 'retention_verified' => false, 'academic_record' => true, 'module' => 'academic_calendar', 'description' => 'Which levels use which structure in a year'],
    'table:structure_levels' => ['category' => 1, 'retention_verified' => false, 'academic_record' => true, 'module' => 'academic_calendar', 'description' => 'Structure terminology per depth (§9.11.1)'],
    'table:structure_nodes' => ['category' => 1, 'retention_verified' => false, 'academic_record' => true, 'module' => 'academic_calendar', 'description' => 'Semesters, periods, terms and other structure instances'],
    'table:final_examinations' => ['category' => 1, 'retention_verified' => false, 'academic_record' => true, 'module' => 'academic_calendar', 'description' => 'Final examinations, separate from periods (§9.11.2)'],
    'table:curriculum_versions' => ['category' => 1, 'retention_verified' => false, 'academic_record' => true, 'module' => 'academic_calendar', 'description' => 'Curriculum versions per level (§10.3.2)'],
    'table:curriculum_subjects' => ['category' => 1, 'retention_verified' => false, 'academic_record' => true, 'module' => 'academic_calendar', 'description' => 'Subjects of a curriculum version, core or optional'],
    'table:structure_correction_requests' => ['category' => 2, 'module' => 'academic_calendar', 'description' => 'Corrections of locked structures with before/after configuration (§9.11.5, D-60)'],
    // Prompt 07 table, dropped by the Prompt 17 migration (2026_12_09_100001); still classified because rolling that
    // migration back recreates it.
    'table:assignments' => ['category' => 1, 'retention_verified' => false, 'module' => 'authorization', 'description' => 'Prompt 07 class-subject and sponsor assignments (dropped in Prompt 17)'],

    // Prompt 17 school records (HR-01, CLS-01–CLS-03, STU-05, ADR 0022). Prompt 07's opaque `assignments` table is
    // dropped and `assistant_sponsor_grants` rebuilt on real sponsor assignments. Who taught and sponsored which class,
    // enrolments and the timetable give meaning to every grade and attendance record: academic records. Staff records
    // are personal data of the school's staff (§10.10); employee numbers are never reused, like Student IDs.
    'table:departments' => ['category' => 1, 'retention_verified' => false, 'module' => 'staff', 'description' => 'Departments of the school (§10.10)'],
    'table:staff' => ['category' => 1, 'retention_verified' => false, 'module' => 'staff', 'description' => 'Base staff records with employee number, employment type and dates (§10.10)'],
    'table:staff_positions' => ['category' => 1, 'retention_verified' => false, 'module' => 'staff', 'description' => 'Dated position history of each staff member (§10.10)'],
    'table:employee_number_counters' => ['category' => 2, 'module' => 'staff', 'description' => 'Employee number counters: numbers are never reused (§10.10)'],
    'table:class_levels' => ['category' => 1, 'retention_verified' => false, 'academic_record' => true, 'module' => 'classes', 'description' => 'Class levels, including graduating classes (§10.3)'],
    'table:class_sections' => ['category' => 1, 'retention_verified' => false, 'academic_record' => true, 'module' => 'classes', 'description' => 'Classes (sections) of each academic year (§10.3)'],
    'table:subjects' => ['category' => 1, 'retention_verified' => false, 'academic_record' => true, 'module' => 'subjects', 'description' => 'Subjects of the school (§10.3)'],
    'table:subject_academic_levels' => ['category' => 1, 'retention_verified' => false, 'academic_record' => true, 'module' => 'subjects', 'description' => 'Levels at which each subject is taught'],
    'table:class_subject_assignments' => ['category' => 1, 'retention_verified' => false, 'academic_record' => true, 'module' => 'classes', 'description' => 'Dated teacher assignments by class and subject (§10.3, §16.2)'],
    'table:class_sponsor_assignments' => ['category' => 1, 'retention_verified' => false, 'academic_record' => true, 'module' => 'class_sponsors', 'description' => 'Dated Class Sponsor and Assistant Sponsor assignments (§10.3.1)'],
    'table:assistant_sponsor_grants' => ['category' => 1, 'retention_verified' => false, 'academic_record' => true, 'module' => 'class_sponsors', 'description' => 'Report permissions granted to Assistant Sponsors (§10.3.1)'],
    'table:enrollments' => ['category' => 1, 'retention_verified' => false, 'academic_record' => true, 'module' => 'enrollment', 'description' => 'Learners in a class for an academic year, with dates (§10.2)'],
    'table:rooms' => ['category' => 1, 'retention_verified' => false, 'module' => 'timetable', 'description' => 'Rooms used on the timetable'],
    'table:timetable_slots' => ['category' => 1, 'retention_verified' => false, 'academic_record' => true, 'module' => 'timetable', 'description' => 'Periods of each school day of a year (§10.3)'],
    'table:timetable_entries' => ['category' => 1, 'retention_verified' => false, 'academic_record' => true, 'module' => 'timetable', 'description' => 'Lessons: class, subject, teacher and room in a slot (§10.3)'],
    // Prompt 18 Notification Engine (§12; ADR 0023). Message content, rendered text and addresses (encrypted) are
    // school operational data; retention is unconfirmed (EV-01), so none is verified.
    'table:notification_requests' => ['category' => 1, 'retention_verified' => false, 'module' => 'notifications', 'description' => 'Notification requests raised by modules or senders (§12.2)'],
    'table:notification_deliveries' => ['category' => 1, 'retention_verified' => false, 'module' => 'notifications', 'description' => 'One delivery per recipient and channel, with status and failure (§12.3)'],
    'table:notification_attempts' => ['category' => 1, 'retention_verified' => false, 'module' => 'notifications', 'description' => 'Each delivery attempt and provider report (§12.3)'],
    'table:notifications' => ['category' => 1, 'retention_verified' => false, 'module' => 'notifications', 'description' => 'In-app notices of school users (§12.1)'],
    'table:sms_messages' => ['category' => 1, 'retention_verified' => false, 'module' => 'notifications', 'description' => 'SMS history: message, audience, cost, sender (§12.3)'],
    'table:sms_recipients' => ['category' => 1, 'retention_verified' => false, 'module' => 'notifications', 'description' => 'Per-recipient SMS segments and provider id (§12.3)'],
    'table:notification_templates' => ['category' => 1, 'retention_verified' => false, 'module' => 'notifications', 'description' => 'The school\'s notification wording per type and channel (§22)'],
    'table:sms_templates' => ['category' => 1, 'retention_verified' => false, 'module' => 'notifications', 'description' => 'Saved SMS texts of the school (§12.3)'],
    'table:notification_preferences' => ['category' => 1, 'retention_verified' => false, 'module' => 'notifications', 'description' => 'Channels the school chose per notification type (§22)'],
    'table:push_subscriptions' => ['category' => 1, 'retention_verified' => false, 'module' => 'notifications', 'description' => 'Browser push subscriptions of school users (encrypted)'],
    'table:scheduled_notifications' => ['category' => 1, 'retention_verified' => false, 'module' => 'notifications', 'description' => 'Scheduled sends and cancellations (§12.3, D18-5)'],

    // School file storage (private/<tenant key>/, ADR 0006). "path" is the folder below the school's storage root
    // that the class covers ('' = the whole root). Later prompts split out their own classes with their own path
    // (issued documents, Prompt 27, will be academic records); the deletion job refuses to purge a folder that
    // contains a retained class (architecture review A-5).
    'files:school' => ['category' => 1, 'retention_verified' => false, 'module' => 'files', 'path' => '', 'description' => 'Uploaded school files (photographs, attachments)'],

    // Category 3: listed so the approval screen shows them; never touched by the deletion job (§9.10.4).
    'backups:school' => ['category' => 3, 'module' => 'backup', 'description' => 'Nightly and pre-deletion backups of the school database; age out under the backup retention policy (§19)'],
];
