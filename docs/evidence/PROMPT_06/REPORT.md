# Prompt 06 — Authentication, mandatory MFA, sessions and device registration — Final Report
Status: Passed
Branch/PR/commit: `prompt/06-authentication-mfa`, PR #6 (https://github.com/Michaelsuah/sms2.0/pull/6), code commits 6d37c4e (implementation), e71e632 (review fixes), 8aa2d94 (re-review items); evidence commit follows. PR: see the register row.

Current state found at start:
- Prompt 05 Passed and merged.
- Identity consisted only of Laravel's default central `users` table and `App\Models\User`, kept as an arch-test exception until this prompt (P04-F5).
- There were no guards, MFA, sessions, devices or login history.
- `ResolveTenant` expected the school identity to implement `HasTenantMembership` (P05-F1).
- Six Phase-0 questions were assigned to Prompt 06 (Q-057, Q-072, Q-073, Q-074, Q-076, Q-078).

Requirements addressed:
- **Done:**
  - AUT-01, AUT-03;
  - SEC-01 (MFA secrets);
  - SEC-03 (login and reset);
  - P04-F5 and P05-F1 closed.
- **Partial:**
  - AUT-02: SMS delivery is gated by EV-10 (fake gateway until Prompt 18). Role seeding and permission-derived flags come in Prompt 07, and the activation link in Prompt 12. **The §33.6 MFA must-pass item passes for every D-61 category.**
  - AUT-04: console, D-41/D-42 and the audited name lookup come in Prompt 30.
  - AUZ-01 and AUZ-02: groundwork only.
- **Gated-EV:** EV-10, SMS delivery only.

Details: `requirement-verification.md`.

What was built:
- **Identity module `app/Modules/Identity/`** (ADR 0009):
  - guards `platform`, `governance` (central `CentralUser`) and `school`, `student`, `parent` (tenant `SchoolUser`), each with its own provider;
  - school sign-in by school code (Q-074);
  - `routes/identity.php`; views in `resources/views/identity/`; `resources/js/device.js`.
- **Sign-in (`Login/`):**
  - `Authenticator` is enumeration-safe with timing equalised;
  - `LoginThrottle` reserves each attempt atomically, applies a progressive delay, locks accounts and IPs, and raises alerts;
  - `SignIn` and `SignOut`;
  - `LoginEvents` writes append-only history with hashed IPs.
- **MFA (`Mfa/`):**
  - TOTP with QR, encrypted secret and atomic replay protection;
  - SMS fallback only where an administrator allowed it and delivery works;
  - 10 HMAC recovery codes;
  - `MfaRequirement` (D-61);
  - `SecondFactorThrottle`, a per-account lock;
  - enrolment bound to its session, with an owner notice (D6-5).
- **Middleware:**
  - `EnsureMfa`, `EnforceSession` (idle/absolute timeouts, suspension, revocation);
  - `RequiresRecentAuth`, `EnsureDeviceAllowed`;
  - all four are Livewire-persistent.
- **Password policy and reset (`Passwords/`):** breach check with an offline local list; single-use tokens valid 30 minutes, sent by email or SMS.
- **Devices (`Devices/`):** central registry holding only the §14.6.1 fields, with an opaque user reference and status history.
- **Administration (`Admin/`):**
  - administrator second-factor reset, suspend and reinstate, audited and notified;
  - `DeviceControl` (block/unblock/revoke);
  - `DomainSwitch`: Principal link with maker-checker, explicit and audited switch, destination MFA, source signed out.
- **Screens:** Livewire Login, MfaEnrol, MfaChallenge, ConfirmIdentity, ForgotPassword, ResetPassword; provisional styling.
- **CLI:** `identity:create-user`.
- **Notification seams (`app/Support/`):**
  - `Notifications/` (`SecurityMessenger`, `SmsGateway`, `FakeSmsGateway`);
  - `Security/SecurityAlerts`.
- **Fix to Prompt 05 code (F-1):** `ResolveTenant` keeps the school resolved for a Livewire update request until it terminates. Before, every school Livewire action ran with no school; it failed closed and never reached another school's data.
- **Config:**
  - `config/alt.php` `auth` block (IMPL-REC values, Q-072);
  - `config/auth.php`: the merged default `web` guard loads nobody;
  - `config/session.php`: Secure, HTTP-only, Lax, encrypted.

Database changes:
- **Central:**
  - removed `users` and `password_reset_tokens`;
  - new: `central_users`, `central_roles`, `central_user_roles`, `central_mfa_factors`, `central_recovery_codes`, `central_login_events` (append-only with triggers), `central_user_sessions`, `central_password_resets`, `devices`, `device_status_history` (append-only), `governance_identity_links`.
- **Tenant:** `users`, `roles`, `user_roles`, `mfa_factors`, `recovery_codes`, `login_events` (append-only), `user_sessions`, `password_resets`.
- **Role tables** are minimal (`requires_mfa`, `admin_level`); Prompt 07 extends them.

Tests (`make test`, exit 0, commit 8aa2d94; outputs in `test-output/`):
- Pest main: **556 passed**, 0 failed, 0 skipped, 3925 assertions; Prompt 06 acceptance: 90 cases.
- Isolation: **68 passed**, 11 of them new in `tests/Isolation/AuthenticationIsolationTest.php`.
- Playwright: **17 passed** (desktop and throttled mobile; axe on the sign-in and enrolment pages).
- PHPStan clean; Pint clean.
- Coverage gate passed: app/Modules 85.3%, app/Support 90.6%, app/Modules/Identity 90.8%.
- `make scan`:
  - Gitleaks: no leaks;
  - composer audit: no advisories;
  - npm audit: 0 vulnerabilities;
  - Trivy: completed.

Acceptance criteria (mapping in `ACCEPTANCE_CHECKLIST.md`):
- AC1: **PASS**, for every D-61 category (`MFA_ROLE_MATRIX.md`).
- AC2: **PASS**.
- AC3: **PASS**.
- AC4: **PASS**.
- AC5: **PASS**.
- AC6: **PASS**. The security review is "Pass with non-blocking findings" after its re-review.

Per-role MFA test matrix: `MFA_ROLE_MATRIX.md`. Nine categories × five checks (refused before MFA, enrolment, challenge, recovery code, admin reset audited): all PASS.

Reviews (details in `REVIEW_RESOLUTION.md`):
- **security-engineer:**
  - first review Fail (S-1: unlimited second-factor guessing across sign-ins; S-2: racy login lockout);
  - re-review **Pass with non-blocking findings**;
  - residual R-1 fixed afterwards.
- **code-reviewer:**
  - first full review Request changes (C-1 = S-1; C-2 incomplete per-role matrix);
  - re-review **Approve with comments**;
  - one early run read no code and was discarded.
- **chief-architect:** **Approve with conditions**. C-1/C-2 documentation is done, so ADR 0009 is Accepted, and ADR 0008 is amended.

External gates honoured:
- **EV-10:** no SMS is ever sent. The fake gateway is bound, and SMS options are hidden outside local/testing.
- No price, term, legal answer or capacity value was introduced. Security SMS is tagged to the platform allocation (D6-3) without any price.

ADRs written:
- 0009-identity-model (Accepted). The prompt names 0008, which is tenancy.
- ADR 0008: §2a amendment.

Deviations / open issues / questions for AfroLandTech:
- **Decisions answered in session:** D6-1 (Q-074), D6-2 (Q-073), D6-3 (Q-057), D6-4 (Q-072/Q-076/Q-078), and D6-5 (S-10, from the security review). All are confirmed when AfroLandTech approves the PR.
- **Deviations from the prompt text:**
  - the tenant session list is `user_sessions`, not `sessions`;
  - reset tokens are in `password_resets`;
  - routes and views live outside `app/` because of the arch tests (N6-6, N6-7).
- **Existing tests adjusted:**
  - the Prompt 04 acceptance tests changed only their import alias;
  - the Prompt 05 AC1 tenant schema list is now derived from the tenant migrations and is still an exact match (N6-2, N6-3). The code review confirmed this is not a weakening.
- **Manual verification §13 is not done.** Enrolling a real authenticator app on a phone needs a person; steps are in `ACCEPTANCE_CHECKLIST.md`. The E2E test does the same with a computed code.
- **Known limitation:** on very slow links, text typed before the page's scripts load is lost (P06-F5, Prompt 09).
- **Follow-ups:** P06-F1 to P06-F17 in `docs/decisions/2026-11-27-prompt-06-decisions.md`, notably:
  - permissions replacing the interim `admin_level` authority (07);
  - activation link (12);
  - real SMS (18);
  - device console (30);
  - alert channel, spraying and timing review (38);
  - trusted proxies and break-glass reset (43).

Next prompt readiness: **yes** for Prompt 07. Prompt 07 must:
- extend (not recreate) the four role tables;
- seed the D-61 role keys;
- replace the `admin_level` authority with segregated permissions before any role gets an `admin_level` or any route reaches device control or link management;
- name its ADR 0010.
