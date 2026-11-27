# Prompt 05 — Code review

Reviewer: code-reviewer
Verdict: Request changes
Blocking findings: 2

- Scope: `git diff main...HEAD` on `prompt/05-multi-tenancy` at commit 11a33f1 (89 files).
- Date: 27 November 2026.
- Tests run by the reviewer (Docker test stack): Isolation, Acceptance Prompt05 and Prompt00, Feature Tenancy and Smoke, Arch: 190 passed and 1 failed. The failure was AC6, because the security review file did not exist yet.
- Recorded by Claude Code from the reviewer's report. The resolution of each finding is under "Resolution" at the end.

## What is good
- The `tenant` connection holds no credentials, and the tests prove it.
- Each school has its own MySQL user. GRANT underscores are escaped. The provisioner is a separate account. AC3 is proved with real grants and real "denied" queries.
- The `beforeExecuting` guard reads the context on every statement. Queue workers reset it on `Looping` and through scoped instances.
- The isolation suite uses really provisioned schools, not mocks.
- There are no placeholders. The Prompt 03 `todo` was replaced.
- The changed existing tests, Prompt 00 AC5 (D5-1) and the smoke test, are **not weakened**.

## Findings

| ID | Severity | Finding |
|---|---|---|
| C-1 | **Blocking** | A school can stay stuck in `migrating` after a crash. The status is restored only in a PHP `finally`, `tenants:migrate` selects only `ready` schools, and `$wasReady` is false on a retry, so the command is not resumable. Two overlapping runs are not locked against each other. |
| C-2 | **Blocking** | The rule that a cross-tenant service reads only its declared tables and columns is not enforced. The service's code runs with an ordinary read-write `tenant` connection to the target school, so it can query any table without going through `CrossTenantReader`. The reader's own guard also misses expressions inside where values, plus orders, havings and groups. |
| C-3 | Non-blocking | `ResolveTenant` runs after `SubstituteBindings`, so route model binding queries with no school resolved. Livewire `/update` requests do not re-run the middleware. |
| C-4 | Non-blocking | A tenant-aware job that overrides `middleware()` loses `WithTenantContext`. With sync dispatch it then runs in the caller's school. |
| C-5 | Non-blocking | The worker path (the `Looping` reset) is untested. `ProvisionTenantDatabase` has no `$timeout` and no `failed()`, so a job killed by its timeout raises no alert. |
| C-6 | Non-blocking | A cross-tenant read opened inside a transaction of the current school purges that connection and breaks the transaction. |
| C-7 | Non-blocking | When `run()` re-enters the same school, it ignores the new purpose's status gate. `activate()` on an already-active school overwrites the context. |
| C-8 | Non-blocking | The provisioning error message is truncated before the password is redacted. |
| C-9 | Non-blocking | Docblock reference to a non-existent `tests/Arch/CrossTenantGatewayTest.php`. `docs/modules/tenancy.md` describes Livewire handling that C-3 shows is not yet true. |

Decisions needed from AfroLandTech: none.

## Resolution

See `docs/evidence/PROMPT_05/REVIEW_RESOLUTION.md`.
