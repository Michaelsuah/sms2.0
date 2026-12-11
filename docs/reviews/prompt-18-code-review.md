# Prompt 18 — code review

Reviewer: code-reviewer (independent agent), 10 December 2026, against the uncommitted branch `prompt/18-notification-engine-sms`. The report is copied verbatim. The resolution of each finding is in `docs/evidence/PROMPT_18/REVIEW_RESOLUTION.md`.

---

## Prompt 18 code review (Notification Engine + central SMS credit ledger): verdict is CHANGES REQUESTED

This was a static review only. I did not run any tests or Docker. I read the diff against `main`, the uncommitted changes and the new files. Requirements checked: NOT-01, NOT-02, SMS-01 to SMS-04, COM-04, COM-05; §12.1 to §12.5, D-29 to D-31, D18-5.

### Blocking

**B1. Cancelling a scheduled send can race with dispatching it, so messages go out without being charged and settlement fails** (verified by reading the code)
- Where: `app/Modules/Notifications/Engine/NotificationEngine.php:181-194` (`cancelScheduled`).
- Cause: the PENDING row is read without a lock and is not checked again inside the transaction. `dispatchScheduled` (lines 200-212) locks the row and moves the deliveries to `queued`.
- Scenario: the cancel loads PENDING, then dispatch commits and queues the jobs. The cancel then overwrites the status to CANCELLED, but its delivery update matches no rows because none are still `scheduled`. `releaseAll` then releases the whole reservation.
- Result: the queued jobs send the SMS. Then `settle($id, segments, 0)` throws "Settling more credits than the reservation still holds" (`CreditLedger.php:157-158`). The provider accepted the messages but nothing was consumed, and each job ends in an exception. This breaks §12.5 and D18-5.
- Fix: inside the tenant transaction, use `lockForUpdate()` on the ScheduledNotification row, re-check that it is PENDING, and refuse if not. Release the reservation only when the cancel actually took effect.

**B2. School delivery jobs have no `failed()` hook, so failures hold credits and can end up as free SMS** (verified by reading the code)
- Where: `app/Modules/Notifications/Jobs/SendSchoolDelivery.php`. Only `SendPlatformDelivery` calls `giveUp()`. `ProcessSchoolNotification` has no hook either.
- Cause: in `DeliveryRunner::sms()` (`:138-150`) the ProviderMessage is saved, then the delivery is set to `sent`, then `settle()` runs. These are separate writes and none of them is in a transaction.
- Scenario: any non-transient exception or a killed worker after the provider accepted leaves the delivery in `sending`. Retries do nothing because the claim needs `queued` (`:48-51`), so the job "succeeds". The credits stay reserved for 24 hours. Then `sms:reconcile` calls `giveUp` (`ReconcileSmsCommand::sweep`), which releases them as pre-acceptance (D-30) even though the provider accepted the SMS.
- Result: the school is never charged, and the delivery report is ignored because `applyReport` needs status `sent`.
- Fix:
  - Add `failed()` to `SendSchoolDelivery` (with the tenant context).
  - In the sweep, check for a ProviderMessage row with this `delivery_id` before treating a delivery as pre-acceptance. If one exists, settle it as accepted.
  - Record "accepted" and settle as one step: write ProviderMessage and set `sent` in one tenant transaction, then settle, and have reconcile re-settle any `sent` deliveries whose reservation is still open.

**B3. After a refused send, the compose key is never renewed, so retrying fails with a false message** (verified by reading the code)
- Where: `SendSmsPage.php:79-90` renews `composeKey` only on success. `NotificationEngine::send` (`:126-129`) returns the existing failed record because of the idempotency key, then throws "This message was already sent."
- Scenario: a send is refused for insufficient credits, AfroLandTech tops up, the sender presses Send again and is told the message was already sent.
- Fix: renew `composeKey` whenever a send is refused or throws, or have `record()` treat a `failed` request with the same key as replaceable.

### Should-fix

**S1. Senders lose the per-recipient "no phone" rows** (verified by reading the code)
- Where: `NotificationEngine.php:260-266` together with `ResolvedRecipient::key()`.
- Cause: every recipient without a phone gets the same key (HMAC of `'phone:'`), and the same applies to email. The unique index `one_delivery_per_recipient_channel` keeps the first row, and `persist()` silently drops the rest (`:417-418`).
- Result: the history shows one skipped row instead of N. The outcome's `skipped` count (`:357`) no longer matches the stored rows. This weakens §12.3 "failed SMS handling".
- Fix: when there is no address, key on `kind:id`.

**S2. A reservation can be left open if processing is interrupted** (suspicion; I traced the path but did not reproduce it)
- Where: `materialize()` reserves on central (`:319`) before the tenant `persist()`.
- Scenario: a worker killed between those two steps leaves an open reservation. Reconcile only counts and logs stale reservations (`ReconcileSmsCommand`), so the school's available balance stays lower indefinitely.
- Fix: after the stale age, release open, unscheduled reservations that have no matching `sms_messages` row.

**S3. A delivery report that arrives very quickly can be lost** (suspicion: the window is milliseconds)
- Where: `DeliveryRunner.php:141-147`.
- Cause: the ProviderMessage row is committed before the delivery becomes `sent`. A report arriving in that gap is marked applied in `DeliveryReports`, but `applyReport` returns early, so the delivery stays `sent` forever.
- Fix: set the delivery to `sent` before saving the ProviderMessage, or put both in one transaction.

**S4. Scheduled platform requests would never be sent** (suspicion; I did not confirm that platform callers can set `scheduledFor`)
- Where: `persist()` creates a ScheduledNotification only for the school store (`:435`).
- Result: a scheduled platform request would sit in `scheduled` forever with credits reserved.
- Fix: refuse `scheduledFor` for platform requests.

**S5. Sweeping by `updated_at` can fail deliveries that are still being retried** (suspicion)
- Where: the sweep uses `updated_at`, and the retry path re-saves the delivery as `queued`.
- Result: a delivery with a long backoff and a large `stale_reservation_hours` could be failed while a retry is still pending. That is safe for credits but gives the wrong status.

### Nits
- The ledger emits events (`LowBalanceReached`, `EmergencyCreditsUsed`) inside the locked central transaction, and the listeners write audit and alert rows under the account lock. This is correct because rollbacks undo them, but it makes the lock last longer. Consider `Event::dispatch` after commit.
- `refundUndelivered` (behind a config flag, EV-10) does not reduce `unrecoveredEmergency` when the refunded credits were emergency use. Document this or handle it.
- `SmsSending::cancel` audits `credits_released` using `cost_credits` from the whole message, not the amount actually released.

### Verified correct (read end to end)
- **Reservation arithmetic** (`CreditLedger::reserve`/`settle`, `:94-196`): the emergency split (ordinary part first, emergency part released first), the `ordinaryLeft` derivation, the outstanding check, and the settlement status all hold. I worked through a sample with balance 10 and cost 15, where one recipient fails.
- **Locking:** every mutation runs in a central transaction with `SELECT ... FOR UPDATE` on the account and the reservation. Deadlock retries re-read their state.
- **Recovery:** `allocate` recovers `min(quantity, -before, debt)` as a zero-quantity entry, so the balance stays the plain sum of entries (D-31).
- **Dedupe and costing:** the preview dedupes the same way as the planner. Interactive `send()` is not wrapped in a tenant transaction, so a reservation cannot outlive a rolled-back caller.
- **Duplicate processing:** the second `persist` hits the request lock and its reservation is released (`:342-346`).
- **Delivery reports:** each report is applied once through the conditional ProviderMessage status update. Signature check, throttle, and no tenant in the URL.
- **Authorization:** `SmsSending` checks school staff of the resolved tenant, the feature, `sms.send`, `send_bulk`, class assignment scope, and emergency permission plus feature, server-side. Routes carry `authz.permission`. Platform console actions use `requireAllocate`/`requireView` (`SmsCreditAdministration`).
- **AC3 concurrency test:** it runs 20 separate processes against their own scratch databases, so it really proves there is no overspend under concurrent sends.

### Not covered by tests
I found no tests for B1 (the cancel/dispatch race), B2 (a job crashing after the provider accepted, and the sweep), B3 (retry after refusal) or S1 (several recipients with no phone). Each fix should come with one.

Files: `/home/afrolandtech/projects/sms2.0/app/Modules/Notifications/Engine/NotificationEngine.php`, `/home/afrolandtech/projects/sms2.0/app/Modules/Notifications/Engine/DeliveryRunner.php`, `/home/afrolandtech/projects/sms2.0/app/Modules/Notifications/Jobs/SendSchoolDelivery.php`, `/home/afrolandtech/projects/sms2.0/app/Modules/Notifications/Console/ReconcileSmsCommand.php`, `/home/afrolandtech/projects/sms2.0/app/Modules/Notifications/Livewire/School/SendSmsPage.php`, `/home/afrolandtech/projects/sms2.0/app/Modules/Notifications/Recipients/ResolvedRecipient.php`, `/home/afrolandtech/projects/sms2.0/app/Modules/SmsCredits/Ledger/CreditLedger.php`
