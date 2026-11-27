# Prompt 06 — Independent security review (authentication, mandatory MFA, sessions, device registration)

- **Reviewer:** security-engineer (independent review, Prompt 06 AC6; governance rule 9)
- **Date:** 27 November 2026
- **Change reviewed:** commit `6d37c4e` on `prompt/06-authentication-mfa` (`git diff main...HEAD`, 143 files)
- **Authority:** architecture v1.4: §18.3, §18.5 (D-61 MFA row), §14.6.1, §14.6.3, §16.3, §18.1, §9.2. ADR 0009 (A1–A19). AfroLandTech answers Q-057, Q-072, Q-073, Q-074, Q-076, Q-078.
- **Requirements:** AUT-01, AUT-02, AUT-03, AUT-04, SEC-01, SEC-03, SEC-04, SEC-10, TEN-03

## Verdict

**Fail.** Two blocking findings: **S-1** and **S-2**. Both let an attacker get past the brute-force protections that §18.3 and §18.5 require. **S-1 defeats D-61 for any account whose password is known**, which is exactly the case MFA exists for. Both fixes are small and local. Once they are fixed and covered by tests, the rest of the change can pass with the non-blocking findings tracked to closure.

What I checked and found sound (no finding):

- MFA ordering. `auth → tenant → identity.session → identity.device → identity.mfa` is on every signed-in route except enrolment, challenge and logout (RouteProtectionTest enforces this).
- Livewire persistence. All four identity middleware are persistent. Livewire 4.4.10 `Utils::applyMiddleware` throws `HttpResponseException` when a persistent middleware short-circuits, so the 403/redirect from `EnsureMfa` does stop the action. The route context in the snapshot memo is checksum-protected.
- Locked guard and side properties. `side` and `guard` are `#[Locked]`, so a client cannot change them.
- Sign-in sessions. The session is regenerated at sign-in. A browser bound to a different school gets a full invalidation. Logout and forced sign-outs invalidate the session and rotate the CSRF token.
- Session binding. `SchoolUserProvider` loads users only from the school bound to the session, and returns nothing under a different active school. The AC5 isolation tests pass.
- Generic failure message. Unknown school code, unknown account and wrong password all give the same message, with a dummy hash check on every path.
- Secret storage. TOTP secrets are encrypted with `SensitiveEncrypted`. Recovery codes (about 50 bits), SMS codes and reset tokens (48 characters, `Str::random`) are stored only as purpose-keyed HMAC-SHA256. Recovery-code and reset-token consumption are atomic, conditional updates.
- No credentials in the browser. The Livewire state never holds the password. The only browser-storage value is the installation UUID.
- Device data. The registry holds exactly the §14.6.1 columns (tested against the schema). The user agent is reduced to major versions. Users are referenced only by `opaque_ref`.
- No remember-me. Remember-me is not possible on any guard.
- Cookies. Session cookies are HttpOnly and SameSite=Lax (not configurable), Secure outside local and testing, and the payload is encrypted by default.
- Seeded credentials. `E2eIdentitySeeder` refuses to run outside `testing`. `DatabaseSeeder` seeds no identities.
- Fake SMS gateway. `FakeSmsGateway` logs only the purpose and billing tag, never the number or the text.

Scans and tests (run in Docker, compose project `sms20-secrev` to avoid colliding with a concurrent test stack):

- `php artisan test tests/Acceptance/Prompt06 tests/Feature/Identity tests/Isolation/AuthenticationIsolationTest.php tests/Unit/Identity`: **106 passed (1020 assertions)**.
- `scripts/scan.sh gitleaks`: no leaks.
- `composer audit --locked`: no advisories.
- `npm audit --omit=dev`: 0 vulnerabilities.
- Trivy was not run (outside the scope of this diff).

---

## Findings

### S-1: Second-factor codes can be guessed without limit (D-61 bypass for a known password)

- **Severity: Blocking.** §18.5 (D-61; "rate limiting & enumeration protection"), §18.3 (lockout/alerting), AUT-02, SEC-03.
- **Where:**
  - `app/Modules/Identity/Livewire/MfaChallenge.php:73`
  - `app/Modules/Identity/Livewire/MfaEnrol.php:88`
  - `app/Modules/Identity/Livewire/ConfirmIdentity.php:49`
  - `app/Modules/Identity/Sessions/AuthSession.php` (`countMfaFailure`)
  - `app/Modules/Identity/Login/Authenticator.php:98`
- **Problem.** The only limit on wrong second-factor codes is `mfa_attempts`, and that counter lives in the session. After 5 wrong codes the session is signed out, nothing more. Three things make this ineffective:
  1. **A new sign-in resets the counter.** `AuthSession::begin` sets `mfa_attempts = 0`.
  2. **The password step clears the account throttle.** `throttle->clear($accountKey)` runs when the password is correct, and MFA failures never feed `LoginThrottle`.
  3. **The counter can be raced.** It is a read-modify-write on the session. Concurrent Livewire `verify` calls in one session all read the same value and the last write wins.

  There is no per-identity counter, no lock and no `SecurityAlerts` raise for MFA failures. The `MFA_FAILED` login events are written but nothing acts on them.
- **Exploit.** The attacker has a phished or reused password for a Principal, bursar or platform admin. They loop: sign in (password accepted, counter reset), send 5 codes (or N in parallel), get signed out, sign in again. With `totp_window = 1`, three TOTP codes are valid at any moment (plus a pending SMS code if the SMS fallback is allowed). Each guess therefore succeeds with probability about 3×10⁻⁶. About 330,000 guesses is roughly 66,000 sign-ins. A single script does that in hours. Spreading it over IPs keeps the attacker under the per-IP lock, and the per-IP lock only counts password failures anyway. Recovery codes (about 50 bits) are not practically guessable, but they share the same unlimited counter.
- **Fix.**
  - Add a persistent, per-identity second-factor failure counter, independent of the session:
    - atomic `Cache::increment`/`RateLimiter::hit` under a key from `Keyed::hash` on the identity ID and guard, or a column on the factor;
    - after `max_attempts` failures inside a window, refuse all second-factor verification for that identity for `lock_minutes`, whatever the session;
    - raise `SecurityAlerts::raise('mfa_lockout', …)`.
  - Do not reset this counter at the password step. Reset it only on a successful second factor.
  - Invalidate a pending SMS code after the lock or after N wrong tries.
  - Add tests:
    - (a) sign-in, 5 wrong codes, sign-in again, the 6th wrong code is refused as locked;
    - (b) a correct code during the lock is refused;
    - (c) the alert is raised;
    - (d) `ConfirmIdentity` and `MfaEnrol::confirmSms` share the same counter.

### S-2: The login lockout can be bypassed with concurrent attempts

- **Severity: Blocking.** §18.3 ("lockout/alerting on repeated failures"), §18.5, AUT-01, SEC-03, ADR 0009 A11.
- **Where:** `app/Modules/Identity/Login/LoginThrottle.php`: `retryAfter()` (line 30 onward) and `fail()` (line 55 onward, `cache->put` at line 76).
- **Problem.** `fail()` reads the counter with `cache->get`, increments it in PHP and writes it back with `cache->put`. `retryAfter()` is checked before a bcrypt verification that takes about 100 ms. Concurrent attempts therefore all pass `retryAfter()`, all run `hasher->check`, and all write `count = n+1` (lost updates). Login is a Livewire action, so the route-level `throttle` middleware is not on this path. The in-code throttle is the only control, which makes this gap matter.
- **Exploit.** Send waves of W parallel sign-in requests for one account. W is bounded only by the PHP-FPM worker count. Each wave raises the stored count by about 1, not W. The account reaches the 5-failure lock after about 5 waves, which is about 5·W guesses instead of 5 (for example, 150 with 30 workers). The per-IP counter (threshold 20) has the same defect.
- **Fix.**
  - Use atomic counters. Either use `RateLimiter::hit()` / `Cache::increment()` (Redis `INCR`) for the count and `Cache::add` for the lock marker, or wrap read-modify-write in `Cache::lock($key)->block(…)`.
  - Make `retryAfter` and the reservation of the attempt one atomic step: increment first ("reserve"), then verify the password, then roll back on success.
  - Add a test that simulates interleaving, for example by calling `fail()` from two "requests" that both read state before either writes. The minimum is a unit test proving the counter uses an atomic primitive.

### S-3: Livewire branch of `ResolveTenant` skips the school status gate when the same school is already open

- **Severity: Non-blocking (latent).** It becomes exploitable once a Livewire component sits on a normal `tenant` route (Prompts 07/09 onward). Must be fixed before then. §13.5, §18.1, TEN-03, ADR 0009 A18 (finding F-1).
- **Where:** `app/Modules/Tenancy/Http/Middleware/ResolveTenant.php:69-80`.
- **Problem.** One `/livewire/update` request can carry several component snapshots, each with its own original route. The first snapshot activates the school with its purpose. For example, `tenant:subscription` from `/school/mfa/enrol` opens the school as `SubscriptionOnly`, which a Suspended school passes. For each later snapshot of the same school, the `elseif` branch only compares the tenant IDs. Its purpose (`Request`) is never checked against the school's status. The non-Livewire path (`resolver->run`) does re-check status for the same school.
- **Exploit.** A staff member of a Suspended school takes a snapshot of an identity screen (allowed under subscription-only access). They batch it with a snapshot of any normal-route component. Livewire snapshots do not expire, so the second snapshot can be one obtained before the suspension. The normal-route action then runs in the suspended school, which bypasses §13.5.
- **Fix.**
  - When `$active` names the same school, re-check `$purpose->allowsTenant($tenant->status)` (fresh status) and abort 403 on failure. Alternatively, reject a batch whose snapshots need different purposes.
  - Add an isolation test that batches a subscription-route snapshot with a normal-route snapshot for a Suspended school and expects 403.

### S-4: TOTP and SMS code replay race

- **Severity: Non-blocking.** §18.5, ADR 0009 A4.
- **Where:**
  - `app/Modules/Identity/Mfa/SecondFactor.php:114-123` (TOTP `verify`, then `forceFill([...])->save()`)
  - `app/Modules/Identity/Mfa/SecondFactor.php:verifySms`
- **Problem.** The replay check reads `last_used_timestep`, verifies the code, then saves. Two concurrent requests with the same code both pass. That covers a real-time phishing relay, or a shoulder-surfed code used in parallel with the owner. The SMS code is cleared the same non-atomic way.
- **Fix.**
  - TOTP: use a conditional update, `->where(fn ($q) => $q->whereNull('last_used_timestep')->orWhere('last_used_timestep', '<', $step))->update([...])`, and accept only when exactly 1 row changed.
  - SMS: `->where('pending_code_hash', $hash)->update([... null ...]) === 1`.
  - Add a test that the second claim of the same step fails.

### S-5: Default guard is `platform` (fails open towards the most privileged domain)

- **Severity: Non-blocking.** §16.3, ADR 0009 §1 ("fail closed").
- **Where:** `config/auth.php:20`.
- **Problem.** Any code without an explicit guard resolves the platform guard. That includes `auth()->user()`, `$request->user()`, `Gate::allows`, `@auth` and policies on routes without `auth:<guard>` middleware: public pages, the login pages, future `/verify/*` and Livewire components there. A browser signed in as platform staff would then be treated as "the user" in a public or school context. The ADR says the merged `web` guard was made to load nobody for this reason, but the default does not use it.
- **Fix.** Set `'defaults' => ['guard' => 'web']` (the provider that loads nobody). Every authenticated route already calls `shouldUse()` through `auth:<guard>`. Add a test that `auth()->user()` is null on a public route while a platform session exists.

### S-6: D-61 flag relies on a model event; interim administrators are not forced to use MFA

- **Severity: Non-blocking.** Fix together with Prompt 07. §18.5 (D-61), §22.1, Q-073, ADR 0009 A1/A8.
- **Where:**
  - `app/Modules/Identity/Models/Role.php:28-33`
  - `app/Modules/Identity/Mfa/MfaRequirement.php` (`requiredFor`)
  - `app/Modules/Identity/Admin/IdentityAdministration.php:36`
- **Problem.**
  - (a) `requires_mfa` is forced true only in the Eloquent `saving` event. A query-builder update, raw SQL or a future bulk-import path (`Role::query()->update(['requires_mfa' => false])`) bypasses it, and `MfaRequirement::requiredFor` trusts the stored column. §18.5 says neither the user nor the school can switch MFA off.
  - (b) The interim authority to reset someone's second factor, suspend or reinstate is "holds a role with `admin_level`". A school role with an `admin_level` but a key outside the D-61 list is not flagged `requires_mfa`. Its holder can reset privileged users' MFA without ever having MFA, and `RequiresRecentAuth` then asks only for a password.
- **Fix.**
  - In `requiredFor`, also return true when the user holds a role whose key is in `d61_school_role_keys` or whose `admin_level` is not null (decided at read time, not from the stored flag).
  - Force `requires_mfa = true` in `Role::saving` when `admin_level !== null`.
  - Optionally add a DB check or trigger in Prompt 07.
  - Add tests for a bulk update, and for an admin-level role outside the D-61 keys.

### S-7: IP addresses stored as unkeyed SHA-1 in rate-limiter keys

- **Severity: Non-blocking.** Q-078 ("IPs only as keyed hashes"), SEC-10, ADR 0009 A11 ("cache stores keyed hashes only").
- **Where:**
  - `app/Modules/Identity/Livewire/ForgotPassword.php:48`
  - `app/Modules/Identity/Livewire/ResetPassword.php:50`
- **Problem.** `sha1(request()->ip())` is not keyed. The whole IPv4 space can be reversed from Redis keys in seconds.
- **Fix.** Use `Keyed::hash('throttle_ip', $ip)` (or `Keyed::ip`). Extend the existing log-redaction test or the throttle test to check the cache keys.

### S-8: Abuse of messages to a victim (reset and MFA SMS) and cost on the platform SMS allocation

- **Severity: Non-blocking.** §18.5 (rate limiting), Q-057 (security SMS on the platform allocation), SEC-03.
- **Where:**
  - `app/Modules/Identity/Livewire/ForgotPassword.php:48-57`
  - `app/Modules/Identity/Livewire/MfaChallenge.php:46-57`
  - `app/Modules/Identity/Livewire/MfaEnrol.php:59-70`
- **Problem.** Password-reset requests are limited only per IP (5 per minute). Nothing limits them per account or per destination. With many IPs, an attacker can send an unbounded stream of reset emails or SMS to one person, and each request also invalidates the previous token. The MFA "send SMS" action allows one SMS per minute per identity indefinitely, before MFA is passed (1,440 a day per account with a known password). The cost falls on the platform security SMS allocation (Q-057).
- **Fix.**
  - Add a per-identity or per-destination limit, for example 3 reset messages per hour and 10 per day, keyed on `Keyed::hash` of the identity ID. Keep the response identical.
  - Add a daily cap on MFA SMS per identity, plus an alert.

### S-9: Unvalidated `url.intended` targets

- **Severity: Non-blocking (defence in depth).** §18.5, SEC-03.
- **Where:**
  - `app/Modules/Identity/Http/Middleware/RequiresRecentAuth.php:30`
  - `app/Modules/Identity/Livewire/MfaChallenge.php:96`
  - `app/Modules/Identity/Livewire/ConfirmIdentity.php:64`
- **Problem.**
  - For non-page requests, `RequiresRecentAuth` stores `url()->previous()`, which is the raw `Referer` header when present. For page requests it stores `fullUrl()`, which is built from the `Host` header, and no `TrustHosts` is configured.
  - Livewire `redirectIntended()` and the framework's `url.intended` follow whatever is stored, without a same-origin check.
  - CSRF and the session boundary keep this from being exploitable across users today. But one future code path that writes `url.intended` from input, or a proxy that forwards arbitrary `Host` headers, would make this an open redirect straight after sign-in, a strong phishing primitive.
- **Fix.**
  - Store only `$request->getRequestUri()` (a path), or the route-generated URL.
  - Before `redirectIntended`, accept the target only when its host equals `config('app.url')`'s host; otherwise use home.
  - Configure `trustHosts()` for production.

### S-10: First MFA enrolment is trust-on-first-use; a password-only attacker can enrol their own authenticator

- **Severity: Non-blocking. Needs an AfroLandTech decision.** §18.5 (D-61), AUT-02.
- **Where:**
  - `app/Modules/Identity/Livewire/MfaEnrol.php:39-55`
  - `app/Modules/Identity/Console/CreateUserCommand.php` (accounts start with an operator-set password, with no forced change and no activation link)
- **Problem.** A privileged account that has not enrolled yet is protected only by its password until first sign-in. Whoever signs in first with that password enrols their own TOTP and receives the recovery codes. An attacker who signs in while the legitimate user is mid-enrolment is shown the same pending secret (`pendingTotpSecret` is re-used). That lets the attacker generate the legitimate user's codes later.
- **Fix (recommendation).**
  - Make first sign-in of a new or reset account go through a single-use activation link sent to the user (the same token machinery as the password reset), forcing a new password before enrolment.
  - Alternatively, give the pending enrolment a short expiry and bind it to the session that started it: store the pending factor's session reference and refuse to show or confirm it from another session.
  - Record the choice in `docs/decisions/open-questions.md`.

### S-11: The session ID is not rotated when the second factor is passed

- **Severity: Non-blocking.** §18.5, AUT-03.
- **Where:** `app/Modules/Identity/Sessions/AuthSession.php` (`markMfaVerified`), `app/Modules/Identity/Livewire/MfaChallenge.php:84`, `MfaEnrol.php:101`.
- **Problem.** The ID is regenerated at the password step but not at the privilege step (MFA verified, and the domain switch "confirmed" state). A session ID observed between the two steps, for example from a shared kiosk or an access log, becomes fully privileged once the user completes MFA.
- **Fix.** Call `session()->regenerate()` (keeping the data) inside `markMfaVerified`, and again on a successful `ConfirmIdentity`. Add a test that the session ID changes.

### S-12: Client IP trust is not configured for production

- **Severity: Non-blocking (deployment item; track in Prompt 38 / deploy-readiness).** §18.3, Q-078, D-05.
- **Where:** `bootstrap/app.php` (no `trustProxies`); `$request->ip()` in `LoginThrottle`, `LoginEvents` and `SessionTracker`.
- **Problem.** If production places a reverse proxy or CDN in front of nginx:
  - without `trustProxies`, every client shares the proxy IP, so 20 failures anywhere lock all sign-ins for 15 minutes (global DoS);
  - with `trustProxies('*')`, an attacker can spoof `X-Forwarded-For` and evade per-IP limits.
- **Fix.** Pin `trustProxies(at: [<known proxy CIDRs>])` once the production topology is known. Add it to the deploy-readiness checklist.

### Notes (no action required for AC6, track to closure)

- **N-1: A device block can be dodged by the client (§14.6.3).** Installation IDs are client-generated and, per §14.6.1, intentionally not tied to hardware. A user (or someone who stole the device and knows the password plus a second factor) can clear local storage and register a new Active installation. Revocation tells the client to register as new. The control is effective against a stolen session, not against someone holding the credentials. Document this as an accepted design property in the ADR. Consider requiring administrator approval for new installations of accounts with a blocked device (Prompt 30).
- **N-2: SMS-only users cannot re-authenticate.** `ConfirmIdentity` offers no "send SMS code" for users whose only factor is SMS, so they can never pass `identity.recent` (`resources/views/identity/livewire/confirm.blade.php`). This is functional, but it pushes those users towards weaker workarounds.
- **N-3: `DomainSwitch::verifyLink` does not require `status = pending`** (`app/Modules/Identity/Admin/DomainSwitch.php:68`). It can re-verify a revoked link, and `revoked_at` stays set. `requestLink` accepts any `school_user_ref` without checking that it exists and is staff. Fix before the Prompt 07/30 console exposes these.
- **N-4: `reinstate` audits `before: suspended` without checking the current status** (`IdentityAdministration.php`). Minor audit accuracy issue.
- **N-5: Per-account lockout is keyed on the typed identifier.** One school user's username, email and (when enabled) phone each get their own 5-attempt budget. Once the user resolves, consider also counting against the identity ID; this reveals nothing to the caller.
- **N-6: Timing can show whether a school code exists.** A valid school code opens the school database and an unknown one does not, so the timing differs by a few milliseconds. School codes are semi-public, so this is accepted. Keep it in mind if codes ever become secret.
- **N-7: Reset tokens are in the URL path.** Nginx access logs and the `Referer` header carry them. Set `Referrer-Policy: no-referrer` on the reset page and exclude `/*/reset-password/*` from access logs. They are single-use and expire in 30 minutes, which limits the impact.
- **N-8: No "your password was changed" notice after a successful reset.** §18.3 alerting expects one. `IdentityAdministration::resetSecondFactor` already notifies; do the same for password resets and suspensions.
- **N-9: `CreateUserCommand --type` is not validated.** An invalid `user_type` makes `authGuard()` throw on the failed-password path in `Authenticator::complete`. That gives a 500 instead of the generic message for that identifier (enumeration and noise). Validate `--type` against staff, student and parent.
- **N-10: Deferred callbacks run with the school still open on Livewire requests.** Because of the F-1 change, `defer()` callbacks and other terminate-phase work on a Livewire update run with the school context active. On normal requests the context is already closed. The behaviour is consistent within one school and does not leak across schools (a second school is refused). Note it for Octane: `app()->terminating` callbacks would accumulate on a long-lived worker. Re-review if Octane is ever adopted (D-05 currently uses php-fpm).
- **N-11: `login_events` grows with every throttled attempt.** One row per refused attempt is a cheap storage-amplification vector. Consider sampling or aggregating `THROTTLED` rows (Prompt 38).

## Closure tracking

| ID | Severity | Owner | Status |
|---|---|---|---|
| S-1 | Blocking | backend (Identity) | Open |
| S-2 | Blocking | backend (Identity) | Open |
| S-3 | Non-blocking (before first normal-route Livewire component) | backend (Tenancy) | Open |
| S-4 … S-9, S-11 | Non-blocking | backend (Identity) | Open |
| S-10 | Non-blocking, AfroLandTech decision | chief-architect → AfroLandTech | Open |
| S-12 | Non-blocking, deployment | devops | Open |
| N-1 … N-11 | Note | as listed | Open |

AC6 can be marked passed after S-1 and S-2 are fixed with the tests described, and this reviewer re-checks the fix commit.

---

## Re-review of e71e632 (27 November 2026)

- **Scope:** `git diff 6d37c4e..e71e632` (43 files), focused on the fixes for S-1 to S-12 and the notes.
- **Tests:** run in Docker under compose project `sms20-secrev`, which was then taken down:
  - `php artisan test tests/Acceptance/Prompt06 tests/Feature/Identity tests/Isolation/AuthenticationIsolationTest.php tests/Unit/Identity`: **136 passed (1294 assertions)**. This includes the new `tests/Feature/Identity/SecurityReviewFixesTest.php` and the new S-3/F-1 isolation cases.

### Final verdict: **Pass with non-blocking findings**

Both blocking findings are closed. AC6 (security review passed) is met. The open items below are non-blocking and are tracked to closure.

### Status of each finding

| ID | Status | Verification |
|---|---|---|
| **S-1** (Blocking) | **Closed** | `Mfa/SecondFactorThrottle.php`: a per-account cache counter under `Keyed::hash` of domain, school and identity. It uses an atomic `add` and `increment`, and a correct password no longer touches it (the per-session `mfa_attempts` is gone). At `max_attempts` the lock key is set with an atomic `add`; at that point the pending SMS code is cleared and one `mfa_lockout` alert is raised. While the lock holds, even a correct code is refused (`GuardComponent::throttledCheck` checks the lock before running the check). Used by `MfaChallenge`, `MfaEnrol` (TOTP and SMS) and `ConfirmIdentity`. Test: "S-1: wrong second-factor codes count per account across sign-ins…". Residual: R-1 below. |
| **S-2** (Blocking) | **Closed** | `LoginThrottle::reserve()` increments the account and IP counters atomically (`add` then `increment`) **before** `Authenticator` checks the password. Anything above the threshold is refused and locked via an atomic `add` of the lock key. `succeed()` releases the reservation only after the password is proven. Parallel requests can no longer test more than `account_threshold` passwords. Test: "S-2: parallel attempts cannot test more passwords than the threshold". |
| S-3 | Closed | `ResolveTenant` (Livewire branch): when the same school is already open, `resolver->run($tenant, $purpose, fn () => null)` re-applies this route's status gate. Isolation test added. |
| S-4 | Closed | `SecondFactor::verify`, `confirmTotp` and `verifySms` use conditional `update(...) === 1` (step newer than last used; exact pending hash). Test "S-4". |
| S-5 | Closed | `config/auth.php` default guard is `web` (provider loads nobody). |
| S-6 | Closed for the read path | `MfaRequirement::requiredFor` also matches the D-61 role keys directly, so a raw update of the flag cannot switch D-61 off. Not done: forcing `requires_mfa` for roles with an `admin_level`. That is carried to Prompt 07, together with replacing `admin_level` authority with permissions (ADR 0009 §5). **Open item for Prompt 07.** |
| S-7 | Closed | `ForgotPassword` and `ResetPassword` rate-limit keys use `Keyed::ip`. |
| S-8 | Closed | `SecondFactor::sendSmsCode` allows 1 SMS a minute and 5 an hour per account, keyed. `PasswordResets::issue` allows 3 messages an hour per account, keyed, and the response is unchanged. SMS is used only when `SmsGateway::canDeliver()`. Tests "S-8". |
| S-9 | Closed | `GuardComponent::redirectToIntendedPath` follows only a path under this guard's own prefix. The stored host is ignored, and `//` and `\` are rejected. Test "S-9". |
| S-10 | Accepted by AfroLandTech decision **D6-5** | The pending set-up is bound to the session that started it. Opening the page in another session generates a new secret, so a pending secret is never shown to another session. The owner is told when set-up completes. An activation link comes in Prompt 12. Residual: R-2 below. |
| S-11 | Closed | `completeSecondFactor()` calls `session()->migrate(true)` after the second factor (the CSRF token is kept). Test "S-11". Not done: `ConfirmIdentity` does not rotate the ID on re-confirmation. That is acceptable, because the session is already fully authenticated at that point. |
| S-12 | Carried to Prompt 43 (P06-F12) | Deployment item: configure `trustProxies` for the real production topology. |
| N-2 | Closed | SMS-only users can ask for a code on the confirmation page. Test added. |
| N-3 | Closed (verify part) | `verifyLink` refuses a link that is not pending. Still open for Prompt 30: validating `requestLink`'s `school_user_ref`. |
| N-1, N-4 to N-11 | Open notes | Unchanged. Tracked to Prompts 07, 30, 38 and 43 as listed above. |

### Residual non-blocking findings from the re-review

- **R-1: A small concurrency window remains in the second-factor lock** (`app/Modules/Identity/Livewire/GuardComponent.php`, `throttledCheck`; `Mfa/SecondFactorThrottle.php`).
  - **Severity: Non-blocking.**
  - **Problem.** The lock is checked before the code is verified, but the failure is counted after. Requests that arrive together all pass `lockedFor()` before any of them counts. One lock period can therefore absorb about as many guesses as there are PHP workers, instead of 5. That is still bounded (for example about 30–50 guesses per 15 minutes rather than unlimited), and every period raises a `security.mfa_lockout` alert. At about 3×10⁻⁶ per guess, the risk is low but not negligible over weeks if nobody watches the alerts.
  - **Fix (Prompt 07 or Prompt 38).**
    - Reserve before checking, as `LoginThrottle::reserve()` now does: increment first, refuse when the count is above `max_attempts`, and on success call `clear()`.
    - Make repeated locks longer (for example, double the lock after each lock within 24 hours, up to a cap), so a slow sequential guesser is also contained.
- **R-2: Under D6-5, a password-holder can still take over or disrupt a set-up that has not been confirmed** (`app/Modules/Identity/Livewire/MfaEnrol.php`, `mount`).
  - **Severity: Non-blocking. Accepted by D6-5 until the Prompt 12 activation link.**
  - **Problem.** Opening the set-up page from a second session generates a new secret, which overwrites the first session's secret. A password-holder can therefore (a) win the race to enrol their own authenticator, or (b) repeatedly invalidate the legitimate user's pending set-up. The owner notice and the administrator MFA reset are the safeguards. Prompt 12 must close this with the single-use activation link (or by refusing a new secret while another session holds a recent pending set-up).

### AC6

**Security review passed. Verdict: Pass with non-blocking findings.**

Items still tracked to closure:

- R-1, R-2;
- S-6 remainder (Prompt 07);
- S-12 (Prompt 43);
- N-1 and N-3 to N-11.
