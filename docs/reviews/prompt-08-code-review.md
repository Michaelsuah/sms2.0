# Prompt 08 code review: central feature catalog and activation framework

- Reviewer: code-reviewer (independent; did not author the change)
- Branch: `prompt/08-feature-activation`, diff `main...HEAD` (bbc7933 feat, f235747 test)
- Requirements: FEA-01 to FEA-06, AUZ-02/AUZ-03 (feature-aware policy and route checks), TEN-06 (per-tenant cache keys)
- Architecture: §8.7, §8.7.1 to §8.7.4 (Table 12), §29.A, §29.B, §21.1, §12.6, §33.2, §33.6; D-04, D-49, D-66
- Decisions taken as given (not re-litigated): D8-1, D8-2, D8-3, D8-4
- Date: 2026-12-01

## Gates run (test stack, `compose.yaml` + `compose.test.yaml`)

| Gate | Result |
|---|---|
| `php artisan test tests/Acceptance/Prompt08 tests/Feature/FeatureManagement tests/Unit/FeatureManagement tests/Arch tests/Acceptance/Prompt07` | 193 passed (3702 assertions) |
| `php artisan test --group=isolation` | 78 passed (231 assertions) |
| PHPStan (`phpstan.neon`) | No errors |
| Placeholder scan of `app/ routes/ resources/ database/` in the diff (TODO/FIXME/NotImplemented/dd/dump) | none |

I did not run the full `make test` (coverage gate, Playwright) or `make scan`.

## Checklist

- [x] Requirement IDs and § cited in code and tests
- [x] No TODO/FIXME/stub in delivered paths. The interim `LogFeatureNoticeChannel` is labelled as interim in code and in ADR 0011 (P08-F1). It is not presented as a delivered notification.
- [x] Authorization on the server: services call `PlatformAuthority::require()`. Livewire screens re-authorize on hydrate (AuthorizesComponent + FeatureGatedComponent). Schools cannot self-activate.
- [x] Tenant scoping: state, override and history rows are keyed by tenant_id. Cache and preview keys use `t:{tenant_id}:`. Jobs are TenantAware. There is an A-vs-B isolation test for state, cache, preview, job, request and route.
- [x] No money or binary data. Feature and plan keys are permanent strings.
- [~] Tests assert the acceptance criteria. Gaps on the schedule state machine (see S7).
- [x] Migration is safe: central only, append-only triggers on the history table, restrictOnDelete FKs.
- [x] No secrets or debug calls.
- [ ] Docs: ADR 0011 and the Prompt 08 decisions file are untracked. The register still lists the stub. No CHANGELOG entry. The skill was not updated (S8).

## Blocking

### B1. A scheduled deactivation is silently lost when the feature has a scheduled activation, and both schedules share one reason/actor (§8.7.2, §8.7.4, D-66)

- `app/Modules/FeatureManagement/Activation/ActivationService.php:146-160` and `:402-411`. `deactivate()` with a future `$at` skips the current-state check. The comment at `:406-407` says scheduling a deactivation of a feature that is itself scheduled for activation "is allowed; it applies only if the feature is active by then".
- `:474-491` `applyActivation()` unconditionally nulls `deactivate_at`, `deactivate_to`, `scheduled_resolutions`, `scheduled_reason` and `scheduled_by`.
- `:452-468` `schedule()` and `:150-156` write the same `scheduled_reason` and `scheduled_by` columns (migration `:95-100`): there is one reason/actor slot for two different schedules.

**Failure scenario (trial window):**
1. The admin schedules activation of `library` for 2027-01-06 (row → Scheduled, `scheduled_reason` = "Term start").
2. The admin then schedules deactivation for 2027-04-01. This is accepted, and a `scheduled` history row and platform audit event are written. `scheduled_reason` and `scheduled_by` are overwritten.
3. On 2027-01-06 `applyDueSchedules()` activates. The history reason is the deactivation's reason ("End of trial"), and `applyActivation()` wipes `deactivate_at`.
4. On 2027-04-01 nothing happens. No `schedule_cancelled` or `blocked` row is written. The library stays Active and entitled with no record of why.

The reverse also fails. If a Read-only row has a deactivation to Inactive scheduled at T2 and an activation is scheduled at T1 < T2, the deactivation is dropped and its reason/actor are replaced. The history and audit trail promise a change that never happens, which goes against "every change is audited" (Prompt 08 §10) and "nothing is silently dropped" (`ActivationService.php:127`).

**Smallest fix (either):**
- (a) Refuse a second schedule while the other kind is pending (`FeatureChangeRefused`: "cancel the scheduled activation first"), and remove the misleading comment.
- (b) Keep separate columns (`activation_reason`/`activation_by` and `deactivation_reason`/`deactivation_by`). In `applyActivation()`, clear the deactivation fields only when they are not in the future.

Add a time-travel test for both orders.

## Should-fix

### S1. `applyDueSchedules()` acts on rows read before the lock and never re-checks them under the lock (§8.7.2)

`ActivationService.php:284-307` and `:310-330`. The due rows are selected first, without a lock. `applyActivation()` and the deactivation clear then lock the row, but neither checks that `activate_at`/`deactivate_at` is still set and still due.

- **Scenario 1 (cancel race):** the scheduler loads 40 due rows. While it is still working through them, an admin calls `cancelSchedule()` for row 30, which writes a `schedule_cancelled` history row. The loop still activates row 30 (or queues its deactivation), so a cancelled change is applied.
- **Scenario 2 (manual run):** `artisan features:apply-schedules` is run by hand while the scheduled run is in progress. `withoutOverlapping()` covers only the scheduler. Both runs read the row. The second run's `applyActivation()` throws "already active", which the catch at `:295-306` records as a spurious `blocked` history row ("Scheduled activation refused: The feature is already active"). For deactivations, `ApplyDeactivation` is queued twice. The comment at `:321` ("never queues it twice") is true only for sequential runs.

**Fix:** inside each `locked()` closure, return/skip when `activate_at === null || activate_at > $now` (and the same for `deactivate_at`). Queue only when the closure reports it actually cleared a due schedule.

### S2. The cache can be re-populated with a stale snapshot after invalidation (§8.7.3 "cached per tenant and invalidated on change", FEA-03)

`Runtime/RuntimeFeatureGate.php:326-335` and `:337-350` compute from the DB and then `put()`. `ActivationService.php:505-521` commits and then calls `forgetTenant()`.

**Interleaving:**
1. Request R (school A) misses the cache and reads `tenant_feature_states` (library = Active).
2. The admin's deactivation commits, then forgets A's key.
3. R `put()`s its Active snapshot.

For up to `TTL_SECONDS = 600` every request and job of school A sees library as Active and can write, even though the history says Inactive or Read-only. A busy school makes this window realistic.

**Fix:** use a per-tenant generation counter in the key (`t:{id}:features:{stamp}:{gen}`). The reader reads the generation before it reads the DB, and the writer INCRs the generation after commit, so a stale put lands on an orphaned key. (Alternatively, compare `max(version)` before put.)

### S3. A tenant status change does not invalidate the feature cache (D-49, §9.10, §8.7.3)

`app/Modules/Tenancy/Actions/ChangeTenantStatus.php:32-56` never calls `FeatureStateCache::forgetTenant()` or `bumpCatalog()`, and nothing listens for the change. The resolver's tenant ceiling (`FeatureStateResolver.php:108-115`) is baked into the cached snapshot.

**Scenario:** a school is suspended. `ResolutionPurpose::Support` and `SubscriptionOnly` still resolve Suspended tenants (`ResolutionPurpose.php:37`), and for up to 10 minutes the cached snapshot says base modules are Active rather than Read-only, so writes pass the feature gate. In the other direction, a reinstated school stays Read-only for up to 10 minutes.

The test that covers suspension (`tests/Feature/FeatureManagement/ActivationRulesTest.php:127-138`) hides this: it uses `forceFill(['status' => Suspended])` and then `Features::changed()`, which flushes the cache manually.

**Fix:** forget the tenant's feature cache after commit in `ChangeTenantStatus`, or have the status change dispatch an event that Feature Management listens to. Change the test to call `ChangeTenantStatus` without the manual flush.

### S4. `ApplyDeactivation` cancels pending items non-atomically, with no failure record and no state re-check (§8.7.4, D8-1)

`Activation/ApplyDeactivation.php:95-106` and `:123`, `$tries = 1`, and there is no `failed()` handler.

- If `provider->cancel()` throws on the second of three items, the first item is already cancelled in the school, the job fails, and no `blocked`/history row is written. The admin saw "Deactivation submitted" (`SchoolFeatures.php:127`), and the platform history shows nothing.
- Duplicate dispatch is possible. A double submit passes `assertCurrentStateAllows`, because the state is still Active while the job is queued, and S1 scenario 2 can also queue twice. The second job then re-reads pending items, and the items cancelled by the first job are reported as `completed` in the outcome. `recordDeactivation()` returns null, but cancellations run before that check.
- The job does not check that the stored state still ranks above the target before it cancels anything.

**Fix:**
- Before cancelling, check the current stored state and return early if it is already at or below the target.
- Run the cancellations in a tenant DB transaction where the provider allows it.
- Add `failed(Throwable)` that calls `recordBlocked()` with the partial outcome.

### S5. The gate without a school ignores the release status of dependencies and parents (§8.7.3 condition 1, §21.1; D8-3 scope question)

`Runtime/RuntimeFeatureGate.php:307-313` checks only `released($feature)`. The resolver's rule that "a feature can never be more usable than what it relies on" (`FeatureStateResolver.php:26-27`) does not apply on this path. `tests/Acceptance/Prompt08/Ac2RuntimeEvaluationTest.php:148-149` asserts that `governance.district_reporting` is allowed while its dependency `governance.school_reporting` (and transitively `governance.assignments`) is still in development.

**Scenario:** AfroLandTech releases District Reporting for a pilot. Governance users can then use it although School Reporting, which feeds it, is unreleased.

If D8-3 ("release status only") was meant to include the dependency chain, the code is wrong. If it was not, record that explicitly in the decisions file. I am not re-litigating D8-3, only asking that its scope be pinned down: an entry in `docs/decisions/open-questions.md` or a one-line clarification.

### S6. Catalog-level changes silently degrade schools with no preview, history or notice (§8.7.2 dependency blocking, §8.7.4 safeguards, §12.6)

`Activation/CatalogAdministration.php:31-73`. `addDependency('library', 'X')` takes effect at runtime for every school where X is not Active. `setReleaseStatus(..., InDevelopment|Retired)` immediately makes the module Inactive for every school.

Neither path shows an impact preview, checks for pending items, writes a per-school history row or sends a notice to the affected schools. By contrast, a per-school deactivation of the same module requires all of these.

**Fix:** at minimum, refuse `addDependency` when some school has the dependent Active and the requirement not Active, listing those schools (the same rule as `assertActivatable`). Treat pulling release status from a released module as a bulk deactivation, or record this as an open question for AfroLandTech.

### S7. Test gaps on the state machine (Prompt 08 §12 "Scheduled activation fires at its time")

There are no tests for:
- B1 (activation and deactivation both scheduled, in either order)
- S1 (a due row cancelled between select and lock; a second run in the same minute producing no `blocked` row)
- the scheduled-deactivation fallback that carries new pending items into Read-only (`ApplyDeactivation.php:81-85`; the "Read-only instead of Inactive" reason at `:122` is never asserted)
- `deactivateMany()` to Inactive refusing a school that has pending items
- S3 through `ChangeTenantStatus`

The existing tests are not vacuous: they assert row counts, states, history rows and HTTP statuses. But these risky paths are uncovered.

### S8. Documentation and records required by Prompt 08 §17 are incomplete

- `docs/adr/0011-feature-activation.md` and `docs/decisions/2026-12-01-prompt-08-decisions.md` are untracked (`git status`). Code comments reference them (ADR 0011 §2/§4/§6, D8-1 to D8-4), and they are the only place the interim notice channel is disclosed.
- `planning/IMPLEMENTATION_PROMPT_EXECUTION_REGISTER.md:80` still lists `FailClosedFeatureGate` as the active stub "wired in 08". It should be marked replaced.
- `CHANGELOG.md` has no Prompt 08 entry.
- `.claude/skills/laravel-module-development` does not mention the real `feature:<key>,<mode>` middleware, `FeatureGatedComponent::requireWritable()` or `FeatureAwareJob`.
- `docs/modules/feature-management.md` contains only the generated catalog table, with no prose on states, schedules, cache or interim notices.
- `docs/evidence/PROMPT_08/` does not exist yet. That is consistent with the register's "In progress", but the prompt must not be marked Passed until it does.

## Nits

- N1. `ActivationService.php:47` and `:503-531`: `$pendingNotices` is instance state. If a `locked()` closure throws after `history(notify: true)` (for example, `$row->save()` fails), the rolled-back history ID stays queued. The next `locked()` call on the same scoped instance (such as the next school in `activateMany`) dispatches `SendFeatureNotice` for it with the wrong tenant. That job then fails three times; it is tenant-scoped, so nothing leaks. Reset the array in a `finally`, or use `DB::afterCommit`.
- N2. `ActivationService.php:322-326` clears only `deactivate_at`, and `:296-301` clears only `activate_at`. The stale `deactivate_to`, `scheduled_resolutions`, `scheduled_reason` and `scheduled_by` stay on the row, and the school screen shows `deactivate_to` (`SchoolFeatures.php:183`).
- N3. `EntitlementService.php:83-107` (`setPlanActive`, `assignPlan`) and `:60` (`setPlanFeatures`) and `:140-150` (`revokeOverride`) do not enforce the 5-character reason that every other change requires. `override()`/`revokeOverride()` writes (override row, history, audit) are not in one transaction.
- N4. `Notices/SendFeatureNotice.php:26` with `$tries = 3`: if `channel->send()` succeeds and the history insert fails, the retry re-sends. Once the real channel arrives (Prompt 18), add an idempotency key on `historyId`.
- N5. `Livewire/SchoolFeatures.php:184` calls `$resolver->reasons()` per non-active feature, and each call re-runs `context()` (3 queries), giving about 250 queries per render with the 81-entry catalog. Compute the context once.
- N6. `ActivationService.php:138-141` checks the preview's feature key but not its target. A Read-only preview can confirm an Inactive change. The resolutions are re-validated against the target, so this is not exploitable, but compare the target for clarity.
- N7. `Preview/ImpactAnalyzer.php:303-308` counts holders of the permission regardless of account status or role end date, which over-counts "affected users". Label it as an upper bound or filter active users.
- N8. `FeatureStateResolver.php:168`: a platform service (P) is Active when released, ignoring its own P dependencies (`platform.features` is pilot while `platform.tenancy` is in development). The class docblock documents this; ADR 0011 should say it explicitly.
- N9. The write check in Livewire is opt-in (`requireWritable()`). Persistent `RequirePermission` replays the page's GET method on `/livewire/update`, so it always checks "view". This is fine because policies check `featureAllows('write')`, but the module skill should state that every mutating action must call `requireWritable()` or a policy.

## Architecture compliance (§33.2 foundations touched)

- Database-per-school: PASS. Only §9.2 registry/metadata is central. Previews and history hold counts, short labels and opaque refs (D8-1).
- Authorization on the server, including feature state: PASS, subject to S2, S3 and S5.
- Deactivation never deletes data: PASS. AC3 asserts row counts before and after, and cancellation is a status change.
- No invented prices or terms: PASS. Plans carry entitlements only, no prices.
- Base set (D-49) is not deactivatable: PASS.
- Foundations are not catalog entries (§29.A.6): PASS.

## Verdict

**CHANGES REQUESTED.** There is one blocking item (B1): the schedule state machine silently drops an audited scheduled deactivation and mixes the reasons and actors of two schedules. Fix B1 with a test before merge.

S1 to S4 are correctness issues in locking and caching that should be fixed in this prompt. S5 and S6 need either a fix or a recorded AfroLandTech answer. S7 and S8 are needed before the prompt can be marked Passed.

Prompt 08 is a critical component (authorization). After the fixes it also needs the security-engineer review (governance rule 9).

## Re-verification (e7358eb)

Scope: `git diff f235747..e7358eb` (c72ce9e, e7358eb). HEAD was e7358eb and the working tree was clean apart from untracked files.

**Gates.**
- I ran `tests/Acceptance/Prompt08`, `tests/Feature/FeatureManagement`, `tests/Unit/FeatureManagement`, `tests/Arch`, `tests/Acceptance/Prompt07` and `tests/Authorization`: **240 passed (5994 assertions)**.
- The `--group=isolation` run had **80 passed (235 assertions)**.
- PHPStan reported **no errors**.

I ran these in an isolated compose project (`-p sms20-review`). Two earlier runs on the shared `sms20-test` project failed with PDO connection errors. Another agent was running the same stack at the same time and its `down` removed the MySQL container. The code was not the cause.

| Finding | Status | Evidence |
|---|---|---|
| B1 one schedule slot for two schedules; scheduled deactivation silently dropped | **Resolved** | `assertNoPendingSchedule()` is called in `schedule()` and in the scheduled `deactivate()` path. `assertCurrentStateAllows()` now also applies to scheduled deactivations, so a Scheduled row is refused. `applyActivation()` refuses while a deactivation is scheduled. The misleading comment is gone. Test: `ReviewFixesTest` "B1 …", which covers both orders and asserts the reason. See residual R1. |
| S1 due schedules not re-checked under the lock | **Resolved** | Both loops re-check `activate_at`/`deactivate_at` against `$now` inside `locked()`. A deactivation is queued only by the run that claimed it, and all schedule fields are cleared. Test: "S1 … running twice applies once". |
| S2 stale snapshot re-cached after invalidation | **Resolved** | The key now includes a per-school generation. The key is taken before the snapshot is computed. `forgetTenant()` writes a new generation, so a late `put()` lands on an orphaned key. Test: "S2 …". |
| S3 tenant status does not invalidate the cache | **Resolved** | `Tenant::updated` listener (status, plan_ref) calls `forgetTenant` in `afterCommit`. Test "S3 …" goes through `ChangeTenantStatus` with no manual flush. Caveat: query-builder `Tenant::query()->update()` bypasses model events. No such call exists in `app/` today. |
| S4 ApplyDeactivation partial or duplicate runs | **Resolved** (accepted residual) | Returns early when the stored state is already at or below the target. A failing cancellation writes a `blocked` row listing what was already cancelled, then rethrows. Test: "S4 …". Residual, acceptable with `tries=1`: the state check is not under a lock, so two jobs running at the same moment on two workers could both cancel. |
| S5 the no-school gate ignores requirements | **Resolved** | `releasedWithRequirements()` checks transitively. P services also combine their P requirements in the resolver. The Ac2 assertion was strengthened (district reporting refused until its chain is released). |
| S6 catalog and entitlement changes cut off schools silently | **Resolved** | `UsageGuard` refuses: a release rollback of a C entry while it is used; any rollback of a released B entry; a withhold; removing a feature from a plan; deactivating a plan; reassigning a plan; and `addDependency` where a using school lacks the requirement. Test: `ActivationRulesTest` "C-2 …". See residual R2. |
| S7 test gaps | **Resolved** | Tests now cover B1, S1, S2, S3, S4, the scheduled fallback carrying new items into Read-only, bulk to Inactive with pending items, and N6. |
| S8 docs and records | **Partly resolved** | ADR 0011, the Prompt 08 decisions file, the CHANGELOG entry, the skill (`feature:<key>,read\|write`, `requireWritable()`, `FeatureAwareJob`) and prose in `docs/modules/feature-management.md` are now committed. **Open:** `planning/IMPLEMENTATION_PROMPT_EXECUTION_REGISTER.md:80` still lists `FailClosedFeatureGate` as the active stub "wired in 08"; `docs/evidence/PROMPT_08/` does not exist yet. |
| N1 pending-notice list left over after an exception | **Resolved** | `locked()` resets the list first. |
| N3 reason checks missing | **Resolved** | `requireReason()` is now used in every EntitlementService mutation. |
| N6 preview target not compared | **Resolved** | The target is stored in the preview and compared in `deactivate()` and `deactivateMany()`. |
| N2, N4, N5, N7, N8, N9 | **Partly resolved; rest accepted as non-blocking** | N2: the scheduled paths now clear all schedule fields. N8: Feature Management's dependency on `platform.tenancy` was removed, and P→P requirements are combined. N9: `SchoolModules` actions call `requireWritable()`, and the skill documents it. N4, N5 and N7 remain open as nits. |

### New or residual items

- **R1 (should-fix, not blocking). An immediate deactivation silently clears a pending scheduled deactivation.**
  - The non-scheduled path of `ActivationService::deactivate()` (and `deactivateMany()`) does not call `assertNoPendingSchedule()`. `recordDeactivation()` (`ActivationService.php:236-256`) nulls `deactivate_at`, `deactivate_to` and `scheduled_*`.
  - Scenario: library is Active with Inactive scheduled for Apr 1. The admin moves it to Read-only now. The Apr 1 schedule disappears without a `schedule_cancelled` row.
  - This is less serious than B1 because an explicit administrator change to the same feature is recorded. Fix: refuse while a schedule is pending, as `applyActivation()` now does, and add a test.
- **R2 (nit). Taking back the release of a platform (P) service is not guarded.**
  - Example: retiring `platform.sms` switches off the C module `sms` for every school that uses it, because C entries combine their P requirements.
  - `UsageGuard` checks only the feature's own states. Extend `refuseIfUsed` to C dependents of a P service, or record this as an AfroLandTech decision.
- **R3 (nit, rule 50). The Prompt 08 acceptance test changed without a decision record.**
  - `tests/Acceptance/Prompt08/Ac2RuntimeEvaluationTest.php` now inserts the withhold override directly, because the service refuses it under C-2. The assertion that a withhold wins over the plan is unchanged, so nothing was weakened.
  - However, `.claude/rules/50-testing.md` requires a recorded decision for acceptance-test edits. Add an N8-x entry to `docs/decisions/2026-12-01-prompt-08-decisions.md`.
- **R4 (nit). An unrelated file was committed on the Prompt 08 branch.**
  - c72ce9e adds `docs/evidence/PROMPT_16/requirement-verification.md`. Move it to the Prompt 16 branch, or state why it belongs here.

### Re-verification verdict

**APPROVED for merge from the code-review side, with conditions.** B1 and S1 to S7 are resolved, with tests that assert the fixed behaviour. No blocking items remain.

Before Prompt 08 is marked **Passed**:
- Close R1 (or record a decision to accept it).
- Update the register's stub row (S8).
- Store `docs/evidence/PROMPT_08/`.
- Record R3.

The security-engineer and chief-architect re-reviews of e7358eb are still required (governance rule 9).
