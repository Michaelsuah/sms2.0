# PROMPT 12 — Central Platform administration, school onboarding and provisioning

## 1. Purpose
Deliver the platform administration console and the governed onboarding workflow. It runs from an onboarding record (or application), through authorized approval, to provisioning that produces every artefact §9.9 requires.

## 2. Architecture sections to review
§8.2, §8.3, §8.4, §8.4.1, §8.5 (profile fields, provisioning workflow Figure 6, search and reporting, source of truth, change requests), §9.3, §9.9, §15.7 (applications never create tenants), §16.1/§16.1.1 (platform roles), §30.3 (guided setup), §12.6 (onboarding notifications).

## 3. Implementation objectives
- Platform administrators can create and approve school onboarding profiles and provision tenants.
- Each new school receives: registry record, database, default academic structure configuration hook, default roles, plan features, profile, currency and numbering defaults, initial SMS allocation hook, Student ID sequence, setup checklist, and an unpublished public profile.
- School administrators see their own profile and can request changes.

## 4. Detailed tasks
1. **Onboarding profile (central)** per §8.5 table:
   - county and district (active only), school name, generated code, category and levels (platform-managed lists, not hardcoded), address and coordinates (captured as Pending; verification in Prompt 14), estimated enrolment (labelled "planning estimate").
   - Principal name, phone and email with dated history (restricted fields).
   - Optional Principal photo and school photo (FileStore, restricted).
   - The record carries a status: Draft → Submitted → Approved → Provisioning → Provisioned, or Rejected.
2. **Category and level lists.** `school_categories` and `school_levels` are platform-managed (Government, Private, Mission plus additions; Primary, Junior High, Semi-Senior High, Senior High plus additions such as Kindergarten).
3. **Approval gate.** Only a user with `onboarding.approve` can approve, and approval is audited. Public applications (Prompt 33) create Draft records only; they never create a tenant.
4. **Provisioning orchestration (`ProvisionSchool`).** Runs these steps in order; each step is idempotent and resumable, and progress is shown in the UI:
   1. allocate school code (Prompt 10)
   2. create tenant + DB (Prompt 05)
   3. seed role templates (Prompt 07)
   4. apply plan entitlements and the base feature set (Prompt 08)
   5. set default currency config (operating currency choice; LRD/USD supported, §10.6.2) and document-numbering defaults (patterns; the module comes in Prompt 27)
   6. default academic-structure configuration (§9.9), through a hook; Prompt 15 supplies the content. Until then, record a pending step and never invent a structure.
   7. initialise the Student ID sequence table (Prompt 16 consumes it)
   8. create the setup checklist (Prompt 09)
   9. create the unpublished public profile draft (Prompt 33 consumes it)
   10. initial SMS allocation (Prompt 18; until then record a pending allocation instruction)
   11. create the first School Administrator account with forced MFA enrolment and an invitation link (email/SMS via the Notification Engine; Fake until Prompt 18)
   12. audit the whole run

   Grading and promotion rules: provisioning **does not** create them. It marks the setup checklist item "Approve grading & promotion rules" as required before results can be finalized (§9.9, §10.4.8, enforced in Prompt 22).
5. **Platform console.**
   - School list with search and filters: county, district, category, level, tenant status, subscription status.
   - Aggregate counts: schools, estimated enrolment, actual active students (aggregated later), PWA adoption (later), SMS usage (later). Use placeholders that say "available after Prompt NN", never fake numbers.
   - Tenant detail page: lifecycle status, databases, features, audit history, support access log.
   - Plans, platform configuration (global defaults), monitoring views (uptime, errors, per-school DB health and capacity) and the platform-level audit of cross-tenant administrative actions (§8.2, PLT-01).
6. **Support access UI.** Platform users with `support.access` start a time-limited support session for a school with a mandatory reason. The school sees the support log in its own audit view (§8.4: "Support access only, audited").
7. **School side.**
   - "School profile" page (read-only view of the central profile; §8.5 source of truth) and a change-request form (e.g. new Principal). AfroLandTech applies changes through an audited workflow.
   - The transfer-directory projection (name, code, county, district only) for later use by Prompt 28.
8. **Notifications.** Onboarding status notifications to the applicant contact and the new school administrator invitation go through the Notification Engine interface (Fake adapter until Prompt 18).

## 5. Required Claude Code agents
laravel-backend-engineer (lead), multi-tenancy-specialist, livewire-frontend-engineer, security-engineer, code-reviewer.

## 6. Required skills
laravel-module-development, tenancy-isolation, blade-livewire-tailwind, auth-mfa-authorization, pest-testing.

## 7. Required external tools
Pest, Playwright.

## 8. Expected files and deliverables
`app/Modules/Onboarding/**`, `app/Modules/PlatformAdmin/**`, Livewire screens, the provisioning orchestrator with a step log, and `docs/modules/onboarding.md`. Also a runbook entry: "Onboard a school".

## 9. Database changes
Central: `school_profiles`, `school_profile_history`, `principal_contacts` (dated), `school_categories`, `school_levels`, `school_profile_levels`, `onboarding_records`, `provisioning_runs`, `provisioning_steps`, `profile_change_requests`, `support_sessions`. Tenant: `student_id_sequences` (empty), `document_number_patterns` (defaults), `school_settings` (currency defaults).

## 10. Security requirements
- Approval and provisioning are permission-gated and audited.
- Principal contact data is visible only to authorized platform roles.
- Photos are restricted.
- The admin invitation link is single-use and expiring.
- The first admin must enrol MFA.

## 11. Tenant isolation requirements
- Provisioning touches exactly one new tenant DB.
- A school's view of its profile shows only its own record.
- Isolation tests: a school admin of A cannot read B's profile or change requests. Support sessions are scoped to one tenant and expire.

## 12. Automated tests
- The end-to-end provisioning test asserts every §9.9 artefact.
- The approval gate: an unapproved record can't be provisioned.
- Resume after an injected failure.
- Change request workflow.
- Support session expiry and audit visibility on the school side.
- Search filters.
- Playwright: onboard a school end-to-end as a platform admin, then log in as the new school admin, enrol MFA, and see the setup checklist.

## 13. Manual verification
Onboard "Demo Mission School" in a test county and district. Check the code, the database, the admin invite in Mailpit, and the checklist.

## 14. Acceptance criteria
- AC1: Onboarding requires approval; applications never create tenants.
- AC2: Provisioning produces every §9.9 artefact (grading-rule approval is enforced later and flagged on the checklist).
- AC3: The platform console lists, filters and shows tenant details with history.
- AC4: Support access is time-limited, reasoned, and audited in both places.
- AC5: Schools view their own profile and submit change requests.

## 15. Dependencies on previous prompts
05–11 Passed.

## 16. Conditions before proceeding
Phase 0 exit gate signed off.

## 17. Documentation updates
Onboarding module doc, a platform admin quick guide, CHANGELOG and the register.

## 18. Final report requirements
Protocol section D.
