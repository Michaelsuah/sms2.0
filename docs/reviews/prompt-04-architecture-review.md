# Prompt 04 — Architecture review (chief-architect)

- **Branch / commit:** `prompt/04-application-foundation` @ `0bc1e92` (diff against `main`)
- **Date:** 26 November 2026
- **Reviewer:** chief-architect
- **Authority:** `docs/architecture/AfroLandTech_SMS_2.0_Requirements_Architecture_v1.4.docx` (read through the text extract and `planning/architecture-review/ARCHITECTURE_REFERENCE.md`); `docs/database/data-ownership.md`
- **Requirements in scope:** TEN-01 (central part), TEN-05 (path part), AUD-01, IR-03, FIN-03 (currency fields), SEC-01, SEC-08, SEC-09, SEC-10, PUB-05, PUB-08 (arch rule), RPT-13, PLT-04 (config split)
- **Tests run (test stack, Docker):** `php artisan test tests/Acceptance/Prompt04 tests/Arch tests/Unit/Support`. Result: **173 passed, 1579 assertions, 0 skipped**. This was run after ADR 0004 was set to Accepted, so it includes the AC1 approval test.

## Verdict: APPROVED WITH CONDITIONS

ADR 0004 is **approved** and set to `Status: Accepted` with the approval line (AC1). I reviewed ADRs 0005, 0006 and 0007 and **approve them**. This review is their approval record (see finding 2). None of the findings below blocks Prompt 04. The conditions are things later prompts must do, or completion steps that Prompt 04 must finish before it is marked Passed.

## §33.2 foundations check

| Foundation (§33.2) | Result | Notes |
|---|---|---|
| Database-per-school; no school-operational table in central DB (§9.2, §9.2.1, D-11) | PASS | The four central tables are platform records. The school copies of `audit_events`, `idempotency_keys` and `file_objects` are in `database/migrations/tenant/`. Placement is decided by the model class (`CentralModel`/`TenantModel`), and `setConnection()` is pinned |
| Learner IDs central only | n/a | Not touched |
| Permanent string codes/IDs | PASS | ULID string keys; `TenantKey` is a permanent string, and `central` is reserved |
| Append-only audit, immutable records | PASS | Enforced at three layers: model, builder and triggers (ADR 0005 A3). The limits of the privilege layer are recorded honestly (A4) |
| Three grade sheets | n/a | |
| Server-side authorization | PASS (partial, declared) | The signed download is bound to the user and the school. The permission-key check is openly deferred to Prompt 07 (ADR 0006 F5) |
| Four authorization domains (§16.3) | PASS | `AuditDomain` has exactly the four domains |
| Subscription billing separate from school finance (D-71) | PASS | Not touched. `config/alt.php` holds no prices, fees or rates |
| No live media via PHP/MySQL (D-54) | n/a | |
| No binary files in MySQL (§10.11.4) | PASS | Arch test plus a live-schema test. The allow-list is empty |
| Governance from snapshots, 1–4 suppression (D-58, D-59) | PASS (interim) | Exports above school level are refused until a suppressing filter exists (ADR 0007 R4). See finding 4 |
| Deactivation never deletes | n/a | |
| No invented prices, agreements or legal answers; EV gates honoured | PASS | Audit retention is `null` with gate EV-01 (§9.10.4 Category 2, §9.10.6 row 1). No rate values. The SMS segment sizes 160/70 come from §12.4. The threshold of 5 ("suppress 1–4") comes from D-59 |

## Specific questions

**ADR numbering (0004–0007 instead of 0003–0006).** Acceptable. ADR 0003 belongs to Prompt 03, and ADR numbers are permanent identifiers, so renumbering would be the wrong fix. ADR 0004 records the deviation, and nothing else depends on the number. The prompt register and final report must use 0004–0007.

**ADR 0004.** Compliant with §9.1, §9.2, §9.2.1 and §24 (maintainability). All of the following are implementation choices: the modular monolith (fits D-05), explicit provider registration from `config('alt.modules')`, pinned base models, the `central` default fixed in config, the `tenant` connection with `database => null`, the separate central and tenant migration folders, and `CurrentTenant` bound to `NoResolvedTenant` (fail closed). None of them is a product decision. `config/alt.php` contains only platform-standard and technical values, which matches the §22/§22.1 split.

**ADR 0005.** Audit placement matches §18.1/§18.2 (separate platform and school trails) and §9.2 (school events stay in the school DB). Idempotency uses the school table whenever a school is resolved, so school response bodies never land in the central DB. That is correct under §9.2. Money: bcmath is an implementation choice. `original_*`/`rate_*`/`operating_*` columns and the "never re-converted" immutability match §10.6.2. One-direction dated rates with `entered_by` and a note match §10.6.2. No rate value exists anywhere, which is consistent with §28.

**ADR 0006.** File metadata only, with bytes on a private disk (§10.11.4). Laravel's `serve` route is disabled. The links last 5 minutes and are bound to the user and the school (§18.3, §18.7). The sensitive-field key is separate from `APP_KEY`, the encrypter refuses to run without one or with one equal to `APP_KEY`, and no key is committed (§18.5 encryption and key management). Key custody is EV-26 and is not invented.

**ADR 0007.** The publication store is central, holds approved payloads with the approver and approval time, and can be unpublished. Public controllers are restricted to `PublicationReader` (§15.10, §9.2.1 Table 15). There is one export path with mandatory filters and every export is audited as a sensitive read (§17.4, §18.5). Exports above school level fail closed (D-59). problem+json shows no internals, even in debug mode (§18.5). The reference number appears on the 500 page (§30.3).

**`--log-bin-trust-function-creators=ON` (compose.yaml).** Accepted as an implementation recommendation. It is needed because binary logging (§19 PITR) is on and the app user has no SUPER privilege. MySQL 8.4 logs in ROW format, so the determinism risk this flag normally guards against does not affect PITR. It does mean that any user holding TRIGGER/CREATE ROUTINE can create triggers, so the production hardening in finding 6 is mandatory, not optional.

## Findings

1. **Non-blocking: completion evidence and documents are not finished.** `docs/evidence/PROMPT_04/` does not exist. `docs/modules/foundations.md` is untracked, and the `CHANGELOG.md` and `docs/database/data-ownership.md` changes are uncommitted. Prompt 04 §17 and governance rule 6 require these before the register can say Passed. Commit them and store the evidence, including this test run and the manual `APP_DEBUG=false` check (Prompt 04 §13).
2. **Non-blocking: ADRs 0005–0007 were marked "Accepted" before any approval was recorded.** Only chief-architect approves ADRs. This review approves all three as written. The lead engineer should add `- Approved by: chief-architect, 26 November 2026 (review: docs/reviews/prompt-04-architecture-review.md)` to each one so the record lives in the ADR itself. I am only authorised to edit ADR 0004 in this task.
3. **Non-blocking (condition on Prompt 23): rounding per currency per school.** §10.6.2 and FIN-03 say each school configures "rounding and decimal precision per currency". Today precision can be set per school (`Currency::of($code, $scale)`), but rounding is a single platform default (`alt.money.rounding = half_up`), with per-call `RoundingMode` overrides. That default is acceptable as a technical fallback (IMPL-REC). Prompt 23 must store a rounding mode per school and per currency and pass it in, so the platform default never silently decides a school's rounding. The default scale of 2 for LRD and USD follows ISO 4217 minor units. It is a technical default, not an invented commercial value.
4. **Non-blocking (condition on Prompts 30–34): the above-school export flag is set by the caller.** `ReportContext::$aboveSchoolLevel` defaults to `false`. A governance export that forgets the flag would skip the D-59 gate. No governance export exists yet, so nothing leaks today. Before the first governance or consolidated export, the level must come from the actor's authorization domain or scope (D-58, §16.3), not from a caller argument. Alternatively, make the flag a required argument with no default. Prompt 34 must also run the same shared suppression step before statistics are published to `publications`, because D-59 covers public pages too (§17.3, §15.10).
5. **Non-blocking (condition on Prompt 05): the tenant connection uses the central credentials.** With `database => null`, the `tenant` connection logs in to MySQL as the same `alt_app` user and selects no database. Unqualified queries fail, which is fail closed and fine for Prompt 04. §18.1 still requires isolation "at the database connection/selection level". Prompt 05 must make sure that a resolved tenant connection cannot reach the central database or another school's database. Per-school credentials are the expected route, recorded in an ADR. Prompt 05 must also prove this with isolation tests for the three tenant tables. It must also cover §18.1's "logged in both schools' audit trails and the platform audit" for cross-tenant paths, because `AuditLogger::record()` currently writes one event to one store.
6. **Non-blocking (condition on Prompts 38/39): the trigger protection can be undone by DDL privileges.** The runtime user currently holds database-level `ALL`, so it can `DROP TRIGGER`, `TRUNCATE` or `DROP` and get around append-only. ADR 0005 A4 covers TRUNCATE and DROP but does not name `DROP TRIGGER`. Production must run a runtime user without TRIGGER, DROP, ALTER or CREATE ROUTINE, and a separate migration user. The production MySQL settings must include `log_bin_trust_function_creators` (ADR 0005 A5). Please add "DROP TRIGGER" to A4 when the ADR is next touched.
7. **Non-blocking (condition on Prompt 06): interim central `users` table.** The Laravel `users` table sits in the central DB, and `App\Models\User` is excused from the base-model arch rule. This is acceptable only while no school users exist. Prompt 06 must place school identities according to `docs/database/data-ownership.md` and §16.3, and remove the exception.
8. **Non-blocking (condition on Prompt 05 / TEN-05): central `failed_jobs` and `job_batches`.** These tables are on `central`, so failed school jobs leave their serialized payloads in the central DB. Laravel stores only model identifiers by default, which is not a §9.2 breach in itself. Prompt 05 (tenant-aware queues) must make sure school job payloads carry only the tenant key and record IDs, never personal or school-operational data, and must give `failed_jobs` a retention and prune policy.
9. **Non-blocking: keyed hashes and idempotency bodies depend on `APP_KEY`.** IP and user-agent HMACs, and the encryption of idempotency response bodies, use `APP_KEY`. This is consistent with §18.5, because these are not the sensitive fields that need the separate key. The consequence is that rotating `APP_KEY` breaks "same address" matching across the rotation and invalidates in-flight idempotency replays. Prompt 38 should record this in the rotation runbook.
10. **Non-blocking: stray files in the working tree.** Running the tests leaves `storage/framework/testing-p04-error-page.html` and `storage/framework/testing-p04-export.pdf` behind. Clean them up in the tests or add them to the ignore list. The untracked `docs/evidence/PROMPT_16/` folder on a Prompt 04 branch should be explained or removed. It must not be committed with Prompt 04.
11. **Non-blocking (cosmetic): wrong ADR number in a config comment.** In `config/alt.php`, the comment on `idempotency.ttl_hours` cites "ADR 0007 [REC]". It should cite ADR 0005 (I3).

## Decision register check

No confirmed decision (D-01…D-71) is changed or reinterpreted. Decisions involved: D-05 and D-11 (stack and host), D-59 (threshold placeholder and fail-closed export), D-58 (deferred), D-32, D-34 and D-35 (no prices or rates in config) and D-71 (not touched). All four ADRs are correctly labelled as implementation recommendations. **Nothing needs an AfroLandTech decision** from this review.
