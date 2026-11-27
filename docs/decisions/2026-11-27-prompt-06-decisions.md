# Prompt 06 — decisions and follow-ups (27 November 2026)

Written by Claude Code from AfroLandTech's answers in the Prompt 06 session. **Status:** the answers were given in the session; they are confirmed when AfroLandTech approves the Prompt 06 pull request.

## Decisions taken in the session

| ID | Question | Answer (AfroLandTech, 27 Nov 2026) | Effect |
|---|---|---|---|
| D6-1 | **Q-074**: accounts across schools and domains; how the school is chosen at sign-in | **Per-school identity + school code** (recommended) | School staff, students and parents are identities in their school's own database, one per person per school. Platform staff and governance officers are central identities. The Principal's governance identity is linked to the school account by a verified link record; the domain switch is explicit and audited. Schools sign in on one page with a school code, which never reveals whether a code or username exists. Subdomain sign-in may be added later (Prompt 33). ADR 0009 §1–§2 |
| D6-2 | **Q-073**: MFA edges (VP, Registrar, custom roles); who resets whose second factor | **By permission** (recommended) | MFA is required when a role is flagged `requires_mfa`. The D-61 baseline roles (incl. Vice Principal Academics) are always flagged; Prompt 07 flags any role holding a privileged permission. Every central identity always requires MFA. Resets only by a different administrator of the same domain (and school) at the same or a higher level, with a reason, audit and a notice to the user. Registrar and clinic/welfare leads are **not** added to D-61 (that would be a new product decision). ADR 0009 A1, A8 |
| D6-3 | **Q-057**: who pays for security SMS (MFA fallback, reset) | **Platform allocation** (recommended) | Security SMS carries the billing tag `platform_security` and is never charged to or blocked by a school's balance. No SMS is sent until the Notification Engine and provider adapter exist (Prompt 18, EV-10); a fake gateway is bound. No price was invented. ADR 0009 A5 |
| D6-4 | **Q-072, Q-076, Q-078**: numeric security values; school device control; re-authentication list; IP handling | **Accept all** (recommended) | Values are `config('alt.auth.*')` defaults labelled IMPL-REC that AfroLandTech may change; schools only tighten (§22.1). Values: idle/absolute 30 min/12 h, privileged 15 min/8 h; re-authentication 10 min; password ≥ 10 + breach check; reset token 30 min single use; 10 recovery codes; progressive delay after 3 failures, 15-minute lock at 5 per account or 20 per IP. Re-authentication for approvals, exports, MFA resets, role grants. IPs only as keyed hashes. School-side device revoke is a separate permission (Prompt 07) |
| D6-5 | **S-10** (security review): whoever first signs in with a new or just-reset privileged account's password can register their own authenticator | **Notify now, activation link in Prompt 12** (recommended), answered in the session on 27 Nov 2026 | Now: a pending set-up is bound to the session that started it (another session gets a new secret); completing set-up notifies the owner and is audited (ADR 0009 A18a). Prompt 12: one-time activation link for new and reset privileged accounts (P06-F11) |

### Exact wording of the answered options (architecture review C-1)

- **D6-1, Principal (§16.3).** §16.3 says "a user account can hold roles in more than one domain ... (the Principal holds school and governance roles)". The option AfroLandTech chose implements this as **two linked identities**: a school account in the school's database and a central governance account, joined by a verified link record. It is not one row holding roles in both domains. The reason is §9.2: school identities stay in the school database. The behaviour required by §16.3 is kept: one person, explicit switch, audited. After a switch only the destination identity is signed in, so every move between domains is an explicit, audited switch (architecture review A-5).
- **D6-2, reset authority.** The option chosen said, word for word: "Resets are done only by a different administrator who holds the reset permission in the same domain and is at the same or a higher level, with a reason, an audit record and a notice to the user." The code implements **same or higher** (`>=`). The Q-073 safe default in `open-questions.md` said "higher-level"; the approved answer supersedes it.


## Implementation notes (no AfroLandTech decision needed)

| ID | Note |
|---|---|
| N6-1 | ADR numbering: Prompt 06 names the ADR `0008-identity-model`; 0008 is tenancy (Prompt 05), so it is ADR 0009 |
| N6-2 | Prompt 04 acceptance tests: only the import changed (`App\Modules\Identity\Models\CentralUser as User`) because `App\Models\User` was removed (P04-F5). No assertion changed |
| N6-3 | Prompt 05 AC1 test: the expected school tables were a fixed list of the Prompt 05 schema (3 tables + migrations) and the migration count a fixed 3. They are now derived from `database/migrations/tenant`, so the check stays exact (`toBe`, not a subset) as prompts add tables. The Prompt 05 baseline tables are still asserted explicitly |
| N6-4 | **Finding F-1 (Prompt 05 latent defect, fixed here).** Livewire runs persistent middleware as a pipeline that ends before the component action, so `ResolveTenant`'s wrapped resolution was already closed when a school Livewire action ran. It failed closed (no school database at all), never another school's data. `ResolveTenant` now keeps the school resolved for a Livewire update until the request terminates, and refuses a different school in the same request. Test: `tests/Isolation/AuthenticationIsolationTest.php`; E2E school enrolment |
| N6-5 | The role tables (`central_roles`, `central_user_roles`, `roles`, `user_roles`) are created by Prompt 06 in minimal form (key, name, `requires_mfa`, `admin_level`). Prompt 07 extends them instead of creating them (ADR 0009 A2) |
| N6-6 | Prompt 06 §9 names a tenant `sessions` table "if DB-backed". The session store stays Redis; the session list is the school's `user_sessions` (central: `central_user_sessions`), which works with any store. Password reset tokens are `password_resets` / `central_password_resets` (own single-use tokens, not Laravel's broker) |
| N6-7 | Module routes are in `routes/identity.php` and views in `resources/views/identity/`. Files under `app/` are autoloaded by the arch tests and Blade files there would count as PHP files without strict types |
| N6-8 | Laravel merges its default `web` guard and `users` provider into `config/auth.php`. Both are overridden to load nobody (fail closed) |
| N6-9 | The remote breach-list check is off in the test stack (`ALT_PASSWORD_BREACH_REMOTE=false`); `PasswordBreachCheckTest` fakes the service. No test depends on the internet |

## Follow-ups carried to later prompts

| ID | Follow-up | Prompt |
|---|---|---|
| P06-F1 | Extend the four role tables; seed the D-61 baseline role keys in `config('alt.auth.mfa.d61_school_role_keys')`; derive `requires_mfa` from privileged permissions (Q-073) | 07 |
| P06-F2 | Replace the interim `admin_level` authority in `IdentityAdministration`, `DeviceControl` and `DomainSwitch` with permissions (identity management, device control, governance link management); school-side device control permission (Q-076) | 07 |
| P06-F3 | Add `identity.recent` to approvals, exports and role grants as they are built (Q-078) | 07+ |
| P06-F4 | Screens for administrators: reset second factor, suspend/reinstate, unlock, allow SMS fallback, view login history (actions exist; HTTP endpoint for reset/suspend/reinstate exists) | 07/12 |
| P06-F5 | Restyle the identity screens; make forms usable when typed into before scripts load on slow links (the E2E test waits for Livewire) | 09 |
| P06-F6 | First School Administrator account with forced MFA enrolment and invitation | 12 |
| P06-F7 | Rebind `SecurityMessenger`/`SmsGateway` to the Notification Engine and the real SMS adapter (EV-10) | 18 |
| P06-F8 | Device console; notify the school on platform block/revoke (D-42); 12-month anonymisation (D-41); audited owner-name lookup (§14.6.1, Q-005) | 30 |
| P06-F9 | Rebind `SecurityAlerts` to real alerting; review every numeric default; retention of login events and session rows | 38 |
| P06-F11 | D6-5: one-time activation link required for the first MFA set-up of new and reset privileged accounts (invitation flow) | 12 |
| P06-F12 | Production trusted proxies and trusted hosts (security review S-12): without them lockout is global or IPs are spoofable behind a proxy | 43 |
| P06-F13 | Break-glass second-factor reset for the last Super Administrator and the first governance administrator, never self-service (architecture C-8) | 38/43 |
| P06-F14 | Re-review `ResolveTenant`'s Livewire branch before adopting a long-running runtime such as Octane (architecture A-3) | 39 |
| P06-F15 | Review the per-IP counter trade-off (successful sign-ins release IP slots, so spraying with one valid account is not stopped per IP; per-account limit holds) and consider a per-IP failure-only counter or longer repeated locks (code re-review N-1, security re-review R-1 note) | 38 |
| P06-F16 | An unknown school code answers faster than a known one (no school database is opened); equalise or accept (code review C-10 nit) | 38 |
| P06-F17 | Close the D6-5 residual (security re-review R-2): someone with the password can replace the owner's pending set-up until the activation link exists | 12 |
| P06-F10 | Per-school configuration of parent phone sign-in and tighter (never looser) security values (§22.1) | 12/school settings |
