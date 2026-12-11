# Prompt 18 — Notification Engine (SMS-first) and the central SMS credit ledger — Final Report

**Status:** Passed with recorded deferrals (11 December 2026). Still open: the §13 manual check by a person (`MANUAL_CHECK.md`), follow-ups P18-F1 to P18-F6.

**Branch:** `prompt/18-notification-engine-sms`, cut from main after PR #25. Commits: 1bb6e76 (register), 83c08d8 (P17-F6), d8731f6 (decisions D18-1 to D18-7), d02d4c9 (ledger), then the engine commit and the PR listed in the register row. AfroLandTech answered D18-1 to D18-7 in session (recommended option each).

**Current state found at start:**
- **Reused:**
  - the tenancy resolver and TenantAware jobs;
  - the Prompt 07 scope evaluator and permission catalog, and the Prompt 08 feature catalog and impact preview;
  - the Prompt 15 `AcademicCalendar\Api` (for the D-31 term);
  - the Prompt 17 staff, classes and enrolments (recipients);
  - the audit and security-alert services.
- **Interim pieces replaced:** six module ports had log-only or fake implementations, each waiting for this prompt. They are now engine adapters, and the interim classes are deleted (AC1 checks they do not exist):
  - `SecurityMessenger` and `SmsGateway` (Prompt 06, sign-in codes and security messages);
  - `FeatureNoticeChannel` (Prompt 08);
  - `OnboardingNotifier` (Prompt 12);
  - `LifecycleNotifier` (Prompt 13);
  - `IdentityReviewNotifier` (Prompt 16).
- **Fixed first:** P17-F6. The test suite never dropped the school databases it provisioned (N18-2).

## Requirements addressed

| ID | Status | Notes |
|---|---|---|
| NOT-01 | Done | Central engine. Modules raise requests and never send (AC1 scan). Channels are in-app, SMS, email and web push, chosen by type and school preference. Per-channel queues with retries and backoff. Delivery and attempt tracking, and one delivery per request, channel and address. A failure never rolls back the business action |
| NOT-02 | Gated-EV | `SmsProvider` interface with the Fake provider and signed delivery reports. Orange is refused until EV-10; its adapter is not built, because no provider API is invented |
| SMS-01 | Done | Central append-only ledger (model and database triggers). Balance = SUM, with a cache reconciled nightly. No expiry type, quantities only. Platform account for SMS that no school pays for (D18-2) |
| SMS-02 | Done | The cost is segments × recipients, with one SMS per phone number (N18-3). It is reserved under a row lock before anything is queued, and a refusal shows the shortfall. 20 parallel bulk sends never overspend |
| SMS-03 | Done | D-31: segregated permission and feature. Per-term allowance (500 default, platform setting) with the term from the school calendar (D18-1). Negative balance, one entry per use, recovery and carry-forward, renewal each term |
| SMS-04 | Gated-EV | D-30: pre-acceptance failures are released and accepted messages consumed. Undelivered messages after acceptance are listed for goodwill review; the automatic refund stays off until EV-10. D-32: top-ups record the agreed amount by hand, with no price in code (EV-11) |
| SMS-05 | Partial | Platform console and school view are built. Billing-cycle plan allocations are Prompt 26; reporting dashboards are Prompt 37 |
| COM-04 | Partial | Built here: in-app inbox, school notification settings and templates. Portal messaging is Prompt 29 |
| COM-05 | Partial | Every §12.3 SMS audience is built, with the bulk permission, emergency, scheduled, templates, tracking, failed handling, history, usage and reporting. Teacher class messaging is Prompt 29 (P18-F1) |

## What was built

The details are in ADR 0023 and `docs/modules/notification-engine.md`.
- **`app/Modules/Notifications`:**
  - **Engine:** `NotificationEngine` (`raise`, `raiseFor`, `send`, `preview`, `process`, `cancelScheduled`, `dispatchScheduled`), `DeliveryRunner` (exactly-once acceptance), `SegmentCalculator` (D18-3) and the school and platform stores.
  - **Recipients:** `SchoolDirectory` and `PlatformDirectory`, resolved on the server; phone numbers are never shown to the sender.
  - **Jobs:** per-channel and priority queues, TenantAware.
  - **Commands:** `notifications:dispatch-scheduled` (every minute) and `sms:reconcile` (daily 01:30).
  - **Pages:**
    - school: Send SMS, SMS history, SMS credits, notices inbox, notification settings and templates;
    - platform: the SMS credits console.
  - **Webhook:** a signed delivery-report endpoint.
  - **Adapters** for the six earlier ports.
- **`app/Modules/SmsCredits`:**
  - `CreditLedger` (reserve, settle, allocate, adjust, refund) and `EmergencyTerms`;
  - settings, alerts, `SmsCreditAdministration`, and the `SmsAccounts` API (opened at provisioning: D18-4, "Initial allocation pending").
- **Integrations:**
  - `app/Integrations/Sms`: the `FakeSmsProvider` (local and testing only), `OrangeSmsProvider` (refused until EV-10) and `SmsProviders`;
  - `app/Integrations/Push`: the VAPID `WebPushProvider`, with an endpoint allow-list and no redirects (security review H1).
- **Catalogs:**
  - features `platform.sms`, `sms` and `sms.emergency` released as pilot (feature catalog version 9);
  - permission catalog version 7;
  - matrix rows for the new routes, and a data classification for every new table.

## Database changes

- **Central `2026_12_10_000001`:** `sms_credit_accounts`, `sms_credit_ledger` (append-only, with UPDATE and DELETE triggers), `sms_reservations`, `sms_emergency_allowances`, `sms_platform_terms`, `sms_capacity_purchases` (triggers), `sms_provider_messages`, `sms_alerts` and `sms_settings`. The platform account row is seeded.
- **Central `000002`:** `fake_sms_outbox`. It is written only in local and testing; AC5 asserts that it is refused in production.
- **Central `000003`:** platform notification requests, deliveries, attempts, inbox and SMS history, for central principals only (ADR 0023 §2).
- **Tenant `2026_12_10_100001`:** notification requests, deliveries and attempts, `notifications` (inbox), `sms_messages`, `sms_recipients`, notification and SMS templates, preferences, push subscriptions and scheduled notifications.
  - Message and notice bodies, addresses and recipient specs are encrypted (security review M1).
- **Placement:** message content and phone numbers stay in the school database. The central ledger holds quantities and references only.
- **Dev database:** these migrations are not yet merged and were edited after their first run (an index, and plain `Schema::create`). A development database migrated with an earlier copy lacks the `sms_provider_messages (delivery_id, tenant_id)` index; rebuild it with `make fresh-dev` (local only, asks first), then the `run-demo` skill.

## Acceptance criteria

| AC | Criterion | Result | Evidence |
|---|---|---|---|
| AC1 | Every module notification goes through the engine | **PASS** | `tests/Acceptance/Prompt18/Ac1EngineOnlyTest.php` (3 tests: token scan of `app/Modules`, ports bound to the engine adapters, interim classes gone); `tests/Arch/NotificationsThroughEngineTest.php`; `tests/Arch/NotificationsForeignTablesTest.php` |
| AC2 | All §12.3 capabilities, with tracking and history | **PASS** | `Ac2CapabilitiesTest.php` (5 tests: every audience with exact counts and cost; one SMS per shared phone; bulk permissions; queues and scheduled dispatch; templates, tracking, failed handling, history and usage) |
| AC3 | Append-only, non-expiring ledger with atomic reservation; no overspend under concurrency | **PASS** | `Ac3LedgerTest.php` (5 tests); `Ac3ConcurrencyTest.php` (20 processes); `test-output/concurrency-bulk-sends.txt`, `test-output/ledger-invariants.txt` |
| AC4 | D-31 emergency allowance and recovery exactly as specified | **PASS** | `Ac4EmergencyAllowanceTest.php` (4 tests: default 500 and segregated permission; term precedence; within the allowance, negative balance, one entry per use, notices and audit, refused past the allowance; renewal next term, partial and full recovery) |
| AC5 | Orange gated by EV-10; Fake used otherwise; no prices hardcoded | **PASS** | `Ac5ProviderGateTest.php` (3 tests, including the Fake provider refusing in production) |

The §13 manual check (a class SMS in demo1 with the Fake provider, then balance, history and the platform view) is **open**: see `MANUAL_CHECK.md`. It is not claimed.

## Reviews

All three reviews are in `docs/reviews/prompt-18-*.md`, and their resolution is in `REVIEW_RESOLUTION.md`.
- **Code reviewer: changes requested (3 blocking, 5 should-fix).**
  - B1–B3 and S1–S4 are fixed, each with a regression test.
  - S5 is recorded and not changed; the reason is in the resolution.
- **Security engineer: no critical findings; 2 high, 3 medium, 6 low.**
  - H1, H2 and M1–M3 are fixed, with tests.
  - L6 is fixed with an arch test.
  - L1, L3 and L4 are follow-up P18-F6.
  - L2 is accepted.
  - L5 is recorded for Prompt 40.
- **Chief architect: PASS WITH CONDITIONS, then PASS** (11 December 2026) after the four conditions were met (addendum in the review file).

## Tests

Final runs on the test stack, 11 December 2026, on the uncommitted branch at d02d4c9 plus the engine work (laravel/framework 13.46.0):

| Run | Result |
|---|---|
| `make test-fast` | Exit 0 |
| Hooks, Gitleaks, Pint, PHPStan | Hook fixtures 152/152 (required 14/14); Gitleaks: no leaks (positive control detected); Pint: 1,148 files; PHPStan: no errors |
| Pest | 1,626 passed (24,168 assertions), 0 failed, 0 skipped, in 1,888 s |
| Coverage gate | `app/Modules` 83.9 % of 15,731 statements; `app/Support` 90.3 % of 984 statements (minimum 60 % each); all of `app/` 84.4 % (informational) |
| Isolation group | 150 passed (613 assertions), in 1,035 s |
| `make e2e` | 67 passed (desktop Chromium and mobile), with the axe gate |
| `make scan` | Clean. Gitleaks: no leaks. Trivy fs and config: clean. Trivy images app, backup and tiles: no HIGH or CRITICAL. Composer audit: no advisories. npm audit: 0 |

The first full gate (same day) had 3 failures out of 1,626. All three were faults in this prompt's own work, and no test was weakened:
- Prompt 05 AC1 (two tests): the notification migration used `Schema::connection('tenant')`, which the schema check's parser does not read, and the P17-F6 cleanup helper failed after the S-1 test broke the provisioner connection on purpose. Both were fixed (see "Changed earlier tests").
- The new M2/M3 push test passed plain strings as channels; it now passes `Channel::Push`, as every caller does.

The second gate's browser run then failed the onboarding journey (desktop and mobile). The onboarding notices now really reach the applicant, at the same address as the first administrator, so the newest email there was no longer the invitation. The spec now finds the invitation by its subject; what it checks (the activation link in the invitation) is unchanged. The browser suite was then run again in full (67 passed). The Pest results above come from that second gate; only the browser spec changed after it.

**CI after the merge (N18-6).** PR #26 was merged while two CI checks were failing:
- Gitleaks found a sample web-push key in a new test. The local `make scan` had run before that commit existed.
- The Pest job hit CI's 30-minute limit, so CI never ran the isolation group. It passed locally (150 tests).

Both are fixed on `fix/p18-ci-gitleaks-timeout` (PR #27): an exact allowlist chosen by AfroLandTech, and a 60-minute limit. On PR #27, CI ran all 150 isolation tests (passed), then failed: `make isolation` ran the schema gate added in this prompt (P17-F6) on the CI runner instead of in the container. That is fixed by PR #28 (`fix/p18-isolation-schema-gate`), merged on 11 December 2026 after its CI passed every check: Pest, the isolation group, E2E, the security scanners, Pint, PHPStan, hooks and docs integrity.

New tests for Prompt 18:
- `tests/Acceptance/Prompt18`: 21 tests (AC1 3, AC2 5, AC3 5 + concurrency 1, AC4 4, AC5 3).
- `tests/Feature/Notifications`: 33 tests (review regressions 12, one of them a 13-case dataset; sending 7, consoles and callers 6, segments 5, scheduled and emergency 3).
- `tests/Feature/SmsCredits/CreditLedgerTest.php`: 16 tests.
- Isolation: `NotificationsIsolationTest`, 6 tests.
- Arch: `NotificationsThroughEngineTest` 3, `NotificationsForeignTablesTest` 2, `NoUnsafeJwtAlgorithmsTest` 1.
- Permission matrix: rows for the new routes.

Outputs are in `test-output/`, with SHA-256 values in `test-output/MANIFEST.md`.

### Concurrency evidence

`tests/Acceptance/Prompt18/Ac3ConcurrencyTest.php` starts 20 separate PHP processes at one shared start time (`tests/Fixtures/Notifications/concurrent-send.php`). They run against a scratch central database, and each sends one bulk SMS to the same school:

```
20 parallel processes each sent one bulk SMS (audience: parents, 4 guardians, 1 segment = 4 credits) in one school at 2026-12-11 10:04:09 UTC.
Balance before: 50 credits. Sent: 12 (48 credits). Refused before queueing: 8. Balance after: 2. Messages recorded by the Fake provider: 48.
Outputs: refused 4 2 | sent 4 01M9J8YKZRX9K5V0W0MCV0XWR4 | sent 4 01M9J8YM18SZWS67364WG0RV41 | sent 4 01M9J8YKTP72YAWPTWGY988GZR | sent 4 01M9J8YM9MGEECZE0WATH2B25A | sent 4 01M9J8YMJ9QKDAFP39DF5T2GDD | refused 4 2 | sent 4 01M9J8YMKVEHE0FBP8AWAQEYPM | sent 4 01M9J8YM9MVDXN3SNYS16T0B9T | refused 4 2 | sent 4 01M9J8YMD3704P6DWC0SV54W0H | refused 4 2 | sent 4 01M9J8YM7SKMMBEFNMAKR5H0ME | refused 4 2 | sent 4 01M9J8YM5QDA5SN5BSBDJ1885Z | sent 4 01M9J8YKP4QXNF0RMZVMNKN7HY | refused 4 2 | refused 4 2 | refused 4 2 | sent 4 01M9J8YKZJ38VX7KP3XY60XTAT
```

### Ledger invariant report

Written by the same test after the parallel sends (`p18LedgerInvariants()`):

```
Ledger invariant report after the parallel bulk sends (2026-12-11 10:04:09 UTC).
Checked for every account: cached balance = SUM(entries); consumption entries = credits consumed by reservations; every settled reservation is fully consumed or released; no open reservation; a negative balance only with emergency_use (D-31); no expiry entry type (D-29).

platform platform                   balance=0 cached=0 entries=0 consumed=0 reservations=0 open=0 unbalanced=0 emergency_use=0
school   01m9j8xvwkgjtqd29cqhqjnwp8 balance=2 cached=2 entries=49 consumed=48 reservations=12 open=0 unbalanced=0 emergency_use=0
Entry types present: consumption, topup_allocation (no expiry type exists, D-29).

All invariants hold.
```

### Changed earlier tests, each for a recorded reason

None of these was skipped or weakened.
- **Prompt 08 AC1:** adds the three Prompt 18 pilot entries (D9-1), as every prompt does.
- **`Feature/Identity/SmsFallbackTest`, `SecurityReviewFixesTest`:** the interim `FakeSmsGateway` is gone. Codes are now read from the Fake SMS provider, and the gateway is the engine adapter. SMS codes are still charged to the platform, now as ledger entries.
- **`Arch/CentralTableAllowListTest`:** the new central tables are added to the allow-list.
- **Permission matrix:** rows for the new routes.
- **`tests/e2e/onboarding.spec.ts`:** the invitation is found in Mailpit by its subject, because the applicant now also gets the application status emails at the same address. The journey and its checks are unchanged.
- **`tests/Support/DropsProvisionedSchools.php` (P17-F6, this prompt):** the teardown restores the provisioner connection as it was when the test started. The first full gate showed that Prompt 05 AC1 S-1 breaks that connection on purpose, so the cleanup failed with "access denied". The acceptance test is unchanged.

## External gates honoured

- **EV-10 (Orange agreement and credentials):**
  - the Orange adapter is refused and not built;
  - the Fake provider is used, and it refuses outside local and testing;
  - the post-acceptance refund is off;
  - the segment sizes are configuration, to be checked against the agreement.
- **EV-11 (prices):** no price or credit quantity is in code or configuration. Top-ups record the amount AfroLandTech agreed, entered by hand. Initial and plan allocations are entered by a platform administrator (D18-4).
- **Thresholds and send limits:** confirmed by AfroLandTech as D18-8 (11 December 2026), still editable.
- **Capacity:** none claimed. The 20-process count is a test setting.

## ADRs written

ADR 0023 (`docs/adr/0023-notification-engine-sms-credits.md`; the prompt says 0015, which was already used, N18-1). It was updated after the reviews: §2, §2a, §3, §4, §5 and §6. Implementation choices are labelled IMPL-REC.

## Deviations, open issues and questions for AfroLandTech

- **Decisions answered in the session:** D18-1 to D18-7 (10 December 2026) and D18-8, D18-9 (11 December 2026), recommended option each. Notes N18-1 to N18-5.
- **Questions answered after the gate (11 December 2026, recommended option each):**
  - Q-156 → D18-8: the alert thresholds and the two send limits (20 sends per school per minute, 6 parts) are confirmed.
  - Q-157 → D18-9, option (b): the "Permanent deletion is awaiting approval" notice is recorded and shown on the platform, not sent by SMS or email; the final warning stays the last external notice. The tenancy rule is unchanged (N18-5).
- **Open questions:** none left from Prompt 18.
- **Follow-ups:** P18-F1 to P18-F6 (`docs/decisions/2026-12-10-prompt-18-decisions.md`).
- **Found by the tests and fixed:**
  - N18-3: recipients sharing a phone left a reserved credit unsettled.
  - The first full gate found two faults in this prompt's own work; the acceptance tests were unchanged:
    - the notification migration's tables were invisible to the Prompt 05 schema check, so it now uses `Schema::create` like every other tenant migration;
    - the cleanup helper failed after the S-1 test broke the provisioner connection.

## Next prompt readiness

**Yes, with conditions.** Prompt 19 can start. Before Prompt 18 is merged:
1. Open the PR; CI must pass.
2. AfroLandTech must approve the PR.
3. A person must do the §13 manual check (`MANUAL_CHECK.md`).
