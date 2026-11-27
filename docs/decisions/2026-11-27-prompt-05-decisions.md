# Prompt 05 — decisions and follow-ups (27 November 2026)

Written by Claude Code from AfroLandTech's answers in the Prompt 05 session. AfroLandTech confirms this record
when approving the Prompt 05 pull request.

## Decisions taken in the session

| ID | Question | Answer (AfroLandTech) | Effect |
|---|---|---|---|
| D5-1 | Prompt 05 AC3 requires that the central runtime user `alt_app` cannot reach any school schema. The Prompt 00 AC5 test proved the demo school databases exist by querying `information_schema` as `alt_app`, which only lists schemas that user has rights on, so it would fail once the grant is removed. How should Prompt 00 AC5 be handled? | **Check via the provisioning account** (recommended option), answered in the session on 27 Nov 2026 | `tests/Acceptance/Prompt00/Ac5DatabasesTest.php` keeps the same assertion (`alt_central` and `alt_tenant_demo1`–`3` exist) but looks up school schemas through the `provisioner` connection. Not a weakening: the existence check is unchanged and AC3 adds the stronger privilege checks |
| D5-2 | **Q-099**: MySQL `CREATE USER` lets `alt_provisioner` alter `alt_app` (any account without `SYSTEM_USER`), so whoever holds its password can reach the central DB and every school. Where may that password live in production? | **Recommended safe default** (27 Nov 2026, in session): the provisioner password lives only in the queue/CLI environment, never in PHP-FPM; giving `alt_app` `SYSTEM_USER` is reviewed in Prompt 38 | Enforced now in code: `TenantProvisioner` refuses to run outside the console (queue worker or CLI); test `tests/Feature/Tenancy/OperationsTest.php` "decision D5-2". Prompt 43 keeps `DB_PROVISIONER_PASSWORD` out of the web tier's environment (runbook). Prompt 38 reviews `SYSTEM_USER` for `alt_app` (P05-F14) |

## Implementation notes (no AfroLandTech decision needed)

| ID | Note |
|---|---|
| N5-1 | ADR numbering: Prompt 05 names the ADR `0007-tenancy`; 0007 is taken (Prompt 04), so it is ADR 0008 |
| N5-2 | `tests/Feature/Smoke/TestStackTest.php` (Prompt 03, not an acceptance test) now asserts the opposite of before: the tenant test databases are reachable by the provisioning account and **not** writable by `alt_app` |
| N5-3 | The Prompt 03 isolation placeholder `tests/Isolation/TenantIsolationSuiteTest.php` (a `todo`) is replaced by six real isolation test files |
| N5-4 | Follow-ups closed: P04-F3 (connection-level isolation with per-school credentials; cross-tenant actions audited in both places), P04-F6 (job payloads carry only tenant_id and record IDs; failed jobs pruned after 7 days), P04-F9 first half (school-file download path exercised end to end in `tests/Isolation/FileIsolationTest.php`; streaming of large files stays with Prompt 31) |

## Questions raised for AfroLandTech

Q-097 (which §9.10.1 stage is Pending Deletion) and Q-098 (do Suspended/Archived schools count in governance aggregation), from the architecture review, and Q-099 (production design of the provisioning account), from the security review, added to `docs/decisions/open-questions.md`. Neither blocks Prompt 05; each has a safe default.

## Follow-ups carried to later prompts

| ID | Follow-up | Prompt |
|---|---|---|
| P05-F1 | Make the school-domain user implement `HasTenantMembership` | 06 |
| P05-F2 | Define the `platform.support-access` ability (individually granted platform permission) and the support console | 07, 12 |
| P05-F3 | Declare the readable tables/columns of each cross-tenant service within §9.2.1 (Learner Identity 16, Subscription Sync 26, Transfer Verification 28, Reporting Aggregation 34/37), with the per-service isolation tests of data-ownership §3.1 | 16, 26, 28, 34/37 |
| P05-F4 | Host-based school resolution for public websites and the document portal | 33 |
| P05-F5 | Timed lifecycle (D-20) on `ChangeTenantStatus`; §9.10.7 lifecycle fields; archive and two-person deletion (D-21) | 13 |
| P05-F6 | Alert on `tenancy.provisioning_failed` and `security.cross_tenant_denied` | 38/39 |
| P05-F7 | Production account set-up per `docs/runbooks/tenancy-database-accounts.md`; fix the deployment record format used by `tenants:migrate` | 43 |
| P05-F9 | Enforce read-only support access (Q-075 safe default) before defining `platform.support-access` (ADR 0008 row 14a, architecture C-3) | 07, 12 |
| P05-F10 | Test that no ForEachTenant task copies school data centrally or across schools; aggregation only through Reporting Aggregation (ADR 0008 row 11a, C-2) | 34/37 |
| P05-F11 | Final status transition table, incl. Pending Deletion reactivation (Q-097) | 13 |
| P05-F12 | Scrub school values from `failed_jobs` exception text in the central DB (architecture A-8) | 38/39 |
| P05-F13 | Harden the S-4 arch test (AST instead of regex); test the support permission once defined (S-5) | 07, 38 |
| P05-F14 | Review `SYSTEM_USER` for `alt_app` so the provisioner cannot alter it (D5-2) | 38 |
| P05-F8 | Provisioning account per additional database server when schools move hosts | 39 |
