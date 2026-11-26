# PROMPT 06 — Authentication, mandatory MFA, sessions and device registration

## 1. Purpose
Implement identity and authentication for all four domains. That includes mandatory, server-enforced MFA for the D-61 roles, session security, login history and lockout, password policy and reset, and PWA/browser device registration at sign-in.

## 2. Architecture sections to review
§16.1, §16.1.1, §16.2 (last bullet), §16.3, §18.3, §18.5 (MFA, session security, rate limiting), §14.6.1 (device registration data), §22.1 (MFA settings platform-standard), D-61, §33.6 (MFA must-pass item).

## 3. Implementation objectives
Authentication that is secure by default. A user holding any D-61 role (platform staff, governance officers, school administrators including Principals, finance, payroll and HR users) cannot reach anything until a second factor is enrolled and verified.

## 4. Detailed tasks
1. **ADR `0008-identity-model`.**
   - **Platform and governance identities** live in the central DB (`central_users`). AfroLandTech staff and governance officers.
   - **School identities** live in each tenant DB (`users`). Staff, students and parents.
   - **Principal dual role:** a tenant user linked to a central governance identity through a verified link record. Domain switch is explicit and audited (§16.3).
   - **How school users log in.** Options:
     - (a) school subdomain or custom domain resolving the tenant
     - (b) a school-code field on a common login page

     Recommend (b) for launch simplicity with optional (a) later, and record the choice. Never reveal whether a school code or username exists.
   - Students and parents are tenant users with their own guards. Phone-number login for parents is optional and configurable, and uses the same protections.
2. **Guards and routes.** Separate guards and route prefixes per domain: `/platform/*` (central), `/governance/*` (central), `/school/*` (tenant), `/` and `/verify/*` (public). Login pages per domain.
3. **Password policy and reset.**
   - Minimum length 10 and breach-list check (Laravel `Password::uncompromised()`; offline-safe fallback when the network is unavailable).
   - Reset tokens: single use, 30-minute expiry, and identical responses whether or not the account exists.
   - Reset by email, or by SMS through the Notification Engine stub. The real SMS adapter comes in Prompt 18, so ship a Fake now.
4. **MFA (D-61).**
   - TOTP (RFC 6238) with QR enrolment; the secret is stored encrypted.
   - SMS OTP fallback is allowed only where a smartphone isn't available. It is configurable per user by an administrator and goes through the Notification Engine (Fake until Prompt 18).
   - Recovery codes: 10, shown once, stored hashed, single-use.
   - Middleware `EnsureMfa`: if the user holds any role flagged `requires_mfa` in the permission catalog (role flags seeded in Prompt 07; define the flag mechanism now), redirect to enrolment or challenge, and reject every other route with 403 until verified.
   - MFA can't be disabled by the user or the school for these roles (§22.1).
   - Second-factor reset can only be done by another authorized administrator, never self-service. It needs a reason and is audited.
   - Remember-device is **not** allowed for D-61 roles.
5. **Sessions (§18.5).**
   - Secure, HTTP-only, SameSite=Lax cookies.
   - Idle timeout 30 min and absolute 12 h by default; privileged roles 15 min idle and 8 h absolute. Values are platform configuration.
   - Re-authentication (password plus MFA) for sensitive actions: a `RequiresRecentAuth` middleware with a 10-minute window.
   - A "log out other sessions" action and a session list per user.
6. **Login history and lockout (§18.3).**
   - `login_events`: user, time, outcome, IP hash, user-agent summary, device installation ID.
   - Progressive delay, then a 15-minute lockout after repeated failures per account and per IP.
   - Alert to the security monitoring stub (Prompt 38) on bursts.
7. **Device registration (§14.6.1, AUT-04).**
   - On first sign-in the client generates a random installation ID (UUID v4, kept in IndexedDB/localStorage). This ID is not a secret.
   - The server registers it in the **central** `devices` registry: installation_id, opaque user reference (never a name; resolvable to the user only through the school's own database, so that the audited name lookup of §14.6.1 is possible), tenant, device type, OS and browser versions, PWA/browser mode, app version, first_seen, last_activity, active days and sessions (§14.6.1), status (Active, Blocked, Revoked) and status history.
   - Do **not** collect IMEI, serials, phone numbers, contacts or precise location.
   - Blocked or Revoked devices are rejected at the next contact. The console comes in Prompt 30; enforcement exists now.
8. **Account suspension.** Account suspension is a separate control from device blocking (§14.6.3).
9. **UI.** Simple Livewire login, MFA enrolment and challenge screens using provisional styling. Prompt 09 restyles them. All copy is plain language (§30.3).

## 5. Required Claude Code agents
identity-access-specialist (lead), security-engineer (mandatory review), laravel-backend-engineer, qa-automation-engineer, code-reviewer.

## 6. Required skills
auth-mfa-authorization, laravel-security, tenancy-isolation, pest-testing, data-privacy.

## 7. Required external tools
Laravel Fortify (or a custom equivalent chosen in the ADR), a TOTP library (e.g. pragmarx/google2fa), Playwright.

## 8. Expected files and deliverables
Guards and auth configuration, central and tenant user migrations, MFA tables, the `EnsureMfa` and `RequiresRecentAuth` middleware, device registration endpoint and middleware, login event logging, ADR 0008, `docs/modules/authentication.md`.

## 9. Database changes
- Central: `central_users`, `central_mfa_factors`, `central_recovery_codes`, `central_login_events`, `devices`, `device_status_history`, `governance_identity_links`.
- Tenant: `users`, `mfa_factors`, `recovery_codes`, `login_events`, `sessions` (if DB-backed).

## 10. Security requirements
- MFA secrets are encrypted; recovery codes are hashed.
- No user enumeration on login, reset or school-code lookup.
- Rate limits on all auth endpoints.
- CSRF is on.
- No credentials in local storage.
- Device data is minimised.
- Every auth event is audited.

## 11. Tenant isolation requirements
- School users authenticate only into their own tenant. A session cookie issued for tenant A is rejected under tenant B.
- Device registry rows reference users opaquely.
- Isolation tests: a user of A cannot authenticate with A's credentials against school code B; a session cannot be replayed across tenants.

## 12. Automated tests
- For **each** D-61 role category: access refused before MFA, enrolment flow, challenge, recovery-code use, admin-performed reset with audit (§33.6).
- Optional MFA for teachers works and can be skipped.
- Lockout and progressive delay.
- Reset token expiry and single use.
- Enumeration-safe messages.
- Session timeouts with time travel.
- Re-auth for sensitive actions.
- Device registration fields: no prohibited data.
- Blocked device rejected.
- Playwright: login and MFA enrolment E2E on desktop and mobile.

## 13. Manual verification
Enrol TOTP with a real authenticator app. Try to open a platform page before completing MFA and confirm it is denied.

## 14. Acceptance criteria
- AC1: Login refused server-side without a verified second factor for every D-61 role (§33.6).
- AC2: Recovery codes and audited admin reset work; no self-service MFA disable.
- AC3: Lockout, reset and session rules pass their tests.
- AC4: Device registration stores only §14.6.1 fields; blocked devices are rejected.
- AC5: Cross-tenant authentication isolation tests pass.
- AC6: Security review passed.

## 15. Dependencies on previous prompts
05 Passed.

## 16. Conditions before proceeding
None.

## 17. Documentation updates
Authentication module doc, ADR 0008, a user quick guide "Setting up two-step login", CHANGELOG and the register.

## 18. Final report requirements
Protocol section D, plus a per-role MFA test matrix.
