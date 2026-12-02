# Prompt 12 — Central Platform administration, school onboarding and provisioning — Final Report

Status: Passed with recorded deferrals
Branch/PR/commit: `prompt/12-platform-onboarding`; commits 371624d (code), d124b05 (tests), 7b84a28 (review fixes), f8f1ecd (style); PR #14 (https://github.com/Michaelsuah/sms2.0/pull/14)

Current state found at start: Prompts 05–11 passed and merged; Phase 0 exit signed off. Tenant provisioning, registry codes, role templates, entitlements, setup checklist, per-request support access and the DataTable already existed and were reused, not rewritten. Missing: onboarding records, approval gate, the §9.9 orchestration, the platform console, persisted support sessions, school profile and change requests, activation links, the `tenants.school_code` foreign key. Details: `CURRENT_STATE.md`.

Requirements addressed:
- PLT-01 Done; PLT-02 Done; GEO-04 Done; AUZ-05 Done (Prompt 12 part completes it).
- TEN-09 Partial: every artefact Prompt 12 owns is produced; academic structure (Prompt 15) and the initial SMS allocation (Prompt 18) are recorded pending hooks; grading-rule approval enforced in Prompt 22.
- GEO-05 Partial: search, filters and county/district totals done; subscription status (26), active students (37), PWA adoption (30), SMS usage (18) are labelled placeholders.
- PLT-03 Partial: profile and change requests done; the transfer directory projection is ready, its use is Prompt 28.
- Follow-ups closed: P05-F2, P05-F9, P06-F6, P06-F11, P06-F17 (D6-5 closed), P07-F2, P10-F1, P10-F6 (Prompt 12 part), P11-F8, P09-F1 (School profile step), P09-F2 (new lists).

What was built:
- `app/Modules/Onboarding`: models, `OnboardingService` (Draft → Submitted → Approved/Rejected → Provisioning → Provisioned; approver never a preparer, editor or submitter), `ProfileChanges`, `ProvisionSchool` + `ProvisionSchoolJob` (12 idempotent, resumable queued steps with a step log), `TransferDirectory`, `OnboardingNotifier` (log-only until Prompt 18), photo route, `onboarding:reinvite`, Livewire screens (list, form, record with live progress, school profile, school support log).
- `app/Modules/PlatformAdmin`: console (schools with filters and totals, school page), categories and levels, change requests, monitoring with backups and restores, platform audit, read-only configuration, `SupportSessions` + `support:close-expired`.
- `app/Modules/Identity/Activation`: single-use activation links; `MfaEnrol` refuses set-up for flagged accounts without the link's session mark; factor resets of MFA-required accounts send the link with the reset notice.
- Registry: `RegistryActor::provisioning` (school registration only, `tenant.provision`). Catalogs: permission v3 (`onboarding.manage`, `onboarding.approve`, `onboarding.contacts_view`), feature v4 (Tenant & School Management pilot). Menus accept "any of" permissions. Named `activation` rate limiter.
- Docs: ADR 0017, `docs/modules/onboarding.md`, `docs/runbooks/onboard-a-school.md`, `docs/guides/platform-admin-onboarding.md`, decisions file, Q-123–Q-127, CHANGELOG, traceability.

Database changes:
- Central: `school_categories`, `school_levels`, `onboarding_records`, `school_profiles`, `school_profile_levels`, `school_profile_history`, `principal_contacts`, `provisioning_runs`, `provisioning_steps`, `profile_change_requests`, `support_sessions`, `central_account_activations`; `central_users.activation_required`; FK `tenants.school_code` → `schools.code`.
- Tenant: `school_settings`, `document_number_patterns`, `student_id_sequences`, `account_activations`; `users.activation_required`.

Tests (command `make test` = `make test-fast` + `make e2e`; outputs in `test-output/`):
- Pest (all groups except isolation): 1,123 passed, 14,929 assertions; coverage gate passed (app/Modules 87.0%, app/Support 90.9%).
- New in Prompt 12: acceptance 28 (`tests/Acceptance/Prompt12`), provisioning robustness 7, activation links 11, arch 1; permission matrix 34 tests (every new route × every role).
- Isolation: 104 passed (7 new in `tests/Isolation/OnboardingIsolationTest.php`).
- Playwright: 55 passed (desktop and throttled mobile), including the onboarding journey: preparer → different approver → queued provisioning → invitation from Mailpit → activation → forced MFA → setup checklist.
- PHPStan, Pint, hook tests, Gitleaks: pass. `make scan`: no leaks, no audit advisories, Trivy clean.

Acceptance criteria:
- AC1 PASS — `ACCEPTANCE_CHECKLIST.md`, `tests/Acceptance/Prompt12/Ac1OnboardingRequiresApprovalTest.php`
- AC2 PASS — `Ac2ProvisioningProducesEveryArtefactTest.php`, `tests/Feature/Onboarding/ProvisioningRobustnessTest.php`, Playwright onboarding journey
- AC3 PASS — `Ac3PlatformConsoleTest.php`, permission matrix
- AC4 PASS — `Ac4SupportAccessTest.php`, isolation tests
- AC5 PASS — `Ac5SchoolProfileChangeRequestsTest.php`, isolation tests

Reviews:
- code-reviewer: request changes (C12-1 killed run not resumable, C12-2 failed invitation recorded as sent; 5 should-fix, 9 nits). All blocking and should-fix resolved; nits resolved or accepted with reasons (`REVIEW_RESOLUTION.md`).
- security-engineer: pass with changes (S12-1–S12-7 should-fix, 5 nits). All resolved; S12-3 applied as Q-127 safe default.
- Reports: `docs/reviews/prompt-12-code-review.md`, `docs/reviews/prompt-12-security-review.md`. The fixes were made after the reviews and are covered by new tests; a re-review of commit 7b84a28 is recommended before merge.

External gates honoured:
- No price, plan credit quantity or SMS allocation invented (Q-124, EV-gated pricing): pending instruction only.
- No academic structure or grading rules invented (Q-027, §10.4.8).
- Notification Engine absent (Prompt 18): applicant notices log-only (recorded deferral P12-F2, stated on screen); the invitation is a security message sent by mail (D12-3).
- No production action; nothing EV-gated is newly implemented.

ADRs written: ADR 0017 (onboarding, provisioning orchestration, console, activation links, support sessions).

Deviations / open issues / questions for AfroLandTech:
- Decisions D12-1–D12-4 answered in the session. Questions Q-123–Q-127 (safe defaults applied).
- Changes to existing tests, none weakening a check: Prompt 08 AC1 lists `platform.tenancy` as released (D9-1); the setup checklist test now expects the School profile screen; the feature-gate arch scan exempts Livewire's own trait methods; activation routes added to the public identity routes; fixtures register real registry schools (the E2E school code is now `01001001`).
- Deferrals: P12-F1 manual §13 check by a person (`MANUAL_CHECK.md`); P12-F2 applicant notices (18); P12-F3 SMS allocation (18); P12-F4 academic structure hook (15); P12-F5 placeholders (18/26/30/37); P12-F6 named limiters (38); P12-F7–F10 (13/30/34/38/39).

Next prompt readiness: yes. Prompt 13 (tenant lifecycle and export) builds on the console's school page and the onboarding records; nothing it needs is blocked.
