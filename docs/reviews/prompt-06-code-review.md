# Prompt 06 code review: authentication, mandatory MFA, sessions, device registration

- Reviewer: code-reviewer agent (independent; did not write this code)
- Branch / commit: `prompt/06-authentication-mfa` @ `6d37c4e` (`git diff main...HEAD`, 143 files)
- Requirements: AUT-01, AUT-02, AUT-03, AUT-04; groundwork for AUZ-01, AUZ-02; SEC-01, SEC-03, SEC-04, SEC-10
- Architecture: §14.6.1, §14.6.3, §16.1, §16.3, §18.3, §18.5, §22.1, §33.2, §33.6, D-61, D-11
- Out of scope by design (protocol step C): evidence folder, module doc, user guide, CHANGELOG, register, security review.

## Verdict: **Request changes** (2 blocking findings)

The design (ADR 0009) is sound and the code is clean. There are no TODOs or stubs presented as complete, and interim items (FakeSmsGateway under EV-10, LoggingSecurityAlerts until Prompt 38, `admin_level` authority until Prompt 07) are labelled honestly in the code and the ADR. Authorization runs on the server, Livewire persistent middleware included. Tenant isolation goes through the resolver, and the tests are mostly strong and non-vacuous. Two items block merge. (1) The second factor can be brute-forced without limit once the password is known, which weakens D-61/§18.5. (2) The §12 per-D-61-category test matrix is not complete for recovery-code use and administrator reset.

## Tests run

| Run | Command | Result |
|---|---|---|
| 1 | `docker compose -f compose.yaml -f compose.test.yaml run --rm app php artisan test tests/Acceptance/Prompt06 tests/Isolation tests/Feature/Identity tests/Unit/Identity tests/Acceptance/Prompt05 tests/Arch` | 20 failed / 252 passed. Every failure was `SQLSTATE 1412 Table definition has changed` or similar. Another test run was using the same `sms20-test` project (a second `sms20-test-app-run-*` container and a restarted `sms20-test-mysql-1` were seen), so this is environmental and not a code defect. |
| 2 | Same command under an isolated project, `docker compose -p sms20-review ...` | **273 passed (1397 assertions), 0 failed, 178 s** |

Note for the caller: run 1 ended with `docker compose ... down` on the shared `sms20-test` project, which may have interrupted the concurrent run. The `sms20-review` project's volumes were left in place because the hook blocks `down -v`, so remove them manually if wanted. Playwright E2E (`tests/e2e/auth-mfa.spec.ts`) was not run in this review.

## Findings

### C-1 (Blocking): unlimited second-factor guessing by repeating the password step (§18.5 rate limiting, D-61, §33.6, SEC-03)

- `app/Modules/Identity/Login/Authenticator.php:98` clears the account throttle as soon as the **password** is correct, before any second factor.
- `app/Modules/Identity/Livewire/MfaChallenge.php:73` (also `MfaEnrol.php:88` and `ConfirmIdentity.php:49`) counts wrong codes only in the session (`mfa_attempts`). `AuthSession::begin()` (`Sessions/AuthSession.php:46`) resets that count to 0 at every sign-in.
- MFA failures never reach `LoginThrottle` (account or IP) and never raise a `SecurityAlerts` burst.
- **Failure scenario:** an attacker has a D-61 user's password (phishing or reuse) and loops: sign in (password accepted, throttle cleared), try 5 codes, get signed out, sign in again. Nothing limits the loop. With ±1 step, each TOTP guess succeeds with probability about 3/10^6, so about 330k guesses are expected. At a few dozen requests per second that is hours, with no lockout and no alert. A pending SMS code (6 digits, valid 10 minutes) can be guessed the same way across sign-ins. This defeats the protection D-61 exists for.
- **Fix:** keep a per-identity second-factor failure counter outside the session (cache keyed by `Keyed::hash` of guard plus identity ID, same pattern as `LoginThrottle`). Apply progressive delay and a 15-minute lock to MFA and confirm attempts, raise `login_lockout` with `scope: mfa`, and do not reset the counter on password success, only on a passed second factor. Consider invalidating a pending SMS code after N wrong guesses. Add an acceptance test: about 3 sign-in/5-wrong-code cycles must lead to a lock even with the correct password, and must raise an alert.

### C-2 (Blocking): per-D-61-category matrix incomplete for recovery codes and administrator reset (Prompt 06 §12, §18 "per-role MFA test matrix", §33.6)

- Prompt §12: "For **each** D-61 role category: access refused before MFA, enrolment flow, challenge, recovery-code use, admin-performed reset with audit."
- `tests/Acceptance/Prompt06/Ac1MfaRequiredForEveryD61RoleTest.php` covers refusal, enrolment and challenge for all 9 categories, and does so well (dataset `Identities::D61_CATEGORIES`).
- `tests/Acceptance/Prompt06/Ac2RecoveryAndAdminResetTest.php:184-240` covers recovery-code use **only for a principal** and admin reset **only for platform staff and a bursar**. Governance officers have no reset test on any path (governance admin resets governance user), and there is no HTTP reset test for central guards.
- **Failure scenario:** the final report's per-role matrix would claim cells that no test exercises. A regression in, for example, the governance domain check in `IdentityAdministration::mayAdminister` would pass CI.
- **Fix:** run the "recovery code signs in once" and "another administrator resets, with audit" tests over `->with(array_keys(Identities::D61_CATEGORIES))`, choosing the admin by domain (platform, governance, or a school admin in the same school). Assert the audit row in the right log (central `audit_events` with domain platform/governance, or the school's `TenantAuditEvent`).

### C-3 (Non-blocking, should fix): the login throttle is not atomic under concurrency (§18.5, SEC-03)

`app/Modules/Identity/Login/LoginThrottle.php:28-77`: `retryAfter()` reads, and then `fail()` does `get`, modifies in PHP and `put`. N parallel requests all pass `retryAfter` before any failure is written, and their `put`s overwrite each other (lost updates). An attacker sending password guesses in parallel bursts gets about the burst size per lock window, and the count can stay under the threshold. Fix: `Cache::lock($key)->block(...)` around read-modify-write, or Redis `increment` on separate counter keys with `add()` for the lock timestamp. Also add a concurrency test.

### C-4 (Non-blocking, should fix): an SMS-only user cannot re-authenticate for sensitive actions (§18.5 SMS fallback)

`Livewire/ConfirmIdentity.php:42-44` and `resources/views/identity/livewire/confirm.blade.php` ask for "a code from your authenticator app" but offer no "send SMS code" and no recovery-code option. A user whose only factor is SMS (the population §18.5 allows the fallback for) can never pass `RequiresRecentAuth`. They cannot sign out other sessions, switch domain, or act as an administrator, and after 5 attempts they are signed out. Fix: add `sendSms` (same one-per-minute limiter) and the recovery-code toggle to the confirm screen, plus a test.

### C-5 (Non-blocking): the D-61 flag is enforced only through Eloquent `saving` (§22.1 "neither the user nor a school can switch it off")

`Mfa/MfaRequirement.php:27` trusts the `requires_mfa` column. `Models/Role.php:29-33` forces it only on model saves. A query-builder update, raw SQL, or a Prompt 07 seeder using `insert()`/`upsert()` can store `requires_mfa = 0` on `bursar`, and MFA then silently stops being required. Fix (defence in depth): `requiredFor()` should also return true when the user holds a role whose `key` is in `config('alt.auth.mfa.d61_school_role_keys')`. Add a test that sets the column to false via `DB::table('roles')->update(...)`.

### C-6 (Non-blocking): the F-1 isolation test does not exercise the new "second school in the same Livewire request" branch (§18.1, TEN-03)

`tests/Isolation/AuthenticationIsolationTest.php:157-160` expects an `HttpException` for school B. Both requests share the same session store, which is bound to A by the first call, so the 403 comes from the pre-existing **session-binding** check (`ResolveTenant.php:55-58`), not from the new `$active->tenantId !== $tenant->id` branch (`ResolveTenant.php:75-77`). That branch has no test. Fix: give the second request a fresh session (or none) so only the active-context check can refuse it, and assert the context is still A afterwards.

### C-7 (Non-blocking): the FakeSmsGateway is bound in every environment, so the SMS features look live in production (EV-10, rule 4)

`IdentityServiceProvider.php:46` binds `FakeSmsGateway` unconditionally. Outside tests, users with `sms_fallback_allowed` see "send code" and nothing arrives. Parents with only a phone number get "we have sent a link" for a reset that is never delivered. The singleton also keeps every SMS text, including codes and reset links, in memory for the life of the process (a growing array on long-running workers). This is honestly an EV-10 interim item, but behaviour should be safe. Fix: when the bound gateway is the fake and the environment is not `testing`/`local`, hide the SMS options (`smsAvailable()` returns false). Record that SMS reset is unavailable until Prompt 18 in the module doc, and do not retain message text outside `testing`.

### C-8 (Nit): the session-list row of another guard is left open on sign-out

`Login/SignOut.php:57-59` invalidates the **whole** session (correct for safety) but ends only the current guard's `user_sessions` row. A Principal holding both a school and a governance guard who signs out of one leaves the other's row "open" in the session list until `expires_at`. Fix: end every tracked row referenced by any `alt.auth.*` state in the session before invalidating.

### C-9 (Nit): the domain switch skips the destination device check

`Admin/DomainSwitch.php:99` and `:127` call `SignIn::start()` without `SignIn::deviceRefusal()` for the destination identity. `EnsureDeviceAllowed` still refuses a Blocked device at the next request, so this is not exploitable, but the switch briefly creates a session and a login event for a refused device. Call `deviceRefusal()` first.

### C-10 (Nit): small races and timing differences

- `Mfa/SecondFactor.php:119-122`: TOTP replay protection is read-then-write. Two concurrent submissions of the same code can both succeed. Use a conditional update (`where last_used_timestep < :step`) and check the affected rows.
- `Login/Authenticator.php:63-66`: an unknown school code skips opening a tenant connection, so it answers measurably faster than a known code. This allows school-code enumeration by timing. School codes are low-sensitivity, so record it as accepted or equalise.
- `Http/Middleware/RequiresRecentAuth.php:30`: for non-page requests `url.intended` comes from `url()->previous()`, which prefers the `Referer` header. Only same-origin values should be stored before `redirectIntended()`.
- `Login/LoginThrottle.php:76`: the cache TTL is refreshed on every failure, so `window_minutes` is not a sliding window. Failures spaced under 15 minutes apart add up indefinitely. Document or implement a true window.

## Specific checks requested

| Check | Result |
|---|---|
| Throttle delay math | Correct for the configured values: failures 3 then 4 wait 2 s then 4 s, failure 5 locks 15 min. The lock expires with the cache entry because `window = lock = 15`, so there is no relock-on-first-failure. A config with `window > lock` would relock after a single failure. Concurrency: C-3. |
| Timeouts | `EnforceSession` idle and absolute values are correct and time-travel tested, including privileged 15 min / 8 h. The `privileged` flag is fixed at sign-in, so a role granted mid-session keeps the longer timeouts until the next sign-in, but `EnsureMfa` re-evaluates per request. Acceptable. |
| TOTP replay | `last_used_timestep` with `verifyKeyNewer` is correct sequentially. Concurrent race: C-10. |
| SMS codes | Keyed hash bound to the identity, 10-minute expiry, one-time (cleared on use), 1 send per minute. Brute force across sign-ins: C-1. |
| Reset single use / concurrency | Correct: conditional `update ... whereNull('used_at')` claims the token atomically, other tokens are deleted, sessions end, audited. Identical response to the request. |
| Session invalidation across schools | `SignIn` invalidates on a different bound school, and `SchoolUserProvider` returns null when the active school is not the bound one. Tested, including a duplicate ID in B. |
| SignOut | Correct. Nit C-8. |
| DomainSwitch | Maker-checker, recent confirmation, MFA re-required at the destination, audited in both logs. Nit C-9. |
| Livewire F-1 change | Correct: activate once, refuse a different school, deactivate on terminate. Test gap C-6. |
| Prompt 05 AC1 change | **Not weakened.** It is still an exact `toBe()` equality, now against the tables declared by `database/migrations/tenant` plus the Prompt 04 baseline (also asserted with `toContain`). Any missing or extra table still fails. The migration count is likewise exact. Acceptable. |
| Prompt 04 / Arch test edits | Mechanical `App\Models\User` to `CentralUser` swaps. Allow-list additions are each justified with a §. The strict-types baseline only shrank. Fine. |
| §33.2 foundations | Database-per-school respected: school identities are only in tenant DBs, the central `devices` row has only an opaque ref and the tenant id, and the central allow-list test is updated. Authorization is server-side, Livewire included. The four domains are separated (distinct guards and providers, a domain filter in `CentralUserProvider`, a cross-domain route test). No binary data, no money. Deactivation (suspension) deletes nothing. No invented prices or provider terms (SMS stays fake under EV-10). |
| No TODO/FIXME/stubs presented as complete | None found in `app/Modules/Identity`, `routes/identity.php` or `resources/views/identity`. Interim items are labelled. |
| Secrets / debug | No secrets or debug calls. The fake SMS gateway logs only purpose and billing. The E2E seeder refuses to run outside `testing`. |

## Required before merge
1. Fix C-1 and add its acceptance test.
2. Complete the per-category coverage for recovery codes and admin reset (C-2).
3. Re-run the suite in an isolated compose project (no concurrent `sms20-test` run) and store the output as evidence.

---

## Re-review (commit `e71e632` plus uncommitted working-tree changes; `git diff 6d37c4e`)

- Scope: every change since `6d37c4e`. The working tree still has uncommitted edits to `app/Modules/Identity/Mfa/SecondFactorThrottle.php`, `app/Modules/Identity/Livewire/GuardComponent.php` and `tests/Feature/Identity/SecurityReviewFixesTest.php`. **This verdict applies only once those edits are committed.**
- Tests: `docker compose -p sms20-review -f compose.yaml -f compose.test.yaml run --rm app php artisan test tests/Acceptance/Prompt06 tests/Isolation tests/Feature/Identity tests/Unit/Identity tests/Acceptance/Prompt05 tests/Arch` gave **303 passed (1670 assertions), 0 failed, 200 s**. The project was taken down afterwards with `down`, without `-v`. The default `sms20-test` project was not touched. Playwright was not run.

### Status of the original findings

| # | Status | Evidence |
|---|---|---|
| C-1 (Blocking) | **Resolved** | `Mfa/SecondFactorThrottle.php` keeps a per-account counter in the cache, keyed by domain, school and identity. `reserve()` increments atomically *before* the check (line 43), and the count survives a new sign-in (`AuthSession::begin` no longer resets anything). At `max_attempts` the factor is locked for `lock_minutes` (`add()` is atomic, so there is one alert, `mfa_lockout`), the pending SMS code is discarded, and even a correct code is refused. The counter is cleared only when a second factor passes (`GuardComponent::throttledCheck`, line 153), never on a correct password. It is used by `MfaChallenge`, `MfaEnrol` and `ConfirmIdentity`. Tests: `SecurityReviewFixesTest` S-1 (count carries across sign-ins, lock, correct code refused while locked, unlock after 15 min) and R-1 (10 parallel reservations, only 5 allowed). The sign-in/5-codes loop is now limited to about 5 guesses per 15 minutes per account, with an alert each time. |
| C-2 (Blocking) | **Resolved** | `Ac2RecoveryAndAdminResetTest.php` adds "AC2 matrix" tests over `D61_CATEGORIES` (9 categories each). Recovery code works once (it is refused the second time). Admin reset is done by an administrator of the same domain (central: platform or governance admin, with the audit row's `domain` asserted; school: a school admin, with `TenantAuditEvent` actor and reason asserted). The tests also check that factors and recovery codes are removed, the notice is sent, and the next sign-in goes to enrolment. Every cell of the per-role matrix is now backed by a test. |
| C-3 | **Resolved** | `LoginThrottle::reserve()` increments atomically before the password check. The hard cap holds under concurrency (S-2 test: 10 parallel attempts, only 5 allowed). The progressive-delay check is still a read before the increment, so a parallel burst can skip the *delay* but not the *cap*. That is acceptable. |
| C-4 | **Resolved** | `ConfirmIdentity::sendSms` exists and the confirm view offers it. Covered by the test "a user whose only factor is SMS can re-authenticate". The recovery-code option is still not on the confirm screen. Acceptable: a lost-phone user goes through admin reset. |
| C-5 | **Resolved** | `MfaRequirement::requiredFor` also matches the D-61 keys. The AC1 test sets `requires_mfa = false` through a raw `DB::table('roles')->update` and confirms MFA is still required. The keys are pinned in the test. |
| C-6 | **Resolved** | The second request uses its own `Store`, so only the new branch (`ResolveTenant.php:75-77`) can refuse it. A new S-3 test also covers the status gate when the same school is already open. |
| C-7 | **Resolved (one residual nit, N-2)** | `SmsGateway::canDeliver()` is false for the fake outside `local`/`testing`. `smsAvailable()`, the SMS reset channel and the enrolment notice respect it. |
| C-8 | **Resolved** | `SignOut::run` ends the session-list row and records a login event for every guard with state in the session, then invalidates. |
| C-9 | **Resolved** | `DomainSwitch::toGovernance` and `toSchool` call `deviceRefusal()` for the destination identity. The source identity is now also signed out after a switch (A-5, tested). |
| C-10 | **Mostly resolved** | TOTP confirm and verify and SMS verify are now conditional updates (S-4 test). The intended URL is restricted to a path of the same guard (S-9 test, covering external hosts, `//host` and other guard prefixes). The throttle window is now a fixed window set by `add()`. **Still open (nit):** an unknown school code answers faster than a known one (`Authenticator.php`, the `tenantForCode` null branch). It is neither fixed nor recorded as accepted. |

### New observations (none blocking)

- **N-1 (Non-blocking):** `LoginThrottle::succeed()` gives back one IP reservation per successful sign-in. This is meant to protect busy school computer rooms. But an attacker holding one valid account can interleave a successful sign-in with each failed guess and keep the IP counter below `ip_threshold` indefinitely. That turns the per-IP limit into "unlimited spraying across many accounts" at half rate. The per-account cap (5 per 15 min) still applies to each target. Suggested fix: count successes separately and do not decrement below the number of failures in the window, or cap the give-back. Alternatively, record the computer-room trade-off as an accepted IMPL-REC in ADR 0009 A11 so Prompt 38 can review it.
- **N-2 (Nit):** `IdentityAdministration::notify()` picks channel `sms` when the user has no email without checking `canDeliver()`. In production the fake gateway then keeps the reset or suspension *notice* text in memory. It holds no code or link. Use the same `canDeliver()` guard as `notifyEnrolled()`.
- **N-3 (Nit):** `LoginThrottle::reserve()` increments the account counter before the IP counter. When the IP scope then locks, the account counter has used a reservation without a password check. This has no security impact.

### Final verdict: **Approve with comments**

Both blocking findings (C-1, C-2) are resolved with real, non-vacuous tests. All other findings are resolved, except the school-code timing nit and the new non-blocking N-1 to N-3. None of these blocks merge.

Conditions:
1. Commit the working-tree changes to `SecondFactorThrottle.php`, `GuardComponent.php` and `SecurityReviewFixesTest.php`. The tests above ran against the working tree.
2. Record N-1 (fix it or accept it as IMPL-REC in ADR 0009 A11) and the school-code timing nit before Prompt 38.
