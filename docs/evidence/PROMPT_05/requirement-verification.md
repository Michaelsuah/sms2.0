# Prompt 05 — requirement verification

- Date: 2026-11-27.
- Commit: 90415af.
- Catalogue: `planning/requirements-analysis/REQUIREMENTS_CATALOGUE.md`.
- Matrix: `docs/traceability/TRACEABILITY_MATRIX.md` (the rows below were updated in this prompt).

| ID | Status after Prompt 05 | Remaining owner |
|---|---|---|
| TEN-01 | Done | — |
| TEN-02 | Done (school code FK added with the school registry) | 10/12 |
| TEN-03 | Partial: user-membership resolution done; host-based resolution for public sites | 33 (P05-F4); 06 implements membership (P05-F1) |
| TEN-04 | Done | — |
| TEN-05 | Done | — |
| TEN-06 | Partial: requests, queues, cache, files, sessions, DB accounts done; exports and map endpoints | 13/14/41 |
| TEN-07 | Done | — |
| TEN-10 | Done for the resolver; operational move procedure | 39 |
| TEN-11 | Partial: allow-list, gateway, enforcement done; per-service readable fields | 16/26/28/34-37 (P05-F3) |
| IR-01 | Done (production account design: Q-099) | 43 |
| OFF-01 | Partial: statuses, transitions, history, status gate; timed lifecycle and §9.10.7 fields | 13 |
| AUZ-05 | Partial: groundwork; permission, read-only enforcement and console | 07/12 (P05-F2, P05-F9) |
| AUD-01 | Partial: school audit per school DB; cross-tenant and support actions audited in both logs | 38/39 |
| SUB-08 | Partial: status gate and subscription-only access | 26 |
| FS-01 | Partial: school files isolated per school; object storage | 39 |

None of these requirements is EV-gated (`planning/risk-register/RISK_AND_EXTERNAL_DEPENDENCY_REGISTER.md`): no external value was needed or invented. The technical defaults (support access 30/120 minutes, failed jobs kept 7 days, job timeout 80 s) are labelled as implementation recommendations in ADR 0008.
