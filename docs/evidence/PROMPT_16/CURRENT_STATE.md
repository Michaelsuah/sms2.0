# Prompt 16 — current state found at start (8 December 2026)

Start: branch `prompt/16-learner-identity-students`, cut from `prompt/15-academic-structure` at 83b6f67. 83b6f67 is the head of Prompt 15, which was merged into `main` as PR #20 (26966c9) on 8 December 2026. Prompts 10, 12 and 15, which Prompt 16 depends on, have passed. This file was written from the code at that commit.

## Present and reused, not rewritten

- **D-60 framework (Prompt 07):** `ApprovalOperation::LearnerIdentityChange` (`learner_identity_change`), in the platform domain, with approver permission `learner_identity.manage` and owning prompt 16. No code used it yet.
- **Permission catalog:**
  - **Platform:** `learner_identity.review` and `learner_identity.manage`, with the `learner_identity_reviewer` role template.
  - **School:** `students.view`, `students.register`, `students.edit` and `admissions.manage`, in the Registrar, School Administrator, Principal, Vice Principal and Teacher templates.
- **Feature catalog (VERSION 6):** `students`, `guardians`, `admissions` and `platform.learner_identity`, all in development. `admissions` depends on `website` (§29.A.3).
- **Cross-tenant paths (Prompt 04):** `CrossTenantService::LearnerIdentity` is declared, with no reader yet.
- **Codes (Prompt 10):**
  - `CodeAllocator`, which locks the counter row and respects `IssuanceGuard` after a restore (Q-023);
  - `StudentIdPrefix::fromSchoolCode()`;
  - `CodeLimits`.
- **Provisioning (Prompt 12):** the tenant table `student_id_sequences` and the `StudentIdSequence` model, initialised for the provisioning year. `school_settings` exists for the Student ID width setting.
- **AcademicCalendar contract (Prompt 15):** `Api\AcademicCalendar` with `years()`, `year()` and `currentYearFor()`.
- **Platform dashboard widget (Prompt 09):** the `platform.learner_identity` placeholder.
- **Supporting services:** `FileStore` and `PhotoSanitizer` (Prompt 14), the audit logger, `SecurityAlerts` and `RequiresRecentConfirmation` (Prompt 15).

## Missing

- The central Learner Identity Registry: tables, the Learner ID sequence, matching, reuse, the review queue, corrections, merges and unmerges.
- Student, guardian, custom-field and applicant tables, models, services and screens in the school database.
- Student ID issuance in the transaction that saves the student, and the width setting.
- The registrar and platform review screens, routes, menu entries and permission-matrix rows.
- Documentation: ADR, module doc, privacy note, quick guide.
