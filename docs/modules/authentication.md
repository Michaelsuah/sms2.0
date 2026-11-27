# Authentication module (`app/Modules/Identity`)

Prompt 06 · ADR 0009 · AUT-01, AUT-02, AUT-03, AUT-04 · §14.6.1, §16.3, §18.3, §18.5, D-61

This page explains how to work with sign-in, two-step login (MFA), sessions and devices. The design and its reasons are in ADR 0009.

## 1. Guards and where users live

| Guard | Who | Users table | Routes | Sign-in page |
|---|---|---|---|---|
| `platform` | AfroLandTech staff | central `central_users` (domain `platform`) | `/platform/*` | `/platform/login` |
| `governance` | Governance officers, Principal (reporting) | central `central_users` (domain `governance`) | `/governance/*` | `/governance/login` |
| `school` | School staff | school `users` (type `staff`) | `/school/*` | `/school/login` (school code) |
| `student` | Students | school `users` (type `student`) | `/school/student/*` | `/school/login` |
| `parent` | Parents/guardians | school `users` (type `parent`) | `/school/parent/*` | `/school/login` |

- Models: `CentralUser` (central) and `SchoolUser` (tenant). Both implement `Contracts\Identity`. `SchoolUser` also implements `HasTenantMembership`: its school is the school that was resolved when the row was loaded.
- The `school` user provider (`Auth\SchoolUserProvider`) loads a user only from the school bound to the session at sign-in (`ResolveTenant::SESSION_KEY`). It returns nothing when another school is resolved.
- There is no default `web` guard you can use: it loads nobody.

## 2. Protecting a new route

Add school, platform or governance pages inside the right group in `routes/identity.php`, or reuse the same chain in your module's routes:

```php
// Platform / governance:
['web', 'auth:platform', 'identity.session:platform', 'identity.device:platform', 'identity.mfa:platform']
// School staff (use 'tenant:subscription' only for pages a Suspended school may still see):
['web', 'auth:school', 'tenant', 'identity.session:school', 'identity.device:school', 'identity.mfa:school']
// Sensitive action (approval, export, MFA reset, role grant): add
'identity.recent:<guard>'
```

`tests/Feature/Identity/RouteProtectionTest.php` fails for any `/platform`, `/governance` or `/school` route that does not authenticate with exactly one guard and run session, device and MFA checks for it. Prompt 07 adds domain role and permission checks on top. MFA is not authorization.

| Middleware | What it does |
|---|---|
| `identity.session:<guard>` (`EnforceSession`) | Signs out a suspended account, an idle session (30 min; 15 when MFA is required), an old session (12 h; 8 h), or a session ended elsewhere |
| `identity.device:<guard>` (`EnsureDeviceAllowed`) | Refuses a Blocked or Revoked device (403, header `X-Alt-Device-Status`) and signs it out; updates device activity |
| `identity.mfa:<guard>` (`EnsureMfa`) | Until the second factor is passed: pages are redirected to enrolment or challenge; anything else gets 403 |
| `identity.recent:<guard>` (`RequiresRecentAuth`) | Asks for password + code if the last confirmation is older than 10 minutes |

All four are Livewire persistent middleware, so they also run on `/livewire/update`. For a Livewire update, `ResolveTenant` keeps the school resolved until the request ends (finding F-1).

## 3. Who must use MFA (D-61)

`Mfa\MfaRequirement::requiredFor($user)`:
- every central identity, always;
- a school identity holding any role with `requires_mfa = true`.

The D-61 school role keys in `config('alt.auth.mfa.d61_school_role_keys')` are forced to `true` on save, and central roles always are. Other users (teachers, students, parents) may enrol voluntarily and are then challenged at every sign-in. Nobody can remove their own factor. Only `Admin\IdentityAdministration::resetSecondFactor($actor, $target, $reason)` does that, and only for another administrator's account in the same domain and school, at the same or a lower level.

## 4. Configuration (`config/alt.php` → `auth`)

All values are platform defaults labelled IMPL-REC (Q-072). Schools may only make them stricter.

| Key | Default |
|---|---|
| `password.min_length` / `breach_check_remote` | 10 / on (`ALT_PASSWORD_BREACH_REMOTE`) |
| `reset.expire_minutes` | 30 |
| `mfa.recovery_codes` / `totp_window` / `sms_code_ttl_minutes` / `max_attempts` | 10 / ±1 step / 10 / 5 |
| `session.idle_minutes` / `absolute_minutes` | 30 / 720 |
| `session.privileged_idle_minutes` / `privileged_absolute_minutes` | 15 / 480 |
| `session.recent_auth_minutes` | 10 |
| `lockout.delay_after` / `delay_base_seconds` / `delay_max_seconds` | 3 / 2 / 60 |
| `lockout.account_threshold` / `ip_threshold` / `lock_minutes` | 5 / 20 / 15 |
| `school.parent_phone_login` | off (`ALT_PARENT_PHONE_LOGIN`) |

Cookies: `config/session.php` forces HTTP-only and SameSite=Lax. `Secure` is on everywhere except `local` and `testing`, and payloads are encrypted by default.

## 5. Devices

The browser creates `alt.installation_id` (UUID v4) in `localStorage` (`resources/js/device.js`) and sends it with sign-in. The server registers it in the central `devices` table with only the §14.6.1 fields (`Device::COLUMNS`) and the user's `opaque_ref`. Use `Admin\DeviceControl::block|unblock|revoke($platformUser, $device, $reason)`; the console arrives in Prompt 30.

## 6. Messages and alerts

- `App\Support\Notifications\SecurityMessenger`: email through Laravel mail; SMS through `SmsGateway`, which is `FakeSmsGateway` until Prompt 18 (no real SMS is sent). Billing tag `platform_security` (Q-057).
- `App\Support\Security\SecurityAlerts`: lockouts raise `security.login_lockout` (log plus platform audit) until Prompt 38.

## 7. Creating accounts

```bash
make artisan cmd="identity:create-user platform --email=admin@example.org --name='First Admin'"
make artisan cmd="identity:create-user school --school=ABC123 --username=mkollie --name='Musu Kollie' --role=school_administrator"
```

The password is typed (hidden) or piped with `--password-stdin`; it is never a command option. Roles must exist (seeded in Prompt 07).

## 8. Tests

- Acceptance: `tests/Acceptance/Prompt06/`.
- Isolation: `tests/Isolation/AuthenticationIsolationTest.php`.
- Feature: `tests/Feature/Identity/`.
- E2E: `tests/e2e/auth-mfa.spec.ts`.
- Fixtures: `tests/Fixtures/Identity/Identities.php` provisions real schools with a school code, creates identities with roles and drives the real Livewire screens. Use `Identities::fresh()` between HTTP requests so the user is reloaded through its provider.
