# Notification Engine, SMS sending and SMS credits (Prompt 18)

Modules `app/Modules/Notifications` (school and platform), `app/Modules/SmsCredits` (central) and the adapters in `app/Integrations/Sms` and `app/Integrations/Push`. Design and reasons: ADR 0023. Requirements NOT-01, NOT-02, COM-04, COM-05, SMS-01 to SMS-05. Sections §12, §16.1, §22. Session decisions D18-1 to D18-7: `docs/decisions/2026-12-10-prompt-18-decisions.md`. Quick guide for school administrators: `docs/guides/sending-sms-and-checking-credits.md`. Orange: `docs/integrations/orange-sms.md`.

Features: `platform.sms` (platform console), `sms` (school sending, history, credits) and `sms.emergency` (Emergency SMS), all released as pilot. `results.parent_grade_change_sms` stays in development until Prompt 21 sends it.

## For other modules: sending a notice

Never send mail, SMS or push yourself. `tests/Arch/NotificationsThroughEngineTest.php` fails the build if you do. Raise a request instead:

```php
// Inside a school (the resolved tenant):
app(NotificationEngine::class)->raise(new NotificationRequest(
    NotificationTypes::FEATURE_NOTICE,                                  // a type registered in Catalog/NotificationTypes
    [RecipientSpec::group('holders', ['permissions' => ['x.y']])],      // or user(), guardian(), staff(), phone(), group('class', …)
    'features',                                                          // your module key: used for usage reports
    ['feature' => 'Timetable', 'summary' => '…'],                        // template values
    idempotencyKey: 'feature-notice:'.$history->id,                      // the same event never sends twice
));

// From platform code, for one school (queued, after commit, never throws):
app(NotificationEngine::class)->raiseFor($tenant, $request);
```

- **New notification type:** add it to `NotificationTypes` with its allowed and default channels and the AfroLandTech default templates (placeholders `{name}`). Schools may change channels and wording within what the type allows.
- **Failure never rolls back your action.** Requests are recorded after commit; delivery happens on the queue.
- **SMS cost** is charged to the school (`Billing::School`) unless the recipients have no school (`Billing::Platform`, D18-2). Security codes use `SecurityMessenger` / `SmsGateway` (bound to the engine), billed `PlatformSecurity`, and are never refused.
- **Phone numbers** are normalised to `+231…`, stored encrypted on the delivery, shown masked (`+231 •••• 4567`), and never put in URLs or logs.
- **Pending items:** scheduled SMS appear in the feature-deactivation preview (`ScheduledSmsPendingItems`).

## For other modules: credits

`App\Modules\SmsCredits\Api\SmsAccounts`: `openForNewSchool($tenantId)` (called by provisioning) and `summary($tenantId)`. Only the engine reserves and settles credits (`CreditLedger`). Nothing else writes to the ledger.

## Data

School database: `notification_requests`, `notification_deliveries` (one per request, channel and address; status queued → sent → delivered, or failed with `pre_acceptance` | `post_acceptance`), `notification_attempts`, `notifications` (inbox), `sms_messages`, `sms_recipients`, `notification_templates`, `sms_templates`, `notification_preferences`, `push_subscriptions` and `scheduled_notifications`.

Central database:

| Table | What | Rules |
|---|---|---|
| `sms_credit_accounts` | One per school, plus one platform account | `cached_balance` changes only with an entry, under a row lock |
| `sms_credit_ledger` | Allocations, adjustments, consumption, refunds, emergency use and recovery | Append-only (model plus MySQL triggers); quantities only; no expiry type |
| `sms_reservations` | One hold per message: reserved, consumed, released, emergency part | Unique per message; settled when nothing is outstanding |
| `sms_emergency_allowances`, `sms_platform_terms` | The allowance per school and term; AfroLandTech's fallback terms | |
| `sms_provider_messages` | Provider message id → school and delivery, for delivery reports; goodwill review | No text, no number |
| `sms_capacity_purchases`, `sms_alerts`, `sms_settings` | Capacity bought, alerts, platform-set values | |
| `platform_notification_*`, `platform_sms_*` | The same engine tables for recipients with no school | |
| `fake_sms_outbox` | What the Fake provider accepted (encrypted) | Development and tests only |

## Jobs and schedule

| Job / command | When | What |
|---|---|---|
| `SendSchoolDelivery`, `ProcessPlatformNotification` | Queue `notifications` / `notifications-priority` | One delivery per job, with retries (`alt.sms.retry_backoff`) |
| `RaiseSchoolNotification`, `ApplyDeliveryReport` | Queue `notifications` | Tenant-aware, carry the school id |
| `notifications:dispatch-scheduled` | Every minute | Queues scheduled sends whose time has come |
| `sms:reconcile` | Daily 01:30 | Corrects cached balances against the sum, fails stuck deliveries (releasing their credits), raises unusual-consumption alerts, reports stale reservations |

The worker listens to `notifications-priority` first (`compose.yaml`).

## Configuration (`config/alt.php` → `sms`, `push`)

Segment sizes (D18-3), `max_segments`, settings defaults (emergency allowance 500, unusual multiplier 3 and minimum 100, D18-6, confirmed D18-8), `provider` (`fake`), `refund_undelivered_after_acceptance` (false until EV-10), `webhook_secret`, `sends_per_minute`, `retry_backoff`, `stale_reservation_hours`. VAPID keys come from the environment. Platform administrators change the settings on the console. Each change is audited with a reason.

## Permissions

School: `sms.send`, `sms.send_bulk`, `sms.emergency` (segregated, granted individually), `sms.history_view`, `sms.credits_view`, `notifications.configure`. Platform: `sms.view`, `sms.allocate` (with `sms.view`). Every page and action checks the permission, the feature state (Read-only allows reading only) and, for class messages, the sender's class scope.

## Tests

`tests/Acceptance/Prompt18` (AC1–AC5 and the 20-process concurrency test with the ledger invariant report), `tests/Feature/Notifications`, `tests/Feature/SmsCredits`, `tests/Isolation/NotificationsIsolationTest.php` and `tests/Arch/NotificationsThroughEngineTest.php`. Fixtures: `tests/Fixtures/Notifications`.
