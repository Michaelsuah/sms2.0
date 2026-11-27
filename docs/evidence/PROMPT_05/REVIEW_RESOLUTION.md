# Prompt 05 — review resolution

Reviews:
- `docs/reviews/prompt-05-architecture-review.md` (chief-architect): Approve with conditions, 0 blocking.
- `docs/reviews/prompt-05-code-review.md` (code-reviewer): first review Request changes (2 blocking); re-review Approve, 0 blocking.
- `docs/reviews/prompt-05-security-review.md` (security-engineer): first review Fail (2 blocking); re-review Pass with non-blocking findings, 0 blocking.

| Finding | Severity | Resolution | Commit | Proof |
|---|---|---|---|---|
| Arch A-3 / C-1 | Condition | ADR 0008 row 4a: transitions are provisional, owned by Prompt 13; Q-097 | 1083516 | ADR 0008 |
| Arch C-2 | Condition | ADR row 11a: ForEachTenant never copies school data centrally or across schools; P05-F10 | 1083516 | ADR 0008 |
| Arch C-3 | Condition | ADR row 14a: read-only support access before the permission is defined; P05-F9 | 1083516 | ADR 0008 |
| Arch C-4 / Code C-9 | Nit | Docblock and module doc corrected | 1083516 | — |
| Arch Q2 | Question | Q-098 | 1083516 | open-questions.md |
| Code C-1 | Blocking | Per-school migrate lock; `migrating` schools resumed and returned to ready | 1083516 | OperationsTest "code review C-1" |
| Code C-2 / Sec S-2 | Blocking | Per-call capability held only by the gateway and reader; READ ONLY session; reader allow-list; no public bypass; nesting refused | 1083516 | CrossTenantServiceIsolationTest |
| Code C-3 | Non-blocking | ResolveTenant before SubstituteBindings; persistent for Livewire | 1083516 | RequestIsolationTest (bound model, priority) |
| Code C-4 | Non-blocking | Arch test: every tenant-aware job keeps WithTenantContext | 1083516 | tests/Arch/TenantAwareJobsTest.php |
| Code C-5 | Non-blocking | Job `$timeout = 80`, `failed()` alert; Looping and real-worker tests | 1083516 | OperationsTest C-5, QueueIsolationTest |
| Code C-6 | Non-blocking | Cross-tenant read refused inside an open school transaction | 1083516 | CrossTenantServiceIsolationTest |
| Code C-7 / Sec S-7 | Non-blocking | Same-school run applies the purpose gate; activate refuses re-activation | 1083516 | QueueIsolationTest |
| Code C-8 | Non-blocking | Redact before truncate | 1083516 | — |
| Code C-10 / Sec S-9 | Non-blocking (latent) | Executed query rebuilt from validated wheres, limit and offset; the caller's builder is only a probe; operators allow-listed | after 1083516 (this commit) | CrossTenantServiceIsolationTest "code review C-10", "raw operator" |
| Code C-11 | Nit | Platform end entry written first; `support.school_log_unavailable` if the school log cannot be written | this commit | OperationsTest support tests |
| Sec S-1 | Blocking | CREATE/ALTER USER without events or query log; sanitized rethrow without previous | 1083516 | Ac1 "security review S-1" |
| Sec S-3 | Non-blocking | Runbook warning; Q-099 answered by decision D5-2 (queue/CLI only), enforced in `TenantProvisioner` | 1083516, D5-2 commit | runbook; OperationsTest "decision D5-2" |
| Sec S-4 | Non-blocking | Arch test: only the resolver sets the context (regex-based; hardening noted) | 1083516 | ModuleDatabaseConnectionTest |
| Sec S-5 | Non-blocking | Activation before audit; expired session recorded in the school log; end checks the active context | 1083516 | OperationsTest S-5 |
| Sec S-6 | Non-blocking | Guard fails closed outside local/testing/development/staging; record reuse is for Prompt 43 | 1083516 | OperationsTest S-6 |
| Sec S-8 | Non-blocking | Same-ID request test; real database-queue worker test | 1083516 | RequestIsolationTest, QueueIsolationTest |

Carried follow-ups: P05-F1 to P05-F12 in `docs/decisions/2026-11-27-prompt-05-decisions.md`, plus S-4 arch-test hardening (Prompt 38) and the S-5 support-permission test (Prompt 07).
