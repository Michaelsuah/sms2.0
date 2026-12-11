# ADR 0023 — Notification Engine, SMS sending and the central SMS credit ledger

- Status: Proposed (Prompt 18). Accepted when AfroLandTech merges the PR.
- **Type:** implementation recommendation. It changes no confirmed decision (D-01…D-71). Every choice the document leaves open is marked **[IMPL-REC]**. The session decisions D18-1 to D18-7 and notes N18-1… are in `docs/decisions/2026-12-10-prompt-18-decisions.md`.
- **Date:** 10 December 2026 (Prompt 18). The prompt names "ADR 0015"; that number was already used by Prompt 11, so this is ADR 0023 (N18-1).
- Requirements: NOT-01, NOT-02, COM-04, COM-05, SMS-01, SMS-02, SMS-03, SMS-04, SMS-05, INT-01. Sections: §12, §12.1–§12.6, §13.5, §16.1, §18.1, §22, §29.A.1, §29.A.3. Decisions: D-29, D-30, D-31, D-32, D6-3, D18-1…D18-7. External dependencies: EV-10 (Orange agreement), EV-11 (credit quantities per plan).

## 1. Context

§12 requires one central, SMS-first engine for every message the product sends: in-app, SMS, web push and email. Modules raise requests and never send anything themselves. SMS is paid for with credits that AfroLandTech allocates to each school, held in a central, append-only ledger (§12.5). Credits never expire (D-29). A message is charged only once the provider accepts it (D-30). An Emergency SMS may go beyond the balance within a per-term allowance (D-31). No SMS price exists yet (D-32). The launch provider is Orange, but its agreement, API documentation and credentials do not exist yet (EV-10), so nothing about the provider may be invented.

## 2. Modules and data placement

| Where | What |
|---|---|
| `app/Modules/Notifications` (tenant + platform) | The engine (`Engine/NotificationEngine`), delivery runner, templates, recipients directory, school pages, platform inbox and console, jobs, commands. |
| `app/Modules/SmsCredits` (central) | The credit ledger (`Ledger/CreditLedger`), emergency terms, settings, alerts, the platform administration and reports. |
| `app/Integrations/Sms`, `app/Integrations/Push` | Provider adapters behind interfaces: `SmsProvider` (Fake; Orange gated), `PushProvider` (VAPID web push). |

**Tenant tables** (each school's own database): `notification_requests`, `notification_deliveries`, `notification_attempts`, `notifications` (inbox), `sms_messages`, `sms_recipients`, `notification_templates`, `sms_templates`, `notification_preferences`, `push_subscriptions` and `scheduled_notifications`. Message text, phone numbers (encrypted) and recipients stay in the school database.

**Central tables:** `sms_credit_accounts`, `sms_credit_ledger`, `sms_reservations`, `sms_emergency_allowances`, `sms_platform_terms`, `sms_capacity_purchases`, `sms_provider_messages`, `sms_alerts`, `sms_settings`, `fake_sms_outbox`, plus `platform_notification_*` and `platform_sms_*` for messages to platform, governance and applicant recipients, which have no school.

**What the central ledger holds.** The guarantee is **no message text and no phone numbers**. A ledger row holds:
- the account, entry type and quantity;
- the billing, the source module, the sender id and a display of the actor (a person's name for a platform allocation);
- the message reference, reservation and related-entry ids, and the term;
- for allocations, a free-text reason and the agreement reference.

`agreed_amount` and `agreed_currency` are AfroLandTech commercial data, recorded centrally by hand (D-32). They are not school finance, so the D-71 separation holds.

**`fake_sms_outbox`** is created in every environment but written only in local development and tests. `FakeSmsProvider::canDeliver()` is false anywhere else, and `send()` refuses. `tests/Acceptance/Prompt18/Ac5ProviderGateTest.php` asserts both in a simulated production environment. The rows hold the accepted text and number, encrypted.

**`platform_sms_allocations` [IMPL-REC].** The prompt lists `platform_sms_allocations`. The platform's own credits are one account of `account_type = platform` in `sms_credit_accounts`, with entries in the same ledger. It has the same append-only rule and the same reservation (D18-2), so one set of code and invariants serves both.

## 2a. Tables of other modules read directly [IMPL-REC] (architecture review finding 1)

All of these reads stay in one database and never write. `tests/Arch/NotificationsForeignTablesTest.php` pins the list and fails on any write to a foreign table.

- **School database:**
  - `users`, `guardians`, `student_guardians`, `enrollments`, `class_sections` and `staff` resolve recipients (`SchoolDirectory`).
  - `staff` also links a staff member to their account (`DeliveryRunner`).
  - The models `SchoolUser` and `ClassLevel` provide senders' names and level choices.
- **Central database:**
  - `tenants`, `schools`, `districts`, `counties` and `central_users` provide names and places for the console and reports.
  - `onboarding_records` provides the applicant contact for onboarding notices.

Moving these reads to read APIs of the owning modules (Guardians, Enrollment, Classes, Staff — `Staff\Api\TeachingStaff` exists) is follow-up **P18-F5**.

## 3. The ledger (SMS-01, SMS-04, D-29)

- **Entry types:** `plan_allocation`, `topup_allocation`, `adjustment` (± with a mandatory reason), `consumption`, `refund`, `emergency_use`, `emergency_recovery`. There is **no expiry type** (D-29), and a test asserts the enum.
- **Append-only** in two layers. The model refuses update and delete (`AuditImmutableException`). MySQL triggers created by the central migration refuse `UPDATE` and `DELETE` on `sms_credit_ledger` and `sms_capacity_purchases`. Production must run DDL under a separate migration user, so the application user cannot drop the triggers (security review L5; Prompt 40). A correction is a new reasoned `adjustment` (`SmsCreditAdministration::adjust`).
- **Balance = SUM(quantity).** `sms_credit_accounts.cached_balance` is a materialised cache, changed only in the same transaction as the entry. `sms:reconcile` (nightly, 01:30) recomputes the sum, corrects any drift and logs it.

## 4. Reservations and atomicity (SMS-02) [IMPL-REC]

- **Reservations live in their own table** (`sms_reservations`), not as ledger entry types. The prompt offers both options. Keeping reservations separate means the ledger only records money that really moved: a reservation is a hold, and holds are released far more often than they are consumed.
- **Lock:** every reservation, settlement, allocation and adjustment runs in one central transaction holding `SELECT … FOR UPDATE` on the account's `sms_credit_accounts` row (`CreditLedger::locked`). Available = `cached_balance − open ordinary reservations`. A Redis script was not chosen: the row lock is enough at the expected volume, and it keeps one source of truth.
- **Send time:** the engine plans every delivery and costs the message as **segments × recipients**, counting one SMS per phone number. It reserves the whole cost **before anything is queued**. If the reservation is refused (`InsufficientCredits`), nothing is recorded or queued, and the sender sees the shortfall and the options: send to fewer people, or ask AfroLandTech for a top-up.
- **Exactly once [IMPL-REC]:** after the provider accepts a message, its `sms_provider_messages` row is written first. Then `DeliveryRunner::confirmAccepted` moves the delivery from `sending` to `sent` by a conditional update, and only the caller that wins it charges the credits. That caller may be the worker, an early delivery report, the job's `failed()` hook or `sms:reconcile`. A delivery whose job gives up is charged if its provider-message row exists, and released otherwise. A worker that dies inside the millisecond gaps leaves the school under-charged by that message, never charged twice. `sms:reconcile` releases, after the stale age, any reservation whose message has nothing left waiting or being sent (a worker that died before the message was recorded).
- **Settlement (D-30):** each delivery settles its own segments exactly once. Accepted by the provider → `consumption` (the ordinary part first, then `emergency_use`). Refused before acceptance, or failed after every retry → released (the emergency part first, so a negative balance stays as small as possible). After acceptance, an undelivered message stays charged and is listed for platform goodwill review. An automatic `refund` only happens once `alt.sms.refund_undelivered_after_acceptance` is switched on after the Orange agreement confirms it (EV-10).
- **Scheduled SMS (D18-5):** reserved when scheduled. Cancelling releases everything. `notifications:dispatch-scheduled` runs every minute. Scheduled sends are pending items in the feature-deactivation preview (`ScheduledSmsPendingItems`).
- **Proof:** 20 separate PHP processes each send a bulk SMS against one 50-credit balance. Exactly ⌊50/4⌋ = 12 are sent and 8 refused, and the balance never goes below zero (`tests/Acceptance/Prompt18/Ac3ConcurrencyTest.php`). The ledger invariant report is written by the same test.

## 5. Emergency SMS (D-31, SMS-03)

- Segregated permission `sms.emergency`, granted individually, plus the separate feature `sms.emergency`. An emergency send goes on the `notifications-priority` queue and cannot be scheduled.
- It uses the ordinary balance first, then the term allowance: `emergency_allowance_credits` in `sms_settings`, default **500** per school per term, editable by platform administrators. A negative balance results. Each use is its own `emergency_use` entry with the sender, the message reference and the term key.
- **Term (D18-1):** the school's top-level dated period on today's date, else its active academic year, else the platform term table (`sms_platform_terms`, entered on the console). With no term at all, an emergency send can use only the ordinary balance, and the sender is told why.
- **Recovery:** every allocation, plan or top-up, records an `emergency_recovery` entry (quantity 0, `recovered_quantity` = what this allocation covers). Whatever is not covered carries forward to the next allocation.
- The allowance renews each term because it is counted per term key, and it is never added to the ordinary balance. Ordinary sends stay refused at or below zero.
- **Refund after acceptance and emergency debt:** the D-30 goodwill refund of an accepted but undelivered message (`CreditLedger::refundUndelivered`) is off until EV-10 (`alt.sms.refund_undelivered_after_acceptance = false`). When it is switched on it adds credits but does not reduce the unrecovered emergency use; whether a refund of emergency credits should count as recovery is settled with the provider terms (code review nit 2).
- Each use is audited (`sms.emergency_used`, platform domain). It raises an alert and notifies the school's holders of `sms.credits_view` and AfroLandTech's holders of `sms.allocate`/`sms.view`, once per message.

## 6. Engine design (NOT-01, NOT-02, COM-04, COM-05)

- **Requests:** `NotificationRequest` carries the type, recipient specifications (users, guardians, staff, phone, groups: class, level, parents, teachers, staff, school, permission/role holders), source module, data, channels, priority, schedule, an idempotency key and billing. One request is recorded per (module, idempotency key). Deliveries are unique per (request, channel, recipient address), so a repeated event never sends twice.
- **Channels (§12.1):** in-app always; SMS, push and email as the notification type allows and the school's preference chooses (`notification_preferences`, configured under Notification settings). Templates (`notification_templates`) are AfroLandTech defaults that a school may override, with a placeholder check.
- **Queues:** `notifications` and `notifications-priority`, one job per delivery (`SendSchoolDelivery`, tenant-aware, carrying the tenant id). Retries back off per `alt.sms.retry_backoff`. The final failure releases the credits. Every attempt is recorded (`notification_attempts`) with timestamps on the delivery (queued, sent, delivered, failed). Failed deliveries stay visible to the sender with their reason (§12.3 "failed SMS handling").
- **A failure never rolls back the business action.** Requests are dispatched after commit (`raiseFor`). Listeners and adapters catch and report their own errors.
- **Platform recipients** (platform users, applicants, governance) use the platform store (`platform_notification_*`). Their SMS bills the platform account (D18-2, §12.6). Security SMS (`platform_security`) is never refused, may go below zero, and raises a platform alert.
- **Delivery reports:** `POST /integrations/sms/{provider}/reports`. Unknown or gated providers get 404. The request must carry an HMAC signature (shared secret from the environment only, else 403). Reports are capped at 500, repeats are ignored, and each report is applied in the school that sent the message (`sms_provider_messages.tenant_id`).
- **Push:** VAPID keys from the environment only. Subscriptions are stored per signed-in user with the endpoint hashed for uniqueness and keys encrypted.
  - Endpoints are accepted only on the browser push-service hosts in `alt.push.allowed_hosts`: HTTPS, port 443, no IP literal, no user information. The host is checked again before each send, with redirects off (security review H1, no server-side request forgery).
  - The payload is a generic title and a link, never the notice text (M2).
  - Only an expired subscription is revoked (M3).
  - Delivery to devices is completed in Prompt 30.
- **Rate limit (D18-8):** `sms-send:{tenant}`, at most `alt.sms.sends_per_minute` = **20** interactive send requests per school per minute. **Longest message (D18-8):** `alt.sms.max_segments` = **6** parts, so one send cannot drain a balance by accident. Both were implementation recommendations; AfroLandTech confirmed them with the alert thresholds on 11 December 2026 (Q-156 → D18-8).
- **Addresses:** one SMS per phone number and one email per address in a request (N18-3). A recipient without the address keeps its own "skipped" row.
- **Scope of single-guardian messages:** a sender without school-wide scope may message a guardian only of a learner enrolled in one of their assigned classes, as for class messages (security review H2).
- **At rest:** message and notice text (`sms_messages.body`, `notifications.body` and their platform copies) and every delivery's address and text are encrypted (security review M1).

## 7. Providers (EV-10, D-32, INT-01)

- `FakeSmsProvider` records accepted messages (encrypted) in `fake_sms_outbox` and never reaches a phone. It is the only selectable provider.
- `OrangeSmsProvider` exists only as the gate. `SmsProviders` refuses `orange` until EV-10 is met. The adapter's `canDeliver()` returns false and its `send()` refuses. Nothing about Orange's API is invented. `docs/integrations/orange-sms.md` lists what the agreement must supply.
- **No price is hardcoded (D-32).** A top-up records the quantity, a reference, and optionally the amount AfroLandTech agreed, entered by hand as a decimal string with a currency from `alt.money.currencies`. Nothing computes a price, and an acceptance test scans the SMS code and configuration for price, tariff or per-credit identifiers.

## 8. Consoles and authorization

- **Platform** (`/platform/sms`, feature `platform.sms`): `sms.view` gives balances by school, county and district, usage by module, county, district and date, alerts, undelivered review, capacity reconciliation and the platform account. `sms.allocate` adds allocation and top-up (with agreed amount and reference), reasoned adjustment, capacity purchases, platform terms, settings and goodwill review. All of it is audited in the platform domain. Changing tabs and choosing a school are property updates, not actions, so a Read-only feature still allows reading.
- **School** (feature `sms`): Send SMS (`sms.send`; `sms.send_bulk` for level, parents, teachers, staff and school-wide; a class must be in the sender's scope unless the role is school-wide), SMS history (own messages always; all with `sms.history_view`), SMS credits (`sms.credits_view`: balance, usage by module, user and date, allocation history, low-balance threshold; the school can never change its balance), Notification settings (`notifications.configure`, feature `school_configuration`), and the notices inbox.
- **Provisioning:** `stepSmsAllocation` opens the school's account and lists it as "initial allocation pending" (D18-4). The provisioning step itself stays `pending_hook` with the platform instruction, because the quantity is entered by a person (EV-11).

## 9. Earlier callers moved to the engine (prompt task 10)

Prompt 06 security messages and MFA SMS (`EngineSecurityMessenger`, `EngineSmsGateway`), Prompt 08 feature notices, Prompt 12 onboarding notices, Prompt 13 lifecycle and manual-export notices, and Prompt 16 identity review requests all go through the engine adapters. The interim `Log*`, `FakeSmsGateway` and `DefaultSecurityMessenger` classes are removed. `tests/Arch/NotificationsThroughEngineTest.php` fails any direct Mail, Notification, SMS-provider, push or `mail()` use outside the engine.

A school in Pending Deletion cannot be opened for notices (the resolver allows only the approved deletion), so its `pending_deletion` notice is recorded but not sent outside the platform; the final warning, sent while Archived, is the last external notice (N18-5; AfroLandTech confirmed this as D18-9, Q-157 option (b), on 11 December 2026). A deleted school gets nothing, because its database is gone.

`LifecycleNotice.external_delivery` keeps the value `pending_engine`, which now means "handed to the engine". The Prompt 13 AC4 acceptance test pins that value, and the engine tracks the delivery itself.

## 10. Alternatives considered

- **Reservation as ledger entries** (reservation and release types): rejected (§4). It would put every hold and release into the permanent money record.
- **A Redis Lua counter with DB confirmation:** rejected for now (§4). It is a second source of truth, and the row lock is enough.
- **A separate `platform_sms_allocations` table:** rejected (§2). The platform account is one more account of the same ledger.
- **Reserving scheduled SMS at send time:** rejected by D18-5.

## 11. Consequences and follow-ups

- Orange delivery waits for EV-10. Until then no SMS reaches a phone in any environment.
- Plan allocations are manual until Prompt 26 (D18-4, EV-11).
- P18-F1 teacher "message my class's guardians" (Prompt 29). P18-F2 registry vacancy and code-limit alerts are still delivered as log and audit only. P18-F3 the pending-registrations notice type (P16-F11) exists but has no caller yet. P18-F4 real SMS usage on the platform schools list. P18-F5 module read APIs instead of direct reads (§2a). AfroLandTech confirmed the alert thresholds and the two send limits as D18-8 (Q-156).
- The independent reviews and their resolution are in `docs/evidence/PROMPT_18/REVIEW_RESOLUTION.md`.
