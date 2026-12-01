# Prompt 07 — Acceptance checklist

Branch `prompt/07-authorization-domains`. Final code and test commit **d9a154a**, run 1 December 2026. Commands: `make test-fast` (hooks, Gitleaks, Pint, PHPStan, Pest with the coverage gate, isolation group), `make e2e`, `make scan`. Output is in `test-output/` (manifest with SHA-256).

| Result | Count |
|---|---|
| Pest (all groups except isolation) | 666 passed, 0 failed, 0 skipped |
| Isolation group | 72 passed |
| Playwright + axe | 17 passed |
| PHPStan | no errors |
| Pint | clean |
| Scanners | clean |
| Coverage `app/Modules` | 87.7% |
| Coverage `app/Support` | 90.9% |

| AC | Criterion (Prompt 07 §14) | Result | Evidence |
|---|---|---|---|
| AC1 | Four domains with separate route groups, guards, menus and policies (§16.3) | **PASS** | `tests/Acceptance/Prompt07/Ac1FourDomainsTest.php` (6 tests): every domain route carries its `authz.domain` check and its domain's guards; public pages need no sign-in and have no permissions; separate catalogs in code and database; permissions answered only from the own-domain catalog; per-domain menus with no platform entry for governance; only the Principal holds a second-domain role, with a verified link, withdrawn when the link is revoked. Prompt 06 `DomainSwitchTest` (explicit, audited switch) |
| AC2 | Governance roles are blocked from every platform route (§33.6) | **PASS** | `Ac2GovernanceBlockedFromPlatformTest.php`: each of the 4 governance templates, fully signed in, gets 403 on every one of the 11 `/platform` routes as a page, JSON and Livewire-style request, with no platform menu. Platform staff are equally kept out of governance and school routes. Matrix: every governance role × every platform route = 403. `ReviewFixesTest` S7-5: the domain check is persistent for Livewire updates |
| AC3 | Permission + assignment/scope enforced; least-privilege role creation | **PASS** | `Ac3PermissionAndScopeTest.php` (9 tests): permission without an assignment is refused, and an assignment without the permission is refused; an ended assignment grants nothing; Class Sponsor gets all three sheets of their class only; Assistant Sponsor only what is granted; one sponsor per class/year; explicit school-wide scope; own payslip only; parents fail closed (until 16); feature check fails closed (until 08); new roles empty and audited; only `roles.manage` creates or grants; no self-assignment; geographic scope district A vs B, county, national, none; reassignment immediate; acting scope needs an end date; export header carries the scope. Isolation: `AuthorizationIsolationTest.php` |
| AC4 | Segregated permissions are not part of admin templates | **PASS** | `Ac4SegregatedPermissionsTest.php` (5 tests): the §16.2 list is flagged segregated; no administrator template (platform Super Admin; school SA, Principal, VP, Bursar, Finance Staff) holds one; only Payroll Officer holds any, and never payroll configuration; Platform Operator is empty; a provisioned SA holds exactly its template and nothing implied; an explicit grant by another administrator works, with reason, audit and MFA flag; self-grant is refused; device revocation needs the segregated permission (platform any school, school own users only). `ReviewFixesTest` S3, S7-3, S7-7 |
| AC5 | Maker-checker framework exists, with a register of the 10 D-60 operations and their owning prompts | **PASS** | `Ac5MakerCheckerTest.php` (8 tests): self-approval refused, audited and alerted; approver permission required; payload, operation and subject bound; single use; two distinct approvers for tenant deletion; rejection ends a request; no threshold means two people; expiry; school requests stored in and decided by the school; the register table lists all 10 operations with owning prompts (`planning/IMPLEMENTATION_PROMPT_EXECUTION_REGISTER.md` § "D-60 maker-checker wiring"). `ReviewFixesTest` S4 (execution window) |
| AC6 | The matrix test covers all routes and fails on unlisted routes | **PASS** | `tests/Authorization/matrix.php` + `PermissionMatrixTest.php`: **32 roles × 61 routes = 1,952 cells**, all as expected. `Ac6MatrixCoversAllRoutesTest.php`: every route is listed; a new named or unnamed route is reported as missing |

## Prompt 07 §12 automated tests

| Required test | Where |
|---|---|
| Matrix test (100% of named routes) | `tests/Authorization/PermissionMatrixTest.php` (all routes, named and unnamed) |
| Governance roles get 403 on every platform route | AC2 + matrix |
| Assignment AND permission both required | AC3 |
| Segregated permission tests | AC4, `ReviewFixesTest` |
| Maker-checker: self-approval rejected | AC5 |
| Geo-scope filter applied (arch + district A vs B) | `tests/Arch/GovernanceGeoScopeTest.php`, AC3 |
| Audit entries for grants | `tests/Feature/Authorization/AuthorizationServicesTest.php` (all five grant actions), AC3, AC4 |

## Prompt 07 §13 manual verification

"Log in as a DEO test user and paste a `/platform/...` URL; confirm 403 and no platform menu." The automated equivalent passes (AC2: every governance template, signed in through the real password step, gets 403 on every platform URL, with no platform menu).

**Manual check: PASS (1 December 2026, AfroLandTech, local development stack).** A local test account `deo.test@example.test` with the `district_education_officer` role signed in at `/governance/login` with password and MFA set-up. In the same browser window, `/platform`, `/platform/sessions` and `/platform/login` each showed 403 with no platform menu.
