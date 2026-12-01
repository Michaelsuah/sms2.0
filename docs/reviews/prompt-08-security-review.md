# Prompt 08: independent security and privacy review (central feature catalog and activation framework)

- **Reviewer:** security-engineer (independent of the implementing agent)
- **Date:** 1 December 2026
- **Branch / range:** `prompt/08-feature-activation`, `git diff main...HEAD` (commits bbc7933, f235747). Line numbers refer to HEAD f235747 unless stated otherwise.
- **Working tree note:** while this review was running, uncommitted edits appeared in `ActivationService`, `ApplyDeactivation`, `EntitlementService`, `FeatureStateCache`, `RuntimeFeatureGate`, `FeatureStateResolver`, `BuildImpactPreview`, `ImpactPreview`, `FeatureCatalog` and the service provider. They answer code review B1, S1–S5 and N3/N6. Section 4 states, for each finding, whether those edits affect it. The edits have not been committed or tested as a whole, so they are not credited as closure.
- **Authority:** architecture v1.4 §8.7.1–§8.7.4, §9.2.1 (cross-school rule), §16, §18.5, §26.2, §33.1, §33.6 (extract `storage/app/private/arch.txt`). Prompt `planning/prompts/PROMPT_08_FEATURE_ACTIVATION.md` §10–§12. Accepted decisions D8-1, D8-3 and D8-4 (not re-litigated). Code review `docs/reviews/prompt-08-code-review.md`.
- **Requirement IDs:** FEA-01, FEA-02, FEA-03, FEA-04, FEA-05, FEA-06; AUZ-02 (feature-aware permission middleware); TEN-06 (tenant-prefixed cache keys).
- **Code changed by this review:** none. This report is the only file written.

## 1. Verdict

**APPROVE WITH CHANGES. There is no Blocking security finding.** No path was found that lets a school change its own feature state, reach another school's states, previews or requests, or escalate past `features.activate` / `plans.manage`. Six Should-fix findings remain. SEC8-S1 (production gate fails open), SEC8-S2 (preview read not audited), SEC8-S3 (Livewire write gate is opt-in) and SEC8-S6 (the isolation test the tenancy rule requires is missing) should be closed before merge. SEC8-S4 and SEC8-S5 overlap code review S6, S2 and S3. They are tracked jointly, and S5 is in progress in the working tree.

### What holds up

- **Only the platform permission changes states (§10 security).** Every mutating service method calls `PlatformAuthority::require()` itself: `ActivationService` activate, activateMany, requestPreview, deactivate, deactivateMany and cancelSchedule; `EntitlementService` (`plans.manage` for plans, `features.activate` for overrides); `CatalogAdministration`; and `ChangeRequestService::decide`. This means console, job and future API paths cannot skip the check. `PlatformAuthority` also requires `domain === 'platform'`, so a school or governance identity holding a same-named key is refused. Routes add `authz.permission:platform,…`, and every Livewire screen re-authorizes on mount and hydrate (`AuthorizesComponent`).
- **Schools cannot self-activate (§8.4.1, §22).** `SchoolModules` reaches only `ChangeRequestService::submit/withdraw`. The school comes from `TenantContext`, never from input. `submit` also checks `schoolTenantId() === requireTenantId()`. `withdraw` is scoped to the resolved tenant and to the requester (`SchoolModules.php:70`, `ChangeRequestService.php` withdraw).
- **IDOR review of id-taking actions:**
  - `revokeOverride($id)` is scoped to the URL school through `where('tenant_id', …)->findOrFail` (`SchoolFeatures.php:151`).
  - `withdraw($id)` is scoped to tenant and requester.
  - `decide($id)` and `removeDependency($id)` are unscoped lookups, but the actor is a global platform authority, re-checked in the service. `removeDependency` additionally refuses catalog-sourced rows.
  - Resolutions submitted at confirm time are intersected with the preview's own refs (`validResolutions`). A client cannot name an arbitrary school record for `provider->cancel()`.
- **#[Locked] and the school key.** `school`, `previewId`, `previewKey` and `previewTarget` are `#[Locked]`. The tenant is re-resolved from the key on every call (`tenantByKey`), the route constrains the key to `[A-Za-z0-9-]{1,32}`, and the internal tenant ID is never rendered (`ScreensAndRequestsTest:82`).
- **Fail-closed evaluation.**
  - An unknown key, a cycle or an unreleased feature evaluates to Inactive.
  - A missing state row means Inactive.
  - A school feature without a school context is refused.
  - A tenant that cannot be found is Inactive.
  - `RequireFeatureForJob` skips the job when the state is null.
  - `FeatureAction::fromName` maps unknown actions to Write.
  - `RequirePermission` answers 404 when the permission has no catalog definition.
  - `DomainMenu` hides entries whose permission is not catalogued.
  - With the `FailClosedFeatureGate` binding removed, an unbound `FeatureGate` throws instead of allowing.
  - `FeatureSnapshot::fromArray` rejects malformed or unknown state values, so a corrupted cache entry yields a recompute, not an allow.
- **Tenant isolation of the cache and the preview store (TEN-06).** Keys are `t:{tenant_id}:features:{stamp}` and `t:{tenant_id}:feature-preview:{id}`. The tenant ID comes from the DB or the resolver, never from input. `PreviewStore::get` also checks the embedded `tenant_id`. `deactivate()` reads the preview under the target tenant's key, so a preview built for A cannot be confirmed for B (`FeatureStateIsolationTest:61`).
- **No stale memo across queue jobs or tenants.** `FeatureStateCache`, `RuntimeFeatureGate`, `ActivationService`, `CatalogRepository` and `TenantContext` are `scoped()`. The Laravel queue worker calls `forgetScopedInstances()` before every job (`vendor/laravel/framework/src/Illuminate/Queue/QueueServiceProvider.php:267`). The memo is keyed by tenant ID, so even within one request it cannot answer for another school. No singleton holds a gate or cache instance (checked: `TenantDatabaseResolver`, `DomainMenu`, `Redactor`, `FieldEncrypter`, `SmsGateway`). `DomainMenu` resolves `FeatureGate` per call.
- **Livewire persistent middleware.** Livewire replays the original route's middleware with the original path and method, taken from the checksum-protected snapshot memo (`vendor/livewire/livewire/src/Mechanisms/PersistentMiddleware/PersistentMiddleware.php:100-108`). The `authz.permission` and `feature:` checks therefore cannot be bypassed through `/livewire/update` (see SEC8-S3 for the consequence for writes).
- **Data minimisation (D8-1).**
  - Preview and history carry counts, short labels (capped at 160 characters) and opaque refs.
  - `affectedUsers` is a count only.
  - `BuildImpactPreview` runs as a tenant-aware job inside the one school, not as a fifth cross-tenant reader (§9.2.1).
  - Log lines carry the school key, feature, job class and state only.
  - The interim notice channel logs IDs and no text, and is labelled as not a delivered notification.
- **Audit.** Every state, schedule, override, plan, release and dependency change and every request decision writes a platform audit event with the school key. The activation history table is append-only, enforced by model and by DB triggers (UPDATE/DELETE signal 45000).
- **Production gates cannot be lifted from the UI or the DB.** `closed_external_gates` is a code-reviewed config array, not an env variable or DB column. An admin can change `release_status` but not `production_gate`. See SEC8-S1 for the environment-name weakness.
- **Mass assignment.** Models use `$guarded = ['id']`, but every `create()`/`fill()` receives an explicit array built in the service from validated values. No request payload reaches a model. `FeatureCatalogSync` fills from code constants only.
- **SQL.** Only the query builder with bindings is used. The one `selectRaw` (`count(*)`) has no input.
- **XSS.** The views contain no `{!! !!}`. School-authored request reasons are rendered escaped on the platform history screen.

## 2. Threat model (summary)

| Actor | Asset | Entry point | Boundary | Main controls |
|---|---|---|---|---|
| Platform admin (`features.activate`, `plans.manage`) | Every school's states, entitlements, catalog | `/platform/features/*` Livewire actions; services | Platform domain → all tenants (by design, §8.7.2) | Route chain (auth, session, device, MFA), `authz.permission`, `AuthorizesComponent`, `PlatformAuthority` in services, audit |
| School admin / principal (`features.request`) | Own school's requests | `/school/features` Livewire | School domain, own tenant only | Resolver-bound tenant, requester check, no school ID in input |
| Any school user | Module routes / Livewire / jobs | `feature:` middleware, `authz.permission`, `FeatureGatedComponent`, policies, `FeatureAwareJob` | Tenant, feature state | `RuntimeFeatureGate` (released + entitled + state + ceiling) |
| Governance user (no school) | Governance modules | Governance routes | No tenant context | D8-3: release status only |
| Queue / scheduler | State transitions, pending-item cancellation | `features:apply-schedules`, `BuildImpactPreview`, `ApplyDeactivation`, `SendFeatureNotice` | Central → one tenant per job | `TenantAware` jobs, `withoutOverlapping()->onOneServer()`, row locks |
| Attacker with a Livewire session | Locked props, ids in calls | `/livewire/update` | Client → server | `#[Locked]`, per-call tenant re-resolution, scoped lookups |

## 3. Tests and scanners run

| Command (test stack `compose.yaml` + `compose.test.yaml`) | Result |
|---|---|
| `php artisan test tests/Isolation/FeatureStateIsolationTest.php tests/Feature/FeatureManagement tests/Acceptance/Prompt08 tests/Unit/FeatureManagement` | **74 passed (901 assertions)**, 164.65 s. Run while the working-tree edits were partly present; see the note at the top. |
| `scripts/scan.sh gitleaks` (positive control plus history) | Positive control detected; 40 commits scanned; **no leaks found** |
| composer / npm audit, Trivy | Not run. The diff changes no `composer.json`, `composer.lock`, `package*.json`, Dockerfile or compose file. `make scan` needs internet and is part of the Prompt 08 evidence run. |

## 4. Findings

### Blocking

None.

### Should-fix

#### SEC8-S1. The production gate fails open in any environment whose name is not exactly `production` (§8.7.3 condition 1, §26.2, FEA-03)

`app/Modules/FeatureManagement/Runtime/FeatureStateResolver.php:284-286` (HEAD):

```php
return $feature->production_gate === null
    || ! app()->environment('production')
    || in_array($feature->production_gate, (array) config('alt.features.closed_external_gates'), true);
```

**Scenario:**
1. A pilot or staging host that serves real schools runs with `APP_ENV=staging`, `prod`, `pilot` or a typo.
2. Every EV-gated capability becomes usable there: financial holds (EV-02), recordings (EV-03), automated mobile money (EV-09) and live classes (EV-14).
3. `ActivationService::assertActivatable` uses the same `released()`, so admins can also activate them.

This is the same pattern as Prompt 05 finding (`isProduction()` around `tenants:migrate`, `docs/reviews/prompt-05-security-review.md:167`). The external validations exist because legal, provider or Ministry prerequisites are unmet. Any environment that might hold real data must default to closed.

**Fix:**
- Invert the default. Treat gates as open only when the environment is in an explicit allow-list (`local`, `testing`), or add a `alt.features.enforce_production_gates` flag that defaults to `true` and is set to `false` only in `compose.dev.yaml` and `compose.test.yaml`.
- Add a test that sets the environment to `staging` and expects `finance.holds` refused.

**Working tree:** not addressed.

#### SEC8-S2. The impact-preview read inside a school is not audited (§9.2.1 "each is … audited", §8.7.4, Prompt 08 task 5 "Audit everything")

`app/Modules/FeatureManagement/Activation/ActivationService.php:107-117` (`requestPreview`) dispatches `BuildImpactPreview` without any audit record. The job then reads the school's database (pending items via providers; user/role/permission joins for the affected-user count) on behalf of a platform actor, and the result is stored centrally.

D8-1 accepts the mechanism. It does not waive the audit that §9.2.1 requires for every platform service touching a school's data. Today, a platform admin can run previews repeatedly against any school and leave no trace unless they go on to confirm. Only the confirm step writes history.

**Fix:**
- Record `features.impact_preview_requested` in the platform log (actor, school key, feature, target, preview ID).
- Record a matching school-log entry from inside the job ("AfroLandTech previewed the impact of deactivating X"), so the school can see it, consistent with support-access transparency (AUZ-05).
- Add a test.

**Working tree:** not addressed.

#### SEC8-S3. The write check for Livewire actions is opt-in, so "born feature-gated" depends on every future action remembering it (§8.7.3, §8.7.4 Table 12, §33.1, §33.6)

- `RequirePermission` (`app/Modules/Authorization/Http/Middleware/RequirePermission.php:37`) is persistent. On `/livewire/update` Livewire replays the page's **GET**, so it always checks `view`.
- `FeatureGatedComponent::hydrate…` (`app/Modules/FeatureManagement/Runtime/FeatureGatedComponent.php:24-28`) also checks only `View`.
- A Read-only module therefore blocks an action only if that action calls `requireWritable()` or a policy that calls `featureAllows(…, 'write')`.

**Scenario:** Prompt 13 adds a `save()` action to a component and forgets `requireWritable()`, perhaps relying on a coarse permission check. In Read-only state, new transactions succeed, contrary to Table 12 "New transactions: Blocked".

The code review lists this as N9 (Nit). It is raised here because the framework's purpose (§33.1) is to make this mistake impossible, and the omission is silent.

**Fix (either):**
- Add a Livewire `call` hook in `FeatureGatedComponent` that requires `Write` for every action unless the method carries a `#[FeatureRead]` attribute (deny by default).
- Or add an arch test: every public non-lifecycle method of a class using `FeatureGatedComponent` must call `requireWritable()`/`authorize()` or carry `#[FeatureRead]`.

Then update `.claude/skills/laravel-module-development` to name the mechanism.

**Working tree:** not addressed.

#### SEC8-S4. Release-status and entitlement changes take modules away from schools without the §8.7.4 safeguards, and can switch off the base record set (D-49, §8.7.4, §12.6)

This adds to code review S6.

**Base record set.** `CatalogAdministration::setReleaseStatus` (`app/Modules/FeatureManagement/Activation/CatalogAdministration.php:31-46`) lets a `features.activate` holder set a **base** entry (Students, Users & Roles, School Configuration…) to `retired` or `in_development` once it has been released. `FeatureStateResolver::effective` then returns Inactive for every school (`:343`). D-49 says the base set is "always active for an active tenant … never through ordinary feature deactivation". This single-actor action bypasses that rule and the deactivation safeguards. Only `platform.features` is `fixed` (`FeatureCatalog.php`).

**Central entries.** The same call on a centrally activated entry deactivates it for every school with no preview, no pending-item decision, no per-school history row and no school notice.

**Entitlement loss.** `setPlanFeatures`, `setPlanActive(false)`, `assignPlan`, and a withhold override make modules Inactive at once. D8-4 accepts this, and it is not re-litigated here. However, only a platform audit row is written: no per-school history row (§8.7.2 "view activation history") and no school notice (§8.7.4 "the school's administrators are notified"). This applies to all three plan paths; override paths write history but send no notice.

**Fix:**
- Refuse moving a released **base** entry back to unreleased. Base availability changes only through tenant lifecycle. Any exception must go to `docs/decisions/open-questions.md` for AfroLandTech.
- For central entries, refuse lowering release status while any school has the feature Active or Read-only, listing those schools, or route it through `deactivateMany`.
- For entitlement loss, write a per-school history row and queue the notice for each affected school that had the feature Active or Read-only.

**Working tree:** not addressed (`CatalogAdministration.php` unchanged).

#### SEC8-S5. Stale feature state after a change or a tenant status change (§8.7.3 "cached per tenant and invalidated on change", TEN-06)

This co-signs code review S2 and S3, from a security angle: a deactivated or withheld module, or a suspended school's base modules, stays writable for up to `TTL_SECONDS = 600`.

- At HEAD, `RuntimeFeatureGate::snapshot` and `stateForTenantId` (`RuntimeFeatureGate.php:71-95`) compute the key at `put()` time. A reader that read the DB before the change commits can therefore store the old snapshot under the current key after `forgetTenant()`.
- No code path invalidates the cache when `tenants.status` or `plan_ref` change outside `EntitlementService`. `ChangeTenantStatus` does not call it.

**Working tree:** addressed in principle, not yet committed or tested.
- `FeatureStateCache` now uses a per-tenant generation, with the key taken before compute.
- A `Tenant::updated` hook forgets the cache `afterCommit` when `status` or `plan_ref` change.

The design is sound. Two residual points:
1. `Tenant::query()->update([...])` (mass update) bypasses model events. Add an arch test or a comment forbidding mass updates of `status`/`plan_ref`.
2. Add the interleaving test and a test through `ChangeTenantStatus` (code review S7).

#### SEC8-S6. The isolation test that `.claude/rules/10-tenancy.md` requires for a new id-taking Livewire action is missing, and Locked-property tampering is untested

The rule says "Every new … Livewire action … gets an A-vs-B isolation test". The following have no test:
- **A-vs-B (required by the rule):** `SchoolFeatures::revokeOverride($id)` called on A's page with B's override ID must answer 404 and leave B's override unrevoked. The scoping at `SchoolFeatures.php:151` is correct today, so this test locks it in.
- **Locked properties:** `Livewire::test(SchoolFeatures::class, ['school' => A])->set('school', B)`, and the same for `previewId`, `previewKey` and `previewTarget`, must throw `CannotUpdateLockedPropertyException`.
- **Same-school withdraw:** `withdraw($id)` by a different user of the **same** school must be refused. Only the cross-school case is tested (`FeatureStateIsolationTest:100-102`).
- **Uncatalogued permission:** `RequirePermission` must answer 404 for a held permission that has no catalog definition.

**Working tree:** not addressed.

### Nits

- **SEC8-N1. A failed date parse can turn a scheduled change into an immediate one.** `app/Modules/FeatureManagement/Livewire/PlatformScreen.php:89` falls back to `null` ("now") when `createFromFormat` returns `false`. Carbon 3 throws, so this is not reachable today, but it would fail toward an immediate change on any parser that returns `false`. Throw `FeatureChangeRefused` instead of `?: null`.
- **SEC8-N2. The admin's free-text reason goes to the school verbatim.** `Notices/FeatureNotice.php:129` appends the reason, including bulk-change reasons, which may mention other schools or commercial matters. Label the reason field "shown to the school", or keep a separate internal note.
- **SEC8-N3. School-authored request text is copied into the platform audit log.** `feature_change_requests.reason` is stored centrally, which is acceptable (§8.4.1). It is also copied into the platform audit event (`ChangeRequestService.php:81`), where the school key and feature would be enough. Add a "do not include personal data" hint on the form.
- **SEC8-N4. `ApplyDeactivation` job payloads carry free text.** The payload holds the reason, resolutions with labels and cancel reasons, and the impact, and failed payloads are kept 7 days centrally (P04-F6 convention: IDs and keys only). This is minimal under D8-1. Consider passing a reference to a central row instead.
- **SEC8-N5. The "no personal data in labels" rule is a docblock only.** `PendingItem` labels have no check (`Preview/PendingItem.php`). Provide a shared provider contract test helper (from Prompt 18), for example asserting labels match no phone or email pattern and stay at or under 160 characters.
- **SEC8-N6. The `notice_sent` history row has no platform audit event.** It is written outside `history()` (`Notices/SendFeatureNotice.php:51-62`).
- **SEC8-N7. `$guarded = ['id']` on all eight models.** This is not exploitable today, because no request data is mass-assigned. Explicit `$fillable` matches the checklist and protects future callers.
- **SEC8-N8. `SchoolModules` naming and opt-in checks.** It has both a public property `$featureKey` and the trait method `featureKey()`, which is confusing next to SEC8-S3. Its `submit`/`withdraw` actions do not call `requireWritable()`; this is harmless because `platform.features` is a P entry.
- **SEC8-N9. Concurrent submits can create duplicate open requests.** There is no DB uniqueness for one open request per (tenant, feature). This has low impact.
- **SEC8-N10. Scheduled changes do not re-check the scheduler's permission.** They fire as `system`, and `features.activate` of the admin who scheduled them is not re-checked at fire time. State this explicitly in ADR 0011 as accepted behaviour, or re-check `scheduled_by`.
- **SEC8-N11. A failing assertion can leak the `production` environment into later tests.** `tests/Acceptance/Prompt08/Ac2RuntimeEvaluationTest.php:60-74` restores the environment only on the last line, so a failing expectation leaves `production` detected for later tests in the same process. Use `try/finally` or `afterEach`.

## 5. Accepted decisions checked for safe implementation

- **D8-1:** the preview and apply steps run as `TenantAware` jobs for one school. The central cache holds counts, labels and refs, keyed per tenant. Confirm re-validates against the stored preview. Implemented safely; SEC8-S2 (audit) and N4/N5 apply.
- **D8-3:** at HEAD, a governance module without a school is allowed once released, ignoring unreleased requirements (code review S5). The working tree adds `releasedWithRequirements`, which is the safer reading. Record the scope of D8-3 in the decisions file.
- **D8-4:** lost entitlement denies everything, including view, as `central()` returns Inactive when not entitled. Implemented as decided; SEC8-S4 asks only for history and notice.

## 6. Closure tracking

| ID | Severity | Owner | Status |
|---|---|---|---|
| SEC8-S1 | Should-fix | laravel-backend-engineer | Open |
| SEC8-S2 | Should-fix | laravel-backend-engineer | Open |
| SEC8-S3 | Should-fix | laravel-backend-engineer | Open |
| SEC8-S4 | Should-fix (base-set part may need an AfroLandTech decision) | laravel-backend-engineer, chief-architect | Open |
| SEC8-S5 | Should-fix | laravel-backend-engineer | In progress (uncommitted working tree) |
| SEC8-S6 | Should-fix | laravel-backend-engineer | Open |
| SEC8-N1 to N11 | Nit | laravel-backend-engineer | Open |

## 7. Re-verification (e7358eb)

- **Date:** 1 December 2026.
- **Range reviewed:** `git diff f235747..e7358eb` (commits c72ce9e, e7358eb). The working tree was clean at e7358eb when the tests ran.
- **Tests (test stack):** `php artisan test tests/Isolation/FeatureStateIsolationTest.php tests/Feature/FeatureManagement tests/Acceptance/Prompt08 tests/Unit/FeatureManagement tests/Arch` gave **176 passed (1058 assertions)**, 163 s.
- **Shared test stack:** a first attempt failed with `migrations`/`jobs` table collisions because another agent's test run was using the same `sms20-test` stack at the same time. That was an environment collision, not a code fault. The run above was made after the other run had finished.
- **Code changed by this re-verification:** none.

### Per finding

| ID | Status | Evidence / remaining gap |
|---|---|---|
| SEC8-S1 | **Resolved** (test gap remains) | `FeatureStateResolver::released()` now opens a gate only when `app()->environment(['local', 'testing'])` or the EV is listed in `closed_external_gates`. `staging`, `prod` and `pilot` all keep the gates closed. No test covers a non-production, non-testing name such as `staging`, and `Ac2RuntimeEvaluationTest.php:60-74` still tests only `production`. **Follow-up (Low):** add a `staging` case and restore the environment in `finally` (N11). |
| SEC8-S2 | **Resolved** (test gap remains) | `ActivationService::requestPreview` records `features.impact_preview_requested` (Platform domain, school key, actor, feature, target, preview ID). `BuildImpactPreview::handle` records `features.impact_preview_built` in the school's own log, as the system actor "AfroLandTech feature management", before reading. No test asserts either event. **Follow-up (Low):** assert both events in Ac3. |
| SEC8-S3 | **Resolved** | `tests/Arch/FeatureGatedComponentsTest.php` reflects over `app/Modules` and `tests/Fixtures`. Every public, non-lifecycle, non-static method declared on a `FeatureGatedComponent` class must contain `requireWritable(` or `$this->attempt(`, and the test asserts that more than 10 methods were checked, so it cannot pass vacuously. `SchoolModules::submit/withdraw` now call `requireWritable()`. It is a textual check, so a conditional call would satisfy it; that is acceptable as a guard against forgetting. Deny-by-default (a `call` hook) remains the stronger option for a later prompt. |
| SEC8-S4 | **Resolved; residual gaps (Low)** | `CatalogAdministration::setReleaseStatus` refuses un-releasing a released base entry (D-49; Q-110 recorded with option (a)) and refuses un-releasing a central entry while a school uses it. `UsageGuard` also refuses `addDependency` that would cut a using school, `setPlanFeatures` removals, `setPlanActive(false)`, `assignPlan` losses and withhold overrides while a school uses the feature. Refusing the change, rather than adding history and a notice, is the stronger control. Tested in `ActivationRulesTest` "C-2". **Gaps:** (1) `EntitlementService::revokeOverride` is not guarded. Revoking the grant that is a school's only entitlement still cuts an Active feature at once, with no preview or notice. This is D8-4 behaviour, but it is an admin action, not a lapse. (2) `assignPlan` reads the new plan's features without `is_active`, so moving a school onto an inactive plan that lists the feature passes the guard but removes entitlement. Both are bounded to one school and audited, and neither is a confidentiality issue. Fix in a follow-up: guard `revokeOverride` like a withhold, and filter `is_active` in `assignPlan`. |
| SEC8-S5 | **Resolved; mass-update bypass accepted as a deferral** | `FeatureStateCache` keys are now `t:{id}:features:{stamp}:{generation}`. The key is taken before compute and the generation is bumped after commit, so a stale put lands on an orphaned key. The `Tenant::updated` listener forgets the cache `afterCommit` when `status` or `plan_ref` change. Tested: `ReviewFixesTest` S2 (interleaving) and S3 (through `ChangeTenantStatus`, no manual flush). **Mass updates (`Tenant::query()->update([...])`):** no such call exists in `app/` today (grep). Lifecycle changes go through `ChangeTenantStatus` (`forceFill()->save()`) and plan changes through `EntitlementService` (`save()`). A future mass update would leave a stale state for at most `TTL_SECONDS` = 600 s, fail-stale rather than cross-tenant. I judge this an **acceptable deferral**, with a recommended low-cost guard: an arch test forbidding `->update(` with `status`/`plan_ref` on the `Tenant` query builder outside these two services, or a `TenantStatusChanged` event when Prompt 13 adds lifecycle bulk operations. |
| SEC8-S6 | **Resolved** | `FeatureStateIsolationTest`: revoking A's override from B's page returns 404 and leaves it unrevoked. `set('school')` and `set('previewId')` throw `CannotUpdateLockedPropertyException`. `ScreensAndRequestsTest`: withdraw by another user of the same school is forbidden, and the owner succeeds. A permission not in the catalog is refused (the test expects **403**, from the permission check, which runs before the catalog lookup; my original wording said 404 — either way the request is refused). An unknown feature key is refused even for `ArchiveExport`. `previewKey`/`previewTarget` tamper is not asserted, but the attribute is the same and the service now also binds the preview's target (`ActivationService::deactivate`, N6 of the code review). |
| SEC8-N1 | Resolved | `PlatformScreen::moment()` refuses anything that is not a `CarbonImmutable`, so it never falls back to "now". |
| SEC8-N2 | Open (Nit) | The notice still appends the admin's reason verbatim. |
| SEC8-N3 | Open (Nit) | The school's request reason is still copied into the platform audit event. |
| SEC8-N4 / N5 | Improved | Central history and schedule resolutions no longer store module labels (`validResolutions` keeps action and reason only; `recordBlocked` uses refs). Labels live only in the short-lived per-tenant preview. Job payloads still carry the admin's reasons, which is acceptable. |
| SEC8-N6 | Open (Nit) | `SendFeatureNotice` still writes the `notice_sent` history row without an audit event. |
| SEC8-N7 to N11 | Open (Nit) | No change. N10 (scheduled changes fire as system) is not stated in ADR 0011. |

### New code checked in this range

- **`BulkActivation`.** The new `previews` map and `previewFor` are `#[Locked]`. `deactivateMany` re-reads each preview under that school's own key and checks feature and target, and to Inactive it refuses schools with pending items. No cross-tenant use of a preview is possible.
- **`ActivationService::applyDueSchedules`.** It re-checks each candidate under the row lock and claims a deactivation before queueing it. There is one pending schedule per feature and school, and `pendingNotices` is reset per `locked()`.
- **`ApplyDeactivation`.** A duplicate job returns early. A failed cancellation is recorded with refs only and rethrown.

### Final verdict

**APPROVED from a security and privacy standpoint (re-verified at e7358eb).**
- All six Should-fix findings are resolved. SEC8-S5's mass-update path is an accepted deferral, with a recommended arch guard.
- Remaining follow-ups are Low and need not block merge:
  - tests for S1 (`staging`) and S2 (audit events);
  - the two S4 edge cases (`revokeOverride` of a sole grant; `assignPlan` to an inactive plan);
  - Nits N2, N3, N6 to N11.
- **AfroLandTech confirmation still needed:** Q-110 (taking back a released base entry; code implements option (a), refuse) and Q-111 (D8-3 scope; code implements the stricter option (a)).

| ID | Status after re-verification |
|---|---|
| SEC8-S1, S2 | Resolved (add tests: Low) |
| SEC8-S3, S6 | Resolved |
| SEC8-S4 | Resolved; two Low residual gaps tracked |
| SEC8-S5 | Resolved; mass-update bypass accepted deferral |
| SEC8-N1 | Resolved |
| SEC8-N4/N5 | Improved |
| SEC8-N2, N3, N6 to N11 | Open (Nit) |
