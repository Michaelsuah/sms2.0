# Prompt 04 — decisions and follow-ups (26 November 2026)

Written by Claude Code from AfroLandTech's answers in the Prompt 04 session. AfroLandTech confirms this record
when approving the Prompt 04 pull request.

## Decisions taken in the session

| ID | Question | Answer (AfroLandTech) | Effect |
|---|---|---|---|
| D4-1 | **Q-096** (security review S-4): should audit before/after snapshots keep personal values (names, dates of birth, phone numbers)? §18.5 requires "full correction history with previous and new values"; §24 asks for data minimisation | **Keep values** (recommended option), answered in the session on 26 Nov 2026 | Audit snapshots keep personal values; only secrets and the encrypted §18.5 fields are masked (`config('alt.audit.redact_*')`, ADR 0005 A7). Logs stay fully redacted (ADR 0006 L3). Audit tables are read only with audit permissions (Prompt 07). Closes code review R1. `tests/Acceptance/Prompt04/Ac2AuditAppendOnlyTest.php` asserts this behaviour |

## Follow-ups carried to later prompts

| ID | Source | Follow-up | Prompt |
|---|---|---|---|
| P04-F1 | Architecture review 3 | Store a rounding mode per school and per currency; the global `half_up` is only the fallback | 23 |
| P04-F2 | Architecture review 4, code N11 | Derive `ReportLevel` from the actor's domain and scope; statistics pass suppression before publication | 30–34 |
| P04-F3 | Architecture review 5 | The `tenant` connection must be isolated at connection level (its own credentials per school), proven by isolation tests; cross-tenant actions audited in both schools and the platform | 05 |
| P04-F4 | Architecture review 6, security S-6a/b | Split migration and runtime DB users; runtime user without TRIGGER, DROP, ALTER, CREATE ROUTINE; production sets `log_bin_trust_function_creators` and row-based binlogs; check the setting is not deprecated in MySQL 8.4 | 38/39 |
| P04-F5 | Architecture review 7 | Redesign `users` and remove the `App\Models\User` arch-test exception | 06 |
| P04-F6 | Architecture review 8 | School job payloads carry only the tenant key and record IDs; prune policy for `failed_jobs` | 05 |
| P04-F7 | Architecture review 9, security S-5 | Rotation runbook: rotating `APP_KEY` breaks IP/user-agent hash matching and in-flight idempotency replays | 38 |
| P04-F8 | Code N1 | Heartbeat or per-scope timeout for idempotent work that can run longer than 300 s | When such work exists |
| P04-F9 | Code N6, security S-13 | Exercise the school-file download path (partial until school DBs are migrated); stream large files with an incremental checksum | 05, 31 |
| P04-F10 | Code N8, security S-3 | Scrub query bindings and personal data from exception messages before logging | 38 |
| P04-F11 | Code N14 | One published row per (type, subject) under concurrency (unique index or documented lock) | 33 |
| P04-F12 | Code N15, security S-14 | Route-level check that every public route uses only `PublicationReader` (closures, Livewire covered) | 33 |
| P04-F13 | Code re-verification | Maintenance-mode 503s are logged as errors (log volume); the audit migration rollback fails on purpose — both in the Prompt 39 runbook | 39 |
| P04-F15 | Security S-5 | Consider a dedicated audit hash key with a key-ID column instead of `APP_KEY` for IP/user-agent hashes | 38 |
| P04-F16 | Security S-8, S-13 item 4 | Re-check authorization when an idempotent response is replayed; check the file permissions key at download | 07 |
| P04-F17 | Security S-3 | Decide `zend.exception_ignore_args` for production | 38 |
| P04-F14 | Prompt 02 P02-F7 | Regenerate the agent and skill data now that ADR 0004 fixes `app/Modules/<Module>/` | Next framework update |

## Notes

- The Prompt 04 ADRs are numbered 0004–0007 because ADR 0003 belongs to Prompt 03 (accepted by chief-architect).
- `docs/evidence/PROMPT_16/requirement-verification.md` is an untracked file from an earlier `/verify-requirements 16`
  run. It is not part of Prompt 04 and is not committed.
- One probe row (`action = probe.test`) is in the local development `audit_events` table from the trigger check.
  It cannot be deleted, by design; `make fresh-dev` removes it.
