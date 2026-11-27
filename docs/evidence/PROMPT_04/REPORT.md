# Prompt 04 — Application foundation — Final Report
Status: Passed
Branch/PR/commit: `prompt/04-application-foundation`; commits 0bc1e92 (implementation), 076b160 (review fixes), b172a25 (evidence) and the finalisation commit; PR #3 (https://github.com/Michaelsuah/sms2.0/pull/3), all 9 CI checks green (run 45956834111, `ci/pr3-ci-run.md`), merged to `main` on 27 Nov 2026 with AfroLandTech's approval ("approve as recommended").

Current state found at start: Prompts 00–03 Passed and CI green on `main` (run 45883509833). `app/Modules` and `app/Support` were empty, the database connection was named `mysql`, and the Laravel default migrations were in `database/migrations/`. There was no audit, storage, idempotency, money, error, export or publication code. An untracked `docs/evidence/PROMPT_16/requirement-verification.md` from an earlier session was left untouched and is not committed.

Requirements addressed:
- **Done:** PUB-05, IR-03.
- **Partial**, each with the prompt that completes it (`requirement-verification.md`): TEN-01 (05), PLT-04 (15/47), AUD-01 (05/38), SEC-01 (06/16/26/38), SEC-08 (05–07/38), SEC-09 (09), SEC-10 (38), FIN-03 (23), PUB-08 (33), RPT-13 (34/37).
- **Gated-EV:** none.

What was built:
- **Module structure (ADR 0004):** `app/Support/Database/{CentralModel,TenantModel}.php`, `app/Support/Modules/`, `app/Providers/FoundationServiceProvider.php`, `config/alt.php`. The default connection is `central`; the `tenant` connection has no database until Prompt 05. Migrations are split into `database/migrations/{central,tenant}/`.
- **Audit (ADR 0005):** `app/Support/Audit/`. `AuditLogger::record()` and `recordRead()`. The log is append-only at three layers: the model, the query builder and MySQL triggers. Rollback is refused. Snapshots are redacted per D4-1. IP addresses and user agents are stored as keyed hashes.
- **Files (ADR 0006):** `app/Support/Files/`. FileStore uses `{tenant|central}/{module}/{yyyy}/{mm}/{ulid}.{ext}` paths and `file_objects` metadata. Download links are signed, last 5 minutes and are bound to user and scope (`routes/web.php` `files.download`). Downloads are audited and sent with a sandbox CSP. Public disks are refused, and Laravel's local `serve` is off.
- **Idempotency (ADR 0005):** `app/Support/Idempotency/`. It provides the `idempotent` middleware, `RunOnce` job middleware and `IdempotencyStore::once()`.
- **Money (ADR 0005):** `app/Support/Money/`. Money uses `BcMath\Number` and never floats. Currencies are LRD and USD from config. It includes `ExchangeRate`, `MonetaryAmounts`, the `monetaryRecord()` and `money()` column macros, and `HasMonetaryRecord`, which makes stored amounts immutable.
- **Errors (ADR 0007):** `app/Support/Errors/` and `resources/views/errors/`. Users see friendly pages, and APIs get problem+json. A reference number is shown only when the error is logged.
- **Request context and logs (ADR 0006):** `app/Support/Http/` and `app/Support/Logging/`. There is a server-generated request ID and a `json` log channel. Every channel has PII redaction, and models are redacted too.
- **Exports (ADR 0007):** `app/Support/Reporting/`. `ReportOutput` runs the mandatory `OutputFilter` steps, then dompdf or OpenSpout. Exports are stored with FileStore and audited. A `ReportLevel` is required, and above-school exports are refused until D-59 is built. The XLSX writer guards against formula injection.
- **Publication (ADR 0007):** `app/Support/Publication/` holds the `publications` table, `PublicationReader` and `Publisher`.
- **Sensitive fields (ADR 0006):** `app/Support/Encryption/`. `SensitiveEncrypted` and `SensitiveEncryptedArray` use `ALT_FIELD_ENCRYPTION_KEY`, which is separate from APP_KEY. `bin/init-local.sh` adds the key locally.
- **Dependencies added:** dompdf/dompdf 3.1.6 (LGPL-2.1) and openspout/openspout 5.15.4 (MIT). composer audit and Trivy are clean.

Database changes:
- **Central:** `audit_events` (with triggers), `idempotency_keys`, `file_objects` and `publications`. The users, cache and jobs migrations moved to `central/`.
- **Tenant (run per school by Prompt 05):** `audit_events`, `idempotency_keys` and `file_objects`.
- **MySQL:** runs with `--log-bin-trust-function-creators=ON` (compose.yaml) so the app user can create the triggers.

Tests:
- **Command:** `make test`, which ran hook tests, Gitleaks, Pint, PHPStan, Pest with coverage, the isolation group and Playwright.
- **Pest:** 367 passed, 2455 assertions. That covers the Prompt 04 acceptance tests (8 files), 6 new arch test files, 3 new unit test files and 1 feature test file, plus all earlier suites.
- **Coverage:** `app/Support` 90.4% of 867 statements (minimum 60%).
- **Playwright:** 10/10.
- **`make scan`:** clean.
- **Evidence:** `test-output/` (MANIFEST.md, make-test.log, make-scan.log, junit, coverage summary).
- **Isolation:** 1 todo (the Prompt 03 placeholder). Isolation tests start in Prompt 05, per Prompt 04 §11.

Acceptance criteria (`ACCEPTANCE_CHECKLIST.md`):
- AC1 PASS: ADR 0004 is approved by chief-architect.
- AC2 PASS
- AC3 PASS for central files and the no-binary rule. The school-file download path is partial until Prompt 05.
- AC4 PASS
- AC5 PASS
- AC6 PASS, including the manual check with `APP_DEBUG=false`.
- AC7 PASS
- AC8 PASS

Reviews:
- **Architecture (chief-architect):** APPROVED WITH CONDITIONS; none blocking. Conditions are carried as P04-F1 to F7 and F13.
- **Code (code-reviewer):** the first pass asked for changes, with blocking findings B1–B4. All four were fixed and re-verified. R1 is closed by AfroLandTech decision D4-1, so the verdict is APPROVED.
- **Security (security-engineer):** Pass after re-verification. The blocking finding S-1 is fixed, and residual R-1 is fixed with a test.
- **Reports:** `docs/reviews/prompt-04-*-review.md`

External gates honoured:
- **EV-01:** audit retention is null, so nothing is ever deleted.
- **EV-11:** no price, fee or rate exists in config, and a test checks this.
- **EV-26:** no key holders are named.
- **D-59:** above-school exports are refused until Prompt 34.

ADRs written: 0004-module-structure, 0005-audit-idempotency-money, 0006-files-encryption-logging, 0007-exports-publication-errors. All four are implementation recommendations, accepted by chief-architect.

Deviations / open issues / questions for AfroLandTech:
- The ADRs are numbered 0004–0007, not 0003–0006, because 0003 already exists. chief-architect accepted this.
- MySQL `log_bin_trust_function_creators` is ON. Production needs the same setting plus a split of the database users (P04-F4, a gate at Prompt 39).
- A database-privilege control on the audit tables is not feasible while the app user holds database-level grants. Triggers protect against UPDATE and DELETE instead (ADR 0005 A4).
- **Known gaps, recorded:**
  - Exception messages and SQL bindings are not redacted in logs (P04-F10, Prompt 38).
  - A takeover of a long-running idempotent request can run its work twice (P04-F8).
  - Downloads do not check the permissions key yet (Prompt 07).
- **Q-096** was answered in the session: keep personal values in audit snapshots (D4-1). AfroLandTech confirms the record when approving the PR.
- One probe row (`probe.test`) remains in the local development `audit_events` table by design.
- **Action for developers:** run `make up` once, so MySQL is recreated with the new flag, and `make init`, which adds the field key.

Next prompt readiness: Yes. Prompt 05 can build on `CurrentTenant`, the `tenant` connection, the tenant migrations and the FileStore tenant prefix. Follow-ups P04-F3 and P04-F6 belong to it.
