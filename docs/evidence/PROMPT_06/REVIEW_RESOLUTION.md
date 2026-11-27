# Prompt 06 — review resolution

| Review | First verdict | Final verdict | Report |
|---|---|---|---|
| security-engineer (mandatory, AC6) | **Fail** (S-1, S-2 blocking) | **Pass with non-blocking findings** (re-review of e71e632) | `docs/reviews/prompt-06-security-review.md` |
| code-reviewer | **Request changes** (C-1, C-2 blocking) | **Approve with comments** (re-review) | `docs/reviews/prompt-06-code-review.md` |
| chief-architect | **Approve with conditions** (C-1, C-2 documentation, blocking) | Conditions met; ADR 0009 **Accepted** | `docs/reviews/prompt-06-architecture-review.md` |

A first code-review run stopped after reading only the prompt and ADR (no code read, no tests run) and claimed the register row said Passed (it said In progress). Its verdict was discarded and a full review was run.

## Security review

| ID | Severity | Resolution | Where |
|---|---|---|---|
| S-1 | Blocking | **Fixed.** Per-account `SecondFactorThrottle` (cache, atomic, survives sign-in; lock + alert + pending SMS cleared); used by enrolment, challenge and re-authentication. A correct password no longer resets anything MFA-related | e71e632; test S-1 |
| S-2 | Blocking | **Fixed.** `LoginThrottle::reserve()` increments atomically before the password check | e71e632; test S-2 (10 parallel → 5 allowed) |
| S-3 | Non-blocking | **Fixed.** Livewire branch re-runs the status gate for the same school | e71e632; isolation test |
| S-4 | Non-blocking | **Fixed.** Atomic conditional updates claim TOTP steps and SMS codes | e71e632; test S-4 |
| S-5 | Non-blocking | **Fixed.** Default guard `web`, which loads nobody | e71e632 |
| S-6 | Non-blocking | **Fixed (read side)**: D-61 keys matched directly. Forcing MFA on roles with an `admin_level` → Prompt 07 (P06-F1/F2) | e71e632; AC1 test |
| S-7 | Non-blocking | **Fixed.** Keyed IP hashes in rate-limit keys | e71e632 |
| S-8 | Non-blocking | **Fixed.** SMS 1/min and 5/h per account; 3 reset messages/h per account | e71e632; tests S-8 |
| S-9 | Non-blocking | **Fixed.** Only same-guard paths followed after confirmation; host ignored | e71e632; test S-9 |
| S-10 | Decision | **AfroLandTech decision D6-5**: set-up bound to its session, owner notified; activation link Prompt 12 (P06-F11). Residual R-2 → P06-F17 | e71e632; test S-10 |
| S-11 | Non-blocking | **Fixed.** Session ID renewed on MFA pass (`migrate`, CSRF token kept) | e71e632; test S-11 |
| S-12 | Non-blocking | **Deferred** to Prompt 43 (trusted proxies/hosts in production), P06-F12 | — |
| R-1 | Residual (re-review) | **Fixed.** Second-factor checks reserved atomically before verification | 8aa2d94; test R-1 |
| R-2 | Residual (re-review) | Tracked, P06-F17 (Prompt 12 activation link) | — |
| N-1 … N-11 | Notes | N-2 (SMS-only re-authentication) and N-3 (verify only pending links) fixed; the rest documented in the report and carried by the follow-ups listed in `docs/decisions/2026-11-27-prompt-06-decisions.md` | e71e632 |

## Code review

| ID | Severity | Resolution |
|---|---|---|
| C-1 | Blocking | **Fixed** (same as S-1, plus R-1) |
| C-2 | Blocking | **Fixed.** Recovery and administrator reset tested for all 9 D-61 categories (`AC2 matrix`); `MFA_ROLE_MATRIX.md` |
| C-3 | Non-blocking | **Fixed** (same as S-2) |
| C-4 | Non-blocking | **Fixed.** SMS code on the re-authentication screen |
| C-5 | Non-blocking | **Fixed** (D-61 keys matched directly) |
| C-6 | Non-blocking | **Fixed.** The F-1 isolation test's second request has its own session, so the new branch is exercised |
| C-7 | Non-blocking | **Fixed.** `SmsGateway::canDeliver()`; SMS not offered where the fake is bound outside local/testing |
| C-8 | Nit | **Fixed.** Sign-out ends every guard's session row |
| C-9 | Nit | **Fixed.** Device status checked on domain switch |
| C-10 | Nit | TOTP race, intended-URL and window **fixed**; school-code timing difference recorded (P06-F16, Prompt 38) |
| N-1 (re-review) | Non-blocking | **Accepted as IMPL-REC** in ADR 0009 A11, reviewed in Prompt 38 (P06-F15) |
| N-2 (re-review) | Nit | **Fixed** in 8aa2d94 |
| N-3 (re-review) | Nit | Accepted: an account loses one reserved try when the IP is already locked; no security impact |

## Architecture review

| ID | Resolution |
|---|---|
| A-1 / C-1 | `docs/decisions/2026-11-27-prompt-06-decisions.md` committed, including the exact wording of the approved options (two linked identities for the Principal; reset rule "same or higher") |
| A-2 / C-2 | ADR 0008 §2a amendment (school code and verified link as sign-in-time sources; Livewire F-1; Octane caveat); `data-ownership.md` rows A4, D4 and the table list fixed; allow-list citations corrected to the exact §9.2 wording |
| A-5 | **Fixed.** A domain switch signs the source identity out (test in `DomainSwitchTest`) |
| C-3, C-4, C-7 | Prompt 07 (P06-F1, F2): extend role tables, permissions instead of `admin_level`, link checks and revocation. Prompt 07's own ADR must use 0010 |
| C-5 | Done (A-5) |
| C-6 | Done (pinned keys test; keys matched directly) |
| C-8 | Break-glass reset → Prompts 38/43 (P06-F13) |
| C-9 | Done for links (`restrictOnDelete`); identity retention by anonymisation → Prompt 38 (P06-F9) |
