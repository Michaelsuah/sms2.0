# Prompt 06 — acceptance checklist

Commit under test: 8aa2d94 (branch `prompt/06-authentication-mfa`). Commands: `make test-fast` (exit 0) and `make e2e` (17/17), `make scan` (exit 0). Outputs: `test-output/` (manifest with SHA-256).

| AC | Criterion | Result | Evidence |
|---|---|---|---|
| AC1 | Login refused server-side without a verified second factor for every D-61 role (§33.6) | **PASS** | `tests/Acceptance/Prompt06/Ac1MfaRequiredForEveryD61RoleTest.php` (41 cases, every category); `MFA_ROLE_MATRIX.md`; `tests/Feature/Identity/RouteProtectionTest.php` (every signed-in route carries `identity.mfa`); E2E `tests/e2e/auth-mfa.spec.ts` (direct URL refused before enrolment, desktop + mobile) |
| AC2 | Recovery codes and audited admin reset work; no self-service MFA disable | **PASS** | `tests/Acceptance/Prompt06/Ac2RecoveryAndAdminResetTest.php` (25 cases incl. the per-category matrix); `MFA_ROLE_MATRIX.md` |
| AC3 | Lockout, reset and session rules pass their tests | **PASS** | `tests/Acceptance/Prompt06/Ac3LockoutResetSessionRulesTest.php` (15 cases: progressive delay, account/IP lock + alert, enumeration-safe messages, login history, reset single-use/30 min/SMS, policy, idle and absolute timeouts with time travel, sign-out-others, re-authentication, cookie flags); `tests/Feature/Identity/SecurityReviewFixesTest.php` (atomic lockout S-2, MFA lockout S-1, limits S-8); `tests/Feature/Identity/PasswordBreachCheckTest.php` |
| AC4 | Device registration stores only §14.6.1 fields; blocked devices are rejected | **PASS** | `tests/Acceptance/Prompt06/Ac4DeviceRegistrationTest.php` (7 cases: schema equals the §14.6.1 column list, opaque reference, UUID v4 required, blocked rejected at next contact with other device unaffected, revoked, authority + reason, suspension separate); `tests/Unit/Identity/DeviceDataTest.php`; E2E asserts the browser stores only `alt.installation_id` |
| AC5 | Cross-tenant authentication isolation tests pass | **PASS** | `tests/Acceptance/Prompt06/Ac5CrossTenantAuthenticationTest.php` (2 cases named in §11); `tests/Isolation/AuthenticationIsolationTest.php` (11 cases, isolation group: 68/68 pass in `test-output/pest/isolation-junit.xml`) |
| AC6 | Security review passed | **PASS** | `docs/reviews/prompt-06-security-review.md`: first review **Fail** (S-1, S-2 blocking), re-review of e71e632 **Pass with non-blocking findings**; residual R-1 fixed in 8aa2d94. Resolution of every finding: `REVIEW_RESOLUTION.md` |

Totals (commit 8aa2d94): Pest main 556 passed, 0 failed, 0 skipped (3925 assertions), of which Prompt 06 acceptance 90; isolation 68 passed; Playwright 17 passed; PHPStan level 5 no errors; Pint clean; coverage gate passed (app/Modules 85.3%, app/Support 90.6%; app/Modules/Identity 90.8%). Scans: Gitleaks no leaks; composer audit no advisories; npm audit 0 vulnerabilities; Trivy fs/config/image completed (`test-output/security/`).

**Manual verification (§13), not an acceptance criterion: still to be done by a person.** Enrolling with a real authenticator app on a phone, and seeing a platform page refused before MFA, has to be done by hand on the development stack. Steps:
1. `make artisan cmd="identity:create-user platform --email=you@example.org --name='Your Name'"`
2. Open `http://127.0.0.1:8080/platform/login`.
3. Try `http://127.0.0.1:8080/platform` before enrolling: it must return to the set-up page.

The automated E2E test performs the same steps with a computed TOTP code.
