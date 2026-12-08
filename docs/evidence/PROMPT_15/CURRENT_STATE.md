# Prompt 15 — current state found at start (8 December 2026)

Start: `main` at 4c89d8a (Prompt 14 merged as PR #18; ShellCheck fix PR #19). Prompt 12 (the dependency) had passed. Written from the code at that commit.

## Present and reused, not rewritten

- **D-60 framework (Prompt 07):** `ApprovalOperation::LockedStructureChange` (`locked_structure_change`), school domain, approver permission `academic.structure_correction_approve`, owning prompt 15. Not yet used by any code.
- **Permission catalog:** school `academic.structure_manage` and `academic.structure_correction_approve`, the Principal and School Administrator templates, plus `config.manage`, `users.manage`, `roles.manage`, `audit.view`.
- **Feature catalog (VERSION 5):** `school_configuration`, `users_roles` and `academic_year` as base modules, all "in development" (unreleased, so 404).
- **Tenant `school_settings`** key/value table and model (Prompt 12), holding branding, timezone, terminology, currency and academic defaults. Extended in Prompt 15 by using new keys, with no migration ("school_settings (extend)" in §9 of the prompt).
- **Setup checklist (Prompt 09):** item `academic_structure` (permission `academic.structure_manage`, owner prompt 15) with no route yet.
- **Provisioning (Prompt 12):** `alt.onboarding.academic_structure_hook` = `null`, so the step was recorded as `pending_hook` with owner prompt 15 (P12-F4; Q-027 safe default: an empty draft and a checklist item).
- **Roles and identity services:** `RoleManager` (no self-assignment, no self-grant of segregated or approver permissions), `IdentityAdministration`, `AccountActivations`, `AuthSession` with recent-confirmation state, `FileStore` and the school audit log.

## Missing

- Academic years, structures, levels, curricula, corrections: no tables, models, services or screens.
- The cross-module `AcademicCalendar` contract and the lock mechanism.
- School configuration screens (settings, users, roles, audit log) and a reusable "ask for the password again" helper for Livewire actions (`RequiresRecentConfirmation` was added).
- Documentation: ADR, module doc, quick guide.
