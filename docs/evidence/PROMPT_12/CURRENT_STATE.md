# Prompt 12 — current state at start (2 December 2026)

- Branch `prompt/12-platform-onboarding` from `main` at 5c72433 (PRs #4–#13 merged). Prompts 05–11 Passed / Passed with recorded deferrals; Phase 0 exit signed off (`docs/evidence/PHASE_0_EXIT.md`).
- Already in place and reused, not rewritten:
  - `TenantProvisioner` (Prompt 05): idempotent, resumable database provisioning; seeders hook runs the school catalog/role templates (Prompt 07) and the setup checklist (Prompt 09).
  - `RegisterTenant` (Prompt 05), `RegistryService::registerSchool` with locked per-district counters (Prompt 10), `StudentIdPrefix` (Prompt 10).
  - `PlatformContext` (Prompt 05): support access with reason, time limit and both audit logs, per request only; `SupportAccessPolicy` (Q-075 safe default, Prompt 07); the `support.access` permission and gate (Prompt 07).
  - Feature entitlements and runtime gate (Prompt 08); plans screen; `platform.tenancy` catalog entry existed but was not released.
  - `SetupChecklist` and `SetupItems` (Prompt 09), DataTable and `x-alt` components (Prompt 09).
  - `SecurityMessenger` (mail + fake SMS) (Prompt 06); MFA enrolment bound to the starting session (D6-5 interim).
- Missing: onboarding records and profile, approval gate, provisioning orchestration of the §9.9 artefacts, platform console, persisted support sessions and school-side log, school profile and change requests, activation links (P06-F11/F17), `tenants.school_code` foreign key (P10-F1), onboarding permissions.
- Follow-ups assigned to Prompt 12 and their handling: see `docs/decisions/2026-12-02-prompt-12-decisions.md` (D12-4).
