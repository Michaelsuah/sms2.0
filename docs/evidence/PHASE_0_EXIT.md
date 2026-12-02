# Phase 0 exit — Architecture and Product Foundation

- §27 Phase 0, OPS-06. Prompt 11 task 9, AC5.
- **Exit condition (§27):** "a test school can be provisioned into its own database; cross-tenant access tests fail as expected; a restore test passes."
- **Prompt 11 task 9 adds:** MFA enforcement and the feature-state tests.
- **Date:** 2 December 2026.
- **Prompts:** 00–11. Status is in `planning/IMPLEMENTATION_PROMPT_EXECUTION_REGISTER.md`. Prompts 00–10 are merged to `main`; Prompt 11 is on branch `prompt/11-backup-monitoring`.

## Exit gates

| Gate | Result | Evidence |
|---|---|---|
| **A test school can be provisioned into its own database** | PASS | Prompt 05 AC1, re-run in the Prompt 11 suite (`tests/Acceptance/Prompt05/Ac1TestSchoolProvisionedTest.php`): checklist `docs/evidence/PROMPT_05/ACCEPTANCE_CHECKLIST.md`. The Prompt 11 restore drill provisioned three schools through the production path: `docs/evidence/dr/restore-drill-2026-12-02.md` |
| **Cross-tenant access tests fail as expected** | PASS | Isolation group (`tests/Isolation/`, including the new backup and restore isolation tests). Prompt 05 baseline: `docs/evidence/PROMPT_05/ACCEPTANCE_CHECKLIST.md`. Prompt 11 run: the isolation JUnit in `docs/evidence/PROMPT_11/test-output/` (counts in `docs/evidence/PROMPT_11/REPORT.md`). Database-account isolation of the backup and restore accounts is in the drill |
| **A restore test passes** | PASS (local) | Single-school restore drill: point-in-time and "latest" restores verified; 12 s and 24 s against the 4-hour RTO; 5 s measured data loss against the 1-hour RPO; other schools unchanged. See `docs/evidence/dr/restore-drill-2026-12-02.md`. The drill ran in the local Docker stack (Q-084 safe default (a)); a VPS run is deferred (D11-1) |
| **MFA enforcement (D-61)** | PASS | Prompt 06 acceptance suite, re-run in the Prompt 11 suite: `docs/evidence/PROMPT_06/ACCEPTANCE_CHECKLIST.md`, `docs/evidence/PROMPT_06/MFA_ROLE_MATRIX.md` |
| **Feature-state tests (§8.7)** | PASS | Prompt 08 acceptance suite, re-run in the Prompt 11 suite: `docs/evidence/PROMPT_08/ACCEPTANCE_CHECKLIST.md` |

## §27 Phase 0 scope, item by item

| §27 Phase 0 item | Prompt | Status |
|---|---|---|
| Architecture and decision register sign-off; developer handoff | 01 | Done (`docs/evidence/PROMPT_01/REPORT.md`) |
| Central database, tenant registry, resolver, automated school provisioning, tenant-aware queues, local multi-database environment | 04, 05 | Done (`docs/evidence/PROMPT_05/REPORT.md`) |
| KVM 4 provisioning, monitoring, off-server encrypted backups with a passing restore test | 11 | Scripts, runbooks, monitoring and backups done and tested locally. **Real VPS: deferred (D11-1, EV-20/EV-21, Prompt 43)** |
| Authentication with mandatory server-enforced MFA (D-61); authorization (role, permission, scope, feature state); four domains | 06, 07 | Done (`docs/evidence/PROMPT_06/REPORT.md`, `docs/evidence/PROMPT_07/REPORT.md`) |
| Design system, component library and dashboard layouts | 09 | Done with recorded deferrals (`docs/evidence/PROMPT_09/REPORT.md`) |
| Feature catalog and activation framework | 08 | Done with recorded deferrals (`docs/evidence/PROMPT_08/REPORT.md`) |
| County, district and school registries; permanent codes; governance assignments | 10 | Done with recorded deferrals (`docs/evidence/PROMPT_10/REPORT.md`) |
| Audit logging, storage abstraction, publication-store skeleton | 04 | Done (`docs/evidence/PROMPT_04/REPORT.md`) |

## What Phase 0 does not claim

- **No production or staging server** has been provisioned. Production provisioning is Prompt 43, and it needs EV-20 and an authorization record.
- **A person has not yet repeated the restore drill** (Prompt 11 §13): `docs/evidence/PROMPT_11/MANUAL_CHECK.md`.
- **Restore cadence** (monthly random school, quarterly full platform) is not scheduled yet: Prompt 39 (Q-088). The full-platform restore exists as a runbook only.
- **No capacity figure** is claimed for KVM 4: there are no load tests yet (§19.2.4).
- **Open questions** are recorded with safe defaults: Q-120 (peak school hours), Q-121 (backup key escrow), Q-122 (who releases the issuance hold).

## Verdict

Verdict: PASS WITH RECORDED DEFERRALS. Every §27 exit condition is met in the local environment. The only deferrals are the externally gated items above (EV-20, EV-21; Q-084 safe default) and the human check.

Sign-off: chief-architect — APPROVED (2026-12-02) — conditions: Prompt 11 REPORT.md written and the final `make test` (incl. e2e) and `make scan` evidence refreshed before the PR (P11 not "Passed" until then); D11-1 VPS drill and P11-F10/F11 before go-live (Prompt 43); D11-2 human check open; A-1 (P11-F12) and A-4 (P11-F3) tracked
