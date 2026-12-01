# Prompt 07 — Independent security review (authorization domains, catalogs, scope, maker-checker)

- **Reviewer:** security-engineer (independent of the implementing agent)
- **Date:** 27 November 2026
- **Branch / range:** `prompt/07-authorization-domains`, `git diff origin/main...HEAD` (commits 422ee48, 7523cc2)
- **Authority:** architecture v1.4 §8.4/§8.4.1, §8.6.4–§8.7.3, §10.3.1, §16, §16.1–§16.4, §18.2–§18.5 (extracted text, `storage/app/private/arch.txt`); security plan `docs/security/security-authorization-plan.md` §1–§5; ADR 0009, ADR 0010; `docs/decisions/2026-11-27-prompt-07-decisions.md`.
- **Requirement IDs:** AUZ-01, AUZ-02, AUZ-03, AUZ-04, AUZ-05, AUZ-06 (plus TEN-03 for the tenant checks).
- **Code changed by this review:** none. This report is the only file written.

## 1. Verdict

**No blocking finding. The branch may merge from a security standpoint.** Five non-blocking findings are rated Medium (S7-1 to S7-5). They should be closed before the owning prompts (13, 14, 15/17, 24, 34) build on the framework, because each one weakens a control those prompts will rely on. The rest are Low or informational.

What holds up under review:
- Domain separation is enforced twice. `EnsureDomain` refuses a browser that holds a session of another domain, and `Permissions` only answers from the identity's own domain catalog. Central roles and permissions are also filtered by `domain` in SQL (Permissions.php:89-100).
- Unknown and retired keys never grant anything. The catalog lookup, the `retired_at IS NULL` filter and the intersection with the current catalog each enforce this independently (Permissions.php:36, 95, 108-110).
- The memo is per request or per job (scoped binding). The school-tenant check runs before the memo is read, so a cached answer cannot leak into another school's context (Permissions.php:77-86).
- Self-assignment of a role is refused. Adding a segregated permission to a role the actor holds is refused. No template carries a segregated permission (§16.2). Tests cover all three.
- The maker-checker framework covers the core cases: requester ≠ approver (audited and raised as a security event), the approver permission is checked at approval time, a row lock is taken, distinct approvers are enforced by a DB unique index, payloads are bound by SHA-256 over canonicalised JSON, an approval is used once, and a missing threshold fails closed.
- GeoScope fails closed. No assignment, or an unmapped level, gives `1 = 0`. Columns come only from code, and refs are bound parameters.
- The stubs fail closed: `FailClosedFeatureGate` (testing allow-list only), `NoGeoAssignments`, `NoGuardianLinks`.
- Support access is gated on the individually granted `support.access` and keeps the Prompt 05 time limit and dual audit (AUZ-05).
- Device control on the school path is limited to the actor's own tenant, the `school` domain, and a user that exists in the resolved school DB.

## 2. Tests run (Docker, `compose.yaml` + `compose.test.yaml`)

| Command | Result |
|---|---|
| `vendor/bin/pest tests/Acceptance/Prompt07 tests/Authorization tests/Isolation/AuthorizationIsolationTest.php tests/Feature/Authorization tests/Unit/Authorization tests/Arch/GovernanceGeoScopeTest.php`, first run on a cold test stack | **28 failed / 77 passed**: `Table 'alt_central_testing.central_permissions' doesn't exist` (from `tests/Fixtures/Identity/Identities.php:108`) |
| Same paths via `php artisan test`, and again via `vendor/bin/pest` | **105 passed (4756 assertions)** both times |
| `php artisan test --group=isolation` | **72 passed (208 assertions)** |
| `vendor/bin/pest tests/Feature/Identity tests/Acceptance/Prompt06` (Prompt 06 regression) | **119 passed (1240 assertions)** |

The cold-start failure (finding S7-12) is a test-infrastructure issue, not a product defect. It still needs a fix, because a gate that fails only on a fresh database hides real regressions and trains people to re-run.

## 3. Findings

Severity: High / Medium / Low / Info. **Blocking** means it must be fixed before merge.

### S7-1 (Medium, non-blocking): `consume()` does not bind the approval to its operation, subject, executor or expiry
`app/Modules/Authorization/Approvals/ApprovalService.php:135-148`, `payloadHash()` :56-59, `open()` :86-92.
- The hash covers only `$payload`. `operation`, `subject_type` and `subject_id` are stored but are not checked when the approval is consumed. `consume()` takes any `Approved` request whose payload hash matches.
- **Failure scenario (Prompt 24 wiring):** a School Payment approval (`school_payment`, payload `{"amount":"500.00","payee":"X"}`) is approved. A restricted-fund transfer handler that receives the request id from a Livewire property calls `consume($user, $request, $samePayload)`. It succeeds, so one person executes a D-60 operation that was never approved for that operation or that subject.
- `consume()` does not check `expires_at`, so an approval can be executed months later. It does not check that the executor is in the operation's domain or not suspended. Security plan §5.1 expects expiry to bound the approval itself.
- **Fix:** change the signature to `consume(Identity $executor, ApprovalOperation $expected, string $subjectType, string $subjectId, $request, array $payload)`. Inside the lock, refuse on any mismatch, on `requireDomain`, on a suspended executor, and on `expires_at->isPast()` (or a separate execution TTL). Include operation, subject type and subject id in the hashed envelope. Add tests: cross-operation consume refused, cross-subject consume refused, expired approved request refused.
- §18.5 (maker-checker), D-60, AUZ-06, security plan §5.1.

### S7-2 (Medium, non-blocking): the verified-link rule for the Principal's governance role is keyed on the role key, not on its permissions
`app/Modules/Authorization/Access/RoleManager.php:186-189`.
- The verified-link check only runs when `$role->key === 'principal_reporting'`. A platform holder of `governance.users_manage` can `createRole(Governance, 'school_reporter', …)`, grant it `reports.prepare`, `reports.submit` and `reports.respond`, and assign it to any governance identity. That gives the Principal-only reporting functions to someone with no verified link to a school account.
- The link is checked only when the role is assigned. If the link is later revoked (`GovernanceIdentityLink::REVOKED`), the role and its permissions stay in place. `Permissions::has()` does not re-check the link.
- **Fix:** treat `reports.prepare`, `reports.submit` and `reports.respond` as link-bound permissions. Refuse to assign any governance role that holds one unless a VERIFIED link exists. Refuse to grant one to a role already held by an unlinked identity. Re-check the link in `Permissions::keysOf()` for these keys, or remove them automatically when the link is revoked. Add tests for the custom-role case and the revoked-link case.
- §16.3 ("only where defined (the Principal holds school and governance roles)"), §8.6.3, Q-074, AUZ-01.

### S7-3 (Medium, non-blocking; needs an AfroLandTech decision): segregation of duties stops at the account, not the person
`RoleManager.php:87` (`actorHoldsRole`), :123 (self-assign check), `RoleTemplates.php` (School Administrator has `users.manage` + `roles.manage`; Platform Super Administrator has `admins.manage`).
- Segregated permissions are refused only when the actor holds the target role, and role assignment is refused only when the target is the same account. An administrator holding both `users.manage` and `roles.manage` can create a second staff account they control, create a role, grant it a segregated permission (`payroll.process`, `export.data`, `devices.revoke`, `documents.signature_images`, `holds.*`), and assign the role to that account. Every step is audited, and no second person is involved.
- **Failure scenario:** a dishonest School Administrator gets `payroll.process` and `payroll.configure` through an alias account within minutes. §16.2 says these are "never implied by general administrator roles". Granting them is not implying them, so this is not a literal breach of the document. But the control is only as strong as the audit review.
- The same pattern applies to non-segregated permissions: an actor may add any non-segregated permission to a role they hold, for example a Super Administrator adding `support.access` or `tenant.lifecycle` to their own role. That follows the documented IMPL-REC rule, but it is still self-escalation.
- Security plan §5.1 says approver ≠ requester is "compared by person identity across domains and linked accounts". The implementation compares account ids (`ApprovalService.php:205-208`). Today `requireDomain` makes cross-domain self-approval impossible. A staff account and a parent account of the same person in one school would not be detected if the parent account held the approver permission (see S7-6).
- **Options for AfroLandTech** (write to `docs/decisions/open-questions.md`; do not decide silently):
  - (a) **Recommended:** route grants of segregated permissions, and assignments of roles that carry them, through the maker-checker (a new D-60-style operation, which needs AfroLandTech approval because D-60 is a closed list). Separately, forbid adding any permission to a role the actor holds.
  - (b) Keep the current design and add a security alert on every segregated grant, plus a periodic access review.
  - (c) Accept the risk as documented.
- §16.2, §11.8, §18.5, D-60, AUZ-02, AUZ-06.

### S7-4 (Medium, non-blocking): the "exactly one Class Sponsor" check only looks at the start date
`app/Modules/Authorization/Scope/AssignmentService.php:48-56`.
- `activeOn($from)` only finds sponsors active on the new assignment's start date. Suppose sponsor X is assigned from 1 September with no end. A second sponsor Y with `from = 1 August` passes the check because X is not active on 1 August. From 1 September both are active, so two teachers hold Class Sponsor scope over all three grade sheets of the class.
- The same gap exists when X has a future end date and Y starts before it.
- `end()` (:73-85) does not check that `effectiveTo >= effective_from`, and does not check that the assignment belongs to the current school (the model is used as passed).
- **Fix:** refuse any overlap. The existing row must satisfy `effective_from <= new_to` and `(effective_to IS NULL OR effective_to >= new_from)`; open-ended means unbounded. Validate the date order in `end()`. Add tests for a future-dated overlap and a back-dated overlap.
- §10.3.1 ("exactly one" Class Sponsor), §18.2, AUZ-03.

### S7-5 (Medium, non-blocking): the Livewire `/livewire/update` path has no end-to-end cross-domain test
`AuthorizationServiceProvider.php:65`, `EnsureDomain.php:28-44`; tests `Ac2GovernanceBlockedFromPlatformTest.php:52-55`.
- AC2 sends `X-Livewire: true` to platform URIs. It never posts a real snapshot to `/livewire/update`, which sits outside the `/platform` prefix and relies entirely on Livewire re-applying the persistent `authz.domain:<d>` middleware.
- **Attack path:** a governance officer opens `/platform/login` in a private window, where they are not signed in and so are not refused. They capture the component snapshot, which is HMAC-signed with the app key but not bound to a session. They then post it to `/livewire/update` from the governance-signed-in browser. If persistent-middleware re-application ever regresses (a Livewire upgrade, an alias or parameter resolution change), this reaches platform component actions.
- No test asserts that `EnsureDomain` and `RequirePermission` are in `PersistentMiddleware::getPersistentMiddleware()`. The equivalent assertion exists for the identity chain (`tests/Isolation/AuthenticationIsolationTest.php:135-137`).
- **Fix:** add the persistent-list assertion. Add a feature test that renders a platform Livewire component unauthenticated, replays its snapshot to `/livewire/update` under a governance session, and expects 403.
- §16.3 ("server-side checks reject platform routes for them"), §33.6, AUZ-01.

### S7-6 (Low, non-blocking): permissions ignore the school user type
`Permissions.php:33-41`, `RoleManager.php:179-190`.
- `assignRole` accepts any school role for any school identity, so `school_administrator` or `bursar` can go to a `parent` or `student` account. `Permissions::has()` then answers true. Portal routes use the student and parent guards, but services that call `Permissions::has()` without a guard check (e.g. `ApprovalService::decide`) would accept a parent account as an approver.
- **Fix:** for staff-only permissions, either restrict assignable roles by user type, or let `PermissionDefinition` carry an `audience` (staff / student / parent) that both `RoleManager` and `Permissions` enforce.
- §16.1 (Student and Parent rows: "own records only", "own linked student(s) only"), §16.2, AUZ-02.

### S7-7 (Low, non-blocking): school device control ignores the administration level
`app/Modules/Identity/Admin/DeviceControl.php:73-87`.
- A school staff member holding `devices.revoke` can block or revoke the devices of the School Administrator or Principal. `IdentityAdministration` applies the D6-2 "same or a higher level" rule; device control does not. The cross-school path is correctly closed: the tenant id, the `school` domain and user existence in the resolved DB are all checked.
- **Failure scenario:** a disgruntled holder of `devices.revoke` locks the Principal out of every registered device during exams. This is a denial of service, and it is audited.
- **Fix:** reuse `IdentityAdministration::adminLevel()`. The actor's level must be at least the device owner's level, and an actor cannot block their own current device.
- §8.4 ("own users' devices only, where permitted"), §14.6.3, §18.3, Q-076.

### S7-8 (Low, non-blocking): the `DomainMenu` singleton captures the request-scoped `Permissions`
`AuthorizationServiceProvider.php:51-52`, `Menus/DomainMenu.php:21`.
- `Permissions` is `scoped`, but `DomainMenu` is a `singleton` that receives the first `Permissions` instance in its constructor. In a long-lived worker (queue worker, Octane, the Pest process), that instance and its memo survive across requests and jobs. Menu answers can then be stale after a grant or revoke made elsewhere. The memo key includes the tenant, so this is not a cross-tenant leak.
- Menus are not the control (§16.2 "Never rely on hiding UI"), so the impact is limited to the UI. The pattern is dangerous if copied into a service that is a control.
- **Fix:** resolve `Permissions` lazily inside `for()` (`app(Permissions::class)`), or bind `DomainMenu` as `scoped`. Add an arch test: no singleton may depend on `Permissions`.
- AUZ-02, ADR 0010.

### S7-9 (Low, non-blocking): the GeoScope arch test is string-based, and `GeoScope::of()` is unrestricted
`tests/Arch/GovernanceGeoScopeTest.php:30-36`, `Geo/GeoScope.php:40-45`.
- The arch test passes if a file contains `->scoped(` or `->withinGeoScope(` anywhere, so a second, unscoped query in the same repository passes.
- `GeoScope::of()` builds a scope from any array, including `National`. A governance repository constructed with `GeoScope::of([national])` instead of `GeoScope::for($user)` gets no filter.
- **Fix:** make `of()` test-only (`@internal` plus an arch rule allowing it only under `tests/`), or require a reason or audit for synthetic scopes. Prompt 34 should add a behavioural test per repository method (district A vs B), not only the string scan.
- §16.4 ("mandatory filter applied on the server"), AUZ-04.

### S7-10 (Low, non-blocking): the requester picks `required_approvals` and `approver_permission`
`ApprovalService.php:61-92`.
- `open()` accepts `requiredApprovals` (1–5) and `approverPermission` from the caller, with no per-operation minimum and no check that the key is in the operation's domain catalog. An unknown key fails closed (nobody can approve). But tenant deletion requires Super Admin plus "approve tenant deletion" (§9.10.8, D-21), and the framework would accept `requiredApprovals = 1`.
- **Fix:** give `ApprovalOperation` a `minimumApprovals()` method and enforce `max(requested, minimum)`. Validate `approverPermission` with `PermissionCatalog::get($operation->domain(), …)`. Never let module code take these values from request input. The owning prompts (13, 24) must test this.
- §9.10.8, D-21, D-60, AUZ-06.

### S7-11 (Info): approver MFA and re-authentication are not enforced by the framework
The `ApprovalService` header says the approver routes add `identity.recent` (Q-078) when the owning prompts build them. Security plan §5.1 requires the approver to be "MFA-verified and re-authenticated". This is correctly reported as deferred work, not as complete. **Hand-off:** Prompts 13, 14, 15, 16, 24, 26, 27 and 34 must put `identity.mfa` + `identity.recent` + `authz.permission` on every approve, reject and consume route, and P38 must re-verify it.

### S7-12 (Low, non-blocking): the test suite is order- or setup-dependent on a cold test database
The first `vendor/bin/pest` run of the Prompt 07 paths on a freshly started test stack gave 28 failures (`central_permissions doesn't exist`, raised from `tests/Fixtures/Identity/Identities.php:108` via `AuthorizationServicesTest.php:31`). Later runs passed. Some suites assume the central schema already exists instead of migrating it themselves.
- **Fix:** make the fixture or `tests/Pest.php` use `RefreshDatabase`/`DatabaseMigrations` (or a migrate-once bootstrap) for every group that touches `central_*`. Re-run on a cold stack (`docker compose … down -v`) as part of evidence.
- §33 (quality gates); governance rule 6.

### S7-13 (Info): `EnsureDomain` detects sessions by guard session key only
`EnsureDomain.php:30-40`. This is correct today: there are no remember-me tokens (ADR 0009 A6, `IdentityRecord.php:12`), and every guard in use is a `SessionGuard`. If a token or remember guard is ever added, a foreign identity could slip past the check because the session key is not present. Keep the ADR 0009 A6 prohibition and add an arch assertion: every `AuthGuard` is a session guard and `remember` is never passed to `login()`.

### S7-14 (Info): SQL injection review
No raw SQL takes input. `GeoScope::apply` gets its column names from code (`geoColumns()`), the refs are bound through `whereIn`, and the only `whereRaw` is the constant `1 = 0`. `ScopeEvaluator` and `AssignmentService` use the query builder with bindings. Every model uses `$guarded = ['*']` and `forceFill` inside services (no mass assignment from requests). `Role`/`CentralRole` `$fillable` now includes `is_template` and `admin_level`. Keep these models out of any `fill($request->…)` path. Add a note to the Prompt 10/17 role screens that those screens go through `RoleManager` only.

## 4. Threat model summary (what was checked)

| Asset / boundary | Threat | Control found | Result |
|---|---|---|---|
| Domain boundary (§16.3) | Governance or school session reaching platform routes; typed URL, JSON, Livewire | `EnsureDomain` first in each group, priority before auth, persistent; `Permissions` domain-only | Holds; Livewire end-to-end test missing (S7-5) |
| Role grants (§16.2) | Self-grant, segregated bypass, cross-domain role, retired key | Self-assign refusal, segregated-own-role refusal, `requireSameDomain`, catalog intersection | Holds for single account; person-level gap (S7-3); Principal link by key (S7-2) |
| Permission memo | Staleness across requests or tenants | Scoped binding, tenant check before memo, flush on change | Holds; singleton capture in `DomainMenu` (S7-8) |
| Tenant isolation (TEN-03) | School A roles, assignments or approvals used in school B | Tenant connection models, `schoolTenantId === context` | Holds (isolation tests pass) |
| Maker-checker (D-60) | Self-approval, payload swap, races, reuse, expiry | Requester check, lock, unique index, hash, `executed_at` | Core holds; consume binding and expiry gap (S7-1); minimums (S7-10) |
| Assignment scope (§10.3.1) | Permission without assignment; ended assignment; two sponsors | `ModulePolicy::allows` = feature ∧ permission ∧ scope; `activeOn` | Holds except overlapping sponsors (S7-4) |
| Geo scope (§16.4) | Unscoped governance query; SQL injection | Fail-closed `apply`, bound refs | Holds; test strength (S7-9) |
| Support access (AUZ-05) | Platform staff without grant | Gate on `support.access` + Prompt 05 TTL and dual audit | Holds |
| Device control (§14.6.3) | Cross-school device; hierarchy | Tenant + domain + user-exists check | Cross-school closed; hierarchy gap (S7-7) |
| Stubs | Fail-open placeholder | FeatureGate, Geo source, Guardian links all deny | Holds; correctly reported as wired in 08/10/16 |

## 5. Closure tracking

| ID | Severity | Blocking | Owner | Closure evidence required |
|---|---|---|---|---|
| S7-1 | Medium | No (before P13/P24 wiring) | Engineer (Authorization) | Signature change + 3 negative tests |
| S7-2 | Medium | No (before P34) | Engineer | Custom-role and revoked-link tests |
| S7-3 | Medium | No | **AfroLandTech decision** (open question) | Decision record; then tests |
| S7-4 | Medium | No (before P17) | Engineer | Overlap tests |
| S7-5 | Medium | No | Engineer / test | Persistent-list assertion + `/livewire/update` replay test |
| S7-6 | Low | No | Engineer | Audience rule + test |
| S7-7 | Low | No | Engineer | Level test |
| S7-8 | Low | No | Engineer | Lazy resolve + arch test |
| S7-9 | Low | No (before P34) | Engineer | Arch rule for `of()`; behavioural tests in P34 |
| S7-10 | Low | No (before P13) | Engineer | Minimums + catalog validation tests |
| S7-11 | Info | No | Owning prompts | Route middleware in each prompt; P38 |
| S7-12 | Low | No | Test infrastructure | Cold-stack green run in evidence |
| S7-13 | Info | No | — | Arch assertion (optional) |
| S7-14 | Info | No | — | — |

Scanners (Gitleaks, Trivy, composer/npm audit) were not re-run for this review. The diff adds no dependencies, images or secrets-bearing files (checked in the diff stat). `make scan` remains part of the prompt's evidence gate.
