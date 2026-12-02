# Prompt 12 — acceptance checklist

Test outputs: `docs/evidence/PROMPT_12/test-output/` (manifest with commit and SHA-256). Reviews and their resolution: `docs/evidence/PROMPT_12/REVIEW_RESOLUTION.md`.

| AC | Criterion | Result | Evidence |
|---|---|---|---|
| AC1 | Onboarding requires approval; applications never create tenants | PASS | `tests/Acceptance/Prompt12/Ac1OnboardingRequiresApprovalTest.php` (application = Draft only, no tenant; draft/submitted/rejected never provisioned; approver ≠ preparer, editor or submitter (D12-1, S12-2); approver sees the future administrator's email (Q-127); the run itself refuses an unapproved record); `tests/Feature/Onboarding/ProvisioningRobustnessTest.php` (revoked `tenant.provision` fails closed); Playwright `tests/e2e/onboarding.spec.ts` (preparer cannot approve; a second person approves) |
| AC2 | Provisioning produces every §9.9 artefact (grading-rule approval enforced later and flagged on the checklist) | PASS | `tests/Acceptance/Prompt12/Ac2ProvisioningProducesEveryArtefactTest.php` (registry record and code, tenant + ready database, roles, plan and base features, currency and numbering defaults, Student ID sequence, setup checklist with grading step open, profile with county/district and Principal history, unpublished public profile, invited administrator, audit; academic structure and SMS allocation recorded as pending hooks naming Prompts 15 and 18; resume after an injected failure; never adopts an existing database; sanitized errors); `ProvisioningRobustnessTest.php` (killed and stale runs, failed invitation send, web-request refusal); Playwright onboarding journey (queue worker provisions, invitation read from Mailpit) |
| AC3 | The platform console lists, filters and shows tenant details with history | PASS | `tests/Acceptance/Prompt12/Ac3PlatformConsoleTest.php` (totals and placeholders, every filter incl. malformed input, school page with lifecycle, database status, profile, status and audit history without credentials or tenant id, contacts only with `onboarding.contacts_view` and audited, refusal and 404 order); permission matrix `tests/Authorization/matrix.php` |
| AC4 | Support access is time-limited, reasoned, and audited in both places | PASS | `tests/Acceptance/Prompt12/Ac4SupportAccessTest.php` (permission, reason, duration limit, start/end in platform and school logs, school-side page, expiry refuses reads and records "expired", scheduled close, owner-only read-only view); `tests/Isolation/OnboardingIsolationTest.php` (one school only, expiry) |
| AC5 | Schools view their own profile and submit change requests | PASS | `tests/Acceptance/Prompt12/Ac5SchoolProfileChangeRequestsTest.php` (own profile without Principal contacts, setup step completion, Principal change applied with dated history and both logs, decline, name change needs `registry.manage`, permission and validation); isolation tests (A never sees B's profile or requests; B's request cannot be decided from A's page) |

## §11 tenant isolation requirements

| Requirement | Evidence |
|---|---|
| Provisioning touches exactly one new tenant DB | `OnboardingIsolationTest` (provisioning B changes nothing in A); `Ac2…` (existing schema never adopted) |
| A school's view of its profile shows only its own record | `OnboardingIsolationTest` (profile and requests; refused while another school is resolved) |
| Support sessions are scoped to one tenant and expire | `OnboardingIsolationTest`, `Ac4SupportAccessTest` |
| Activation links stay in their school and account | `OnboardingIsolationTest`, `tests/Feature/Identity/AccountActivationTest.php` (S12-4, S12-5) |
| Transfer directory exposes four fields from central data | `OnboardingIsolationTest` |

## §10 security requirements

| Requirement | Evidence |
|---|---|
| Approval and provisioning are permission-gated and audited | AC1, AC2 tests; matrix |
| Principal contact data visible only to authorized platform roles | AC3 (contacts hidden / shown and audited), AC5 (school sees name only) |
| Photos restricted | `PhotoController` (contacts_view, sensitive-read audit, sandboxed response); matrix (403 for every template) |
| Admin invitation link single-use and expiring | `AccountActivationTest` (once, 72 h, replaced by a newer link) |
| First admin must enrol MFA | `AccountActivationTest`; Playwright onboarding journey (forced enrolment, then the checklist) |

## Not covered by automation

- §13 manual check by a person: open (`MANUAL_CHECK.md`, P12-F1).
