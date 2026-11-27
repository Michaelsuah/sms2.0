# Prompt 06 — requirement verification (/verify-requirements 06)

Source: `planning/requirements-analysis/REQUIREMENTS_CATALOGUE.md`; traceability rows updated in `docs/traceability/TRACEABILITY_MATRIX.md`.

| ID | Requirement (short) | Status | Code | Tests | Remaining work (owner) |
|---|---|---|---|---|---|
| AUT-01 | Password policy, reset flow, login history, failed-login lockout and alerting; rate limiting; enumeration-safe | **Done** | `app/Modules/Identity/Login/*`, `Passwords/*` | AC3, `PasswordBreachCheckTest`, `SecurityReviewFixesTest` | Real alert channel (Prompt 38, P06-F9); production trusted proxies (Prompt 43, P06-F12) |
| AUT-02 | Mandatory server-enforced MFA for D-61 roles; TOTP + SMS fallback; recovery codes; reset only by another admin, audited | **Partial** | `Mfa/*`, `Http/Middleware/EnsureMfa.php`, `Admin/IdentityAdministration.php` | AC1, AC2, `MFA_ROLE_MATRIX.md`, `SmsFallbackTest`, E2E | SMS delivery only through the fake gateway until the Notification Engine and the Orange adapter (Prompt 18, **EV-10**): fallback is offered only where delivery works. Seeding of role keys and permission-derived flags (Prompt 07, P06-F1/F2). Activation link for first set-up (Prompt 12, D6-5). The §33.6 MFA must-pass item passes for every category |
| AUT-03 | Session security, timeouts (shorter for privileged), re-auth, session list, log out others | **Done** | `Http/Middleware/EnforceSession.php`, `RequiresRecentAuth.php`, `Sessions/*`, `config/session.php` | AC3, `SecurityReviewFixesTest` (S-11) | Re-auth on approvals/exports/role grants as those are built (Prompt 07+, P06-F3) |
| AUT-04 | Device registration with only §14.6.1 fields; opaque user reference; status history; blocked/revoked | **Partial** | `Devices/*`, `Http/Middleware/EnsureDeviceAllowed.php`, `resources/js/device.js` | AC4, `DeviceDataTest`, E2E | Console, school notice (D-42), 12-month anonymisation (D-41), audited owner-name lookup (Prompt 30, P06-F8) |
| TEN-03 (P05-F1) | School identity implements tenant membership | **Closed (follow-up)** | `Models/SchoolUser.php`, `Auth/SchoolUserProvider.php` | AC5, `AuthenticationIsolationTest` | — |
| P04-F5 | Redesign `users`; remove the `App\Models\User` arch exception | **Closed** | `Models/CentralUser.php`, `SchoolUser.php`; migration `2026_11_27_100000` | `tests/Arch/ModuleModelsTest.php` (no exception), `CentralTableAllowListTest` | — |
| AUZ-01 (groundwork) | Four domains with own guards and route groups; explicit audited domain switch | **Partial (groundwork)** | `config/auth.php`, `routes/identity.php`, `Admin/DomainSwitch.php` | `RouteProtectionTest`, `DomainSwitchTest` | Permission catalogs, domain role checks, menus (Prompt 07) |
| AUZ-02 (part) | Account suspension | **Partial** | `Admin/IdentityAdministration.php` | AC4 (suspension separate) | Screens and permission (Prompts 07/12) |
| SEC-01 (part) | MFA secrets encrypted | **Done for MFA secrets** | `MfaFactorRecord` (`SensitiveEncrypted`) | `tests/Arch/SensitiveFieldsTest.php` | — |
| SEC-03 (part) | Rate limiting and enumeration protection on login and reset | **Done for login/reset** | `LoginThrottle`, `PasswordResets`, Livewire limits | AC3, `SecurityReviewFixesTest` | Other public endpoints in their prompts |

External gates honoured: **EV-10** (no Orange agreement): no SMS is sent, the fake gateway is bound and SMS options are hidden outside local/testing. No price, term or capacity value was introduced. Security SMS is tagged to the platform allocation per D6-3 without any price.
