# Prompt 07 — Independent code review

- **Reviewer:** code-reviewer agent (independent; did not author the change)
- **Date:** 2026-11-27
- **Branch:** `prompt/07-authorization-domains`, reviewed range `origin/main...HEAD` = commits `422ee48`, `7523cc2` (85 files, +4908/−38)
- **Spec:** `planning/prompts/PROMPT_07_AUTHORIZATION_DOMAINS.md` §14 AC1–AC6
- **Requirements:** AUZ-01, AUZ-02, AUZ-03, AUZ-04, AUZ-05, AUZ-06 (REQUIREMENTS_CATALOGUE.md); §16, §16.1, §16.1.1, §16.2, §16.3, §16.4, §10.3.1, §18.5, §33.2, §33.6; D-03, D-60, D-61
- **Verdict:** **PASS WITH CONDITIONS.** No blocking item found. Eight should-fix items (non-blocking for merge, but each needs an owner and a register entry or a follow-up ID) and several nits.

## 1. What was run (Docker)

The shared `sms20-test` stack was being used by another agent at the same time. The first run there failed 97 tests with `Table 'alt_central_testing.tenants' doesn't exist`, because concurrent `RefreshDatabase` runs shared one MySQL. That was interference, not the code. Every result below comes from a private project (`-p sms20-cr07`, same compose files, no published ports), which was stopped afterwards.

| Command | Result |
|---|---|
| `vendor/bin/pest tests/Acceptance/Prompt07 tests/Authorization tests/Feature/Authorization tests/Isolation/AuthorizationIsolationTest.php tests/Unit/Authorization tests/Arch/GovernanceGeoScopeTest.php tests/Arch/CentralTableAllowListTest.php tests/Acceptance/Prompt06 tests/Feature/Identity` | **226 passed (6002 assertions)**, 237.7 s |
| `vendor/bin/pint --test` (Authorization, Identity, Prompt 07 tests) | PASS, 124 files |
| `vendor/bin/phpstan analyse` (project config) | No errors |

Caveat: the working tree held **uncommitted** changes while the suite ran: `app/Modules/Authorization/Catalog/RoleTemplates.php` (the Teacher template now holds all 12 grade-sheet permissions) and `tests/Acceptance/Prompt07/Ac3PermissionAndScopeTest.php`. They look like a response to architecture review C-1, and the run included them. They are outside the reviewed commits; see §5.

The full `make test` gate (coverage, isolation group, Playwright/axe) was not run in this review.

## 2. Checklist (code-review-checklist, §33.2)

| Item | Result |
|---|---|
| Requirement IDs traceable | Yes. Every class cites AUZ-xx and § numbers. ADR 0010 and decisions N7-1…N7-6 are present |
| No TODO/FIXME/placeholder in delivered paths | None found. The three fail-closed stubs (`FailClosedFeatureGate`, `NoGeoAssignments`, `NoGuardianLinks`) are declared as stubs, deny by default and are listed in the register under "wired in NN". They are not presented as finished |
| Authorization server-side incl. Livewire | Yes: `authz.domain` / `authz.permission` route middleware, persistent for Livewire; `AuthorizesComponent` runs on mount and on hydrate |
| Tenant scoping | Yes. School tables are tenant migrations; `Permissions::keysOf` refuses a school identity outside its resolved school; isolation test present |
| Money / IDs / codes | Approval amounts are `decimal(19,4)` and `Money`; no floats. Keys are permanent strings; retired keys are retired, never deleted |
| Tests assert the ACs; none weakened | Yes (§4) |
| Migrations safe | Yes. New tables plus additive nullable/default columns; `down()` reverses them; permission FK `restrictOnDelete` |
| No secrets / debug calls | None |
| Docs updated | ADR 0010, decisions file, generated `docs/security/permission-catalog.md`, register (status "In progress", honest). `docs/evidence/PROMPT_07/` was being created during the review and was not committed at HEAD |

Architecture-compliance foundations touched (§33.2): server-side authorization with role + permission + scope + feature state (the feature state fails closed until Prompt 08), and four separate authorization domains. Both are met.

## 3. Findings

### Blocking

None.

### Should-fix (non-blocking; give each an owner or follow-up ID before Prompt 07 is marked Passed)

**S1. Class Sponsor uniqueness misses future-dated sponsors.** `app/Modules/Authorization/Scope/AssignmentService.php:51` (`->activeOn($from)`). §10.3.1 ("exactly one" Class Sponsor), AUZ-03.
The check only looks for a sponsor active **on the new start date**.
Failing scenario:
1. Sponsor A is assigned to G10A / AY-2026 from 2027-01-10 (open-ended).
2. Sponsor B is then assigned from 2027-01-01. On 01-01, A is not active, so the check passes.
3. From 01-10, two sponsors are active for the same class.

Fix: refuse any open sponsor row for the class and year whose `[effective_from, effective_to]` overlaps `[from, ∞)`. Add a test.

`end()` (line 73) also accepts an `effectiveTo` earlier than `effective_from` and does not lock the row. Validate `effectiveTo >= effective_from`.

**S2. Role assignment ignores the school user type.** `app/Modules/Authorization/Access/RoleManager.php:180` (`requireSameDomain`). §16.1, §16.2, AUZ-02.
Any school role can be assigned to any school identity.
Failing scenario: a School Administrator assigns `bursar` or `school_administrator` to a **parent** or **student** account. `Permissions::has($parent, 'finance.payments_reverse')` then returns true, and `MfaRequirement` makes that parent MFA-required.
Today the guard split hides the effect (parent routes are portal routes). The first later policy that calls `permits()` from a parent or student route would leak it.
Fix: restrict staff roles to `staff` and the Student/Parent templates to their own types; test it.

The isolation equivalent is also missing: `$user->schoolTenantId()` is never compared with the resolved school. Today only the `user_roles.user_id` FK stops a cross-school attach.

**S3. Self-grant of non-segregated permissions includes D-60 approver permissions.** `RoleManager.php:79` / `:207`. §16.2, §18.5, D-60.
Only `segregated` permissions are blocked from a role the actor holds.
Failing scenario: a School Administrator (holds `roles.manage`) adds `finance.expenditure_approve`, `documents.approve` or `academic.structure_correction_approve` to their own `school_administrator` role, with no second person involved. They then become a D-60 checker for payments and documents. The same applies on the platform side: a holder of `admins.manage` can self-grant `billing.refund`, `learner_identity.manage`, `location.verify` or `support.access`. AUZ-05 says support access is "individually granted".
Requester ≠ approver still holds, but who may be a checker becomes self-service. Two fixes are possible:
- (a) treat every `ApprovalOperation::approverPermission()` key, and `support.access`, as "never self-granted"; or
- (b) record it as an IMPL-REC in ADR 0010 and raise an open question.

This needs an AfroLandTech decision. Recommended: (a).

**S4. An approved request never expires before execution.** `app/Modules/Authorization/Approvals/ApprovalService.php:135` (`consume`). D-60, §18.5, ADR 0010 §7.
`expires_at` is enforced only while the request is pending.
Failing scenario: a manual tenant export is approved at hour 1 and consumed 9 months later against a database whose contents have changed completely. The approval is still honoured because the payload (the tenant key) is the same.
Fix: refuse `consume()` once an execution window has passed (IMPL-REC, e.g. `expires_at` or a separate TTL), and add a test.

**S5. `approverPermission` override is not validated.** `ApprovalService.php:90`.
A caller can pass any string. An unknown or other-domain key makes a request nobody can ever approve (it fails closed, but silently). A weak key (e.g. `students.view`) makes almost anyone an approver.
Fix: `PermissionCatalog::get($operation->domain(), $key)` at `open()`. Optionally allow only keys flagged as approver permissions.

**S6. The parent template holds `subscription.initiate` without a cited source.** `app/Modules/Authorization/Catalog/RoleTemplates.php:153` (HEAD: line 149).
The security plan (`docs/security/security-authorization-plan.md:255`) lists the holders as "29.C PR, SA, FO = I": Principal, School Admin, Finance Officer. Parents are not listed.
Putting the AfroLandTech subscription (central billing, §13.9, D-71) into a parent's hands needs a citation or must be removed. Rule 4 (billing separation) and governance rule 5 (never invent) apply.

**S7. `DomainMenu` is a singleton that captures the request-scoped `Permissions`.** `app/Modules/Authorization/AuthorizationServiceProvider.php:51-52`.
`Permissions` is `scoped`, but `DomainMenu` is a `singleton` built in `boot()`. It keeps the first `Permissions` instance and its memo for the life of the process.
Under PHP-FPM this is harmless. In a queue worker, Octane, or any long-running process, the menu answers from a stale memo across jobs and requests, and never sees `RoleManager::flush()` on the current scoped instance. It is presentation only, so not a security control, but it contradicts the class docblock.
Fix: make `DomainMenu` scoped, or resolve `Permissions` lazily inside `for()`.

**S8. Role/permission writes outside `RoleManager`.** `app/Modules/Identity/Console/CreateUserCommand.php:76,94` (`roles()->sync()`; Prompt 06 code, not changed here).
ADR 0010 and the `RoleManager` docblock say it is "the only way" roles are granted. The console path skips:
- the per-grant audit with `granted_by`;
- the verified-link rule for `principal_reporting` (§16.3);
- the user-type rule (S2).

Fix: route it through `RoleManager` with a system actor, or document the bootstrap exception and keep refusing `principal_reporting` there.

### Nits / maintainability

- **N1. Catalog lookups rebuild the whole catalog on every call.** `PermissionCatalog::find()` (`Catalog/PermissionCatalog.php:258`) rebuilds every `PermissionDefinition` of the domain (about 160 objects for the school domain) on each call. `Permissions::has()`, `ModulePolicy::allows()` and `DomainMenu::for()` call it per check, so a menu of N items rebuilds it N times. The DB side is fine: after the first call, `has()` costs 0 queries (2 on the first: roles + eager permissions). Memoise a static `key => definition` map.
- **N2. `ScopeEvaluator::covers()` is not memoised.** `Scope/ScopeEvaluator.php:33`: 1–4 queries per call. A list page that runs a policy per row is an N+1. Document this or add a per-request memo before Prompts 17/21 use it on lists.
- **N3. Retired-and-restored keys re-grant silently.** `CatalogSync::upsert()` clears `retired_at` when a retired key returns, and every old `role_permissions` row is honoured again. Keys are "never reused" by policy, so this is low risk. A test or an assertion that a retired key cannot come back would make the rule enforceable.
- **N4. `requires_mfa` flag goes stale after a catalog change.** If a catalog version flips a school permission to `requires_mfa`, `Role.requires_mfa` stays false for existing roles. `MfaRequirement` checks the permissions directly (`Mfa/MfaRequirement.php`), so MFA is still enforced; only the cached flag is stale. Re-derive the flags in `syncSchool()`.
- **N5. Governance scope can be constructed freely, and the arch test checks only strings.** `GeoScope::of()` (`Geo/GeoScope.php:40`) is public, so governance code could build a national scope without the assignment source. `tests/Arch/GovernanceGeoScopeTest.php` only checks that a file contains `->scoped(` somewhere, and "fails closed" is a `str_contains` on `whereRaw('1 = 0')`. The behaviour is properly covered by AC3 (district A vs B, national, none, reassignment, acting). Mark `of()` `@internal` (tests and the Prompt 10 source only) and consider a PHPStan rule later.
- **N6. A browser holding two domains' sessions is locked out of both.** `EnsureDomain` (`Http/Middleware/EnsureDomain.php:39`) returns 403 on every route of both domains, including each sign-out route. The only way out is clearing cookies. This cannot arise through the UI now (sign-in pages are domain-checked and the switch signs the source out). Consider exempting the signing-in guard's own `logout` route.
- **N7. The fixture mutates a shared seeded template.** `tests/Fixtures/Identity/Identities.php:92` sets `admin_level` on the seeded template role. Two `schoolUser()` calls with the same template key and different levels silently change the first user's level too. The matrix avoids this (`MatrixRunner` attaches directly). Prefer a per-call clone, or document it.
- **N8. Requester / executor domain checks.** `ApprovalService::open()` has no permission check of its own (owning modules must add one), and `consume()` does not check the executor's domain. Document both in ADR 0010 §7 so the owning prompts (13/14/15/16/24/26/27/34) do not assume them.
- **N9. A revoked governance link does not remove `principal_reporting`.** The verified link is checked only at assignment. Confirm in Prompt 06/10 that revoking a link removes `principal_reporting`; it is not handled in this diff.

## 4. Tests vs acceptance criteria

| AC | Test | Assessment |
|---|---|---|
| AC1 four domains: route groups, guards, menus, policies | `tests/Acceptance/Prompt07/Ac1FourDomainsTest.php` | Strong: every `/platform|governance|school` route is checked for `authz.domain:<d>`, its name prefix and its guard's domain (>40 routes); catalog per domain matches the DB; a wrongly attached platform role grants a governance identity nothing; the menu is per guard; second-domain roles are refused except `principal_reporting` with a verified link |
| AC2 governance blocked from every platform route | `Ac2GovernanceBlockedFromPlatformTest.php` | Strong: every governance template × every platform route × (form, JSON, `X-Livewire` header) → 403. **Gap (non-blocking):** the real `/livewire/update` endpoint with a platform component snapshot from a governance session is not exercised. Persistence is configured (`Livewire::addPersistentMiddleware`) but no test proves it |
| AC3 permission + scope; least privilege | `Ac3PermissionAndScopeTest.php` | Strong, with both directions: permission without assignment, assignment without permission, ended assignment, sponsor/assistant per report type, one sponsor, school-wide permission, own payslip, fail-closed parent links, fail-closed feature gate, empty new role, self-assignment, geo scope A vs B / county / national / none / reassignment / acting end date / export header. Missing: S1 (future-dated sponsor) and S2 (user type) |
| AC4 segregated not in admin templates | `Ac4SegregatedPermissionsTest.php` | Strong: data-level check of every admin template; a provisioned admin's effective keys equal the template exactly; self-escalation refused; explicit grant audited with reason; device control (platform any school / school own users / another school refused) |
| AC5 maker-checker + register of 10 | `Ac5MakerCheckerTest.php` | Strong: self-approval refused, audited and alerted; approver permission at approval time; payload binding (key order irrelevant, content relevant); single use; 2 distinct approvers; rejection; threshold fail-closed incl. currency mismatch; expiry; school ops decided in the school, platform refused; the register row text is asserted for all 10. Missing: S4 (expiry before consume), S5 |
| AC6 matrix covers all routes, fails on unlisted | `Ac6MatrixCoversAllRoutesTest.php`, `tests/Authorization/PermissionMatrixTest.php` | Strong: 32 roles × 61 routes, each cell compared with a real HTTP status; unlisted named and unnamed routes are reported; stale entries are reported. Note: routes are sampled with parameters that match no record, so the matrix proves authorization reach, not record-level policy (that is stated in the file header) |

No test passes vacuously as far as I could see. The `toBeGreaterThan(40/50)` and `count >= 10` positive controls guard against empty iterations.

**Adapted Prompt 06 tests: not weakened.**

- `tests/Acceptance/Prompt06/Ac1MfaRequiredForEveryD61RoleTest.php`: `create` → `firstOrCreate` on `bursar`. The meaningful step, `forceFill(['requires_mfa' => false])->save()` followed by asserting `true`, is unchanged. It still exercises the `Role::booted` lock, now against the real seeded template. (N7-3 is accurate.)
- `tests/Feature/Identity/DomainSwitchTest.php`: the redirect assertion became "school guard key absent from the session" **plus** 403. That states A-5 more directly than the old redirect did, which could also have been produced by an unrelated auth failure. (N7-5 is accurate.)
- `tests/Fixtures/Identity/Identities.php` (N7-2): an admin level now also attaches `identity.administer` (platform: plus `devices.control` and `governance.links_manage`), matching the three Prompt 06 interim authorities it replaces. Prompt 06 negative cases (no level → cannot administer) still hold, because a null level never attaches the permission and `mayAdminister` still needs a non-null level. See N7 for the shared-template side effect.

## 5. Uncommitted changes seen during review (outside the reviewed range)

- `RoleTemplates.php`: Teacher gets `...self::GRADESHEETS_ALL`. The reach is then decided only by `ScopeEvaluator`, which correctly limits a subject teacher to their own subject's Master sheet without `compile`, and a sponsor to their class. The old comment line `// Teacher scope is further limited by class-subject assignments` was left above the new comment (duplicate; nit). `docs/security/permission-catalog.md` must be regenerated (`authorization:catalog-doc`), or `CatalogIntegrityTest` fails once committed. Already-provisioned schools keep the old Teacher template, because `CatalogSync` never changes existing templates. That is acceptable before go-live, but state it in the decisions file.
- `tests/Acceptance/Prompt07/Ac3PermissionAndScopeTest.php`: an acceptance-test edit (rule 50 applies). The new version adds a "plain teacher with the permission but no assignment → refused" check for every report type. That is stronger, not weaker. Record the reason (architecture review C-1) in the decisions file.
- Untracked `docs/evidence/PROMPT_16/requirement-verification.md` is dated 2026-11-26 on `prompt/02-...` and is unrelated to Prompt 07. Do not commit it on this branch by accident.

## 6. Needs an AfroLandTech decision

- **S3:** should D-60 approver permissions (and `support.access`) be treated like segregated permissions, i.e. never self-granted? Recommended: yes.
- **S6:** may a Parent/Guardian initiate an AfroLandTech subscription payment? This needs a § citation; otherwise remove it from the template. Recommended: remove until it is cited.
