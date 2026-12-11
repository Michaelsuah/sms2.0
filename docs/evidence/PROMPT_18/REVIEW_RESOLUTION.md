# Prompt 18 — review resolution

Three independent reviews ran on 10 December 2026 against the uncommitted branch `prompt/18-notification-engine-sms` (governance rule 9: money (the SMS credit ledger), public endpoints (delivery reports, push subscribe), tenancy and authorization changed):

- code-reviewer: B1–B3, S1–S5 and three nits (`docs/reviews/prompt-18-code-review.md`);
- security-engineer: H1–H2, M1–M3, L1–L6 (`docs/reviews/prompt-18-security-review.md`);
- chief-architect: findings 1–6, verdict PASS WITH CONDITIONS (`docs/reviews/prompt-18-architecture-review.md`).

No finding needed a new product answer. The security review asked AfroLandTech to choose for M1 (encrypt, or accept plaintext). Encrypting is the safe default that changes no behaviour (the columns are never searched), so it was done; nothing was accepted as a risk.

The regression tests are in `tests/Feature/Notifications/ReviewFindingsTest.php` unless another file is named.

## Code review

| ID | Severity | Finding | Resolution | Test |
|---|---|---|---|---|
| B1 | Blocking | Cancelling a scheduled send could race with dispatching it: SMS sent uncharged, settlement throws | Fixed. `cancelScheduled` locks the `scheduled_notifications` row inside the tenant transaction, re-checks it is still pending, and releases the reservation only when the cancel took effect | B1 test |
| B2 | Blocking | School delivery jobs had no `failed()` hook; an accepted SMS could end up released as pre-acceptance | Fixed. `SendSchoolDelivery::failed()` gives up inside the school's context. `giveUp()` and the `sms:reconcile` sweep check for a `sms_provider_messages` row for the delivery: if the provider accepted it, it is settled as consumed (D-30), otherwise released. Acceptance is recorded once through a conditional `sending → sent` update followed by settle (`DeliveryRunner::confirmAccepted`) | B2 test; `ConsoleAndCallersTest` (stuck delivery, lost queue message) |
| B3 | Blocking | After a refused send the compose key was not renewed, so a retry said "already sent" | Fixed. `SendSmsPage` renews the key after every send attempt; a request that failed earlier says "This message was not sent. Change it, or write it again, and send it." | B3 test |
| S1 | Should-fix | Every recipient without a phone shared one key, so only one "skipped" row was kept | Fixed. With no address the key is `none:<kind>:<id or label>` | S1 test |
| S2 | Should-fix | A reservation could stay open if processing was interrupted | Fixed. `sms:reconcile` releases stale open reservations whose message has no queued, sending or (due) scheduled delivery, and reports "Stale reservations released: N" | S2 test |
| S3 | Should-fix | A very early delivery report could be lost | Fixed. `applyReport` accepts a delivery still `sending` and confirms acceptance first (same `confirmAccepted` step as B2) | B2/S3 test |
| S4 | Should-fix | A scheduled platform request would never be sent | Fixed. `record()` refuses `scheduledFor` outside the school store: "Only school messages can be scheduled." | S4 test |
| S5 | Should-fix (suspicion) | Sweeping by `updated_at` could mark a delivery still in backoff as failed | Not changed; recorded. With the shipped settings (5 tries, backoff 30 s, 2, 10 and 30 minutes (`alt.sms.retry_backoff`), `stale_reservation_hours` 24) the last retry runs about 42 minutes after the first try, so none can still be pending after 24 hours. The outcome is only a status, never a credit error (the reviewer agrees: "safe for credits"). Revisit if the backoff or the stale age is changed | — |
| Nit 1 | Nit | Ledger events are dispatched inside the locked transaction | Kept on purpose: the audit and alert rows must roll back with the entry. The lock stays short (no network call inside it) | — |
| Nit 2 | Nit | `refundUndelivered` does not reduce unrecovered emergency use | Documented in ADR 0023 §5. The refund is off until EV-10 (`alt.sms.refund_undelivered_after_acceptance = false`); the interaction is settled with the provider terms | — |
| Nit 3 | Nit | The cancel audit uses the message cost, not the released amount | No change: only a scheduled message can be cancelled, and nothing of it has been consumed, so the cost is the released amount | B1 test (balance after cancel) |

## Security review

| ID | Severity | Finding | Resolution | Test |
|---|---|---|---|---|
| H1 | High | SSRF through stored push endpoints | Fixed. `App\Integrations\Push\PushEndpoints::allowed()`: https only, port 443 or none, no user information, no IP literal, host on `alt.push.allowed_hosts` (the browser push services). Checked when the subscription is stored and again in `WebPushProvider` before sending; the HTTP client does not follow redirects and has timeouts | H1 dataset (13 endpoints); H1 HTTP test (422 / 204) |
| H2 | High | The `guardian` audience skipped assignment scope | Fixed. A single guardian needs school-wide scope, or a guardian of a learner in a class within the sender's class scope (`SchoolDirectory::guardianInSections`) | H2 test |
| M1 | Medium | Message text stored as plaintext beside encrypted delivery copies | Fixed. `notifications.body` and `sms_messages.body` (school and platform stores) use the `encrypted` cast; migration comments updated | M1 test |
| M2 | Medium | The push payload carried notice content | Fixed. A push carries the generic title "You have a new notice" and the link `/notifications`; the notice is read in the app | M2/M3 test |
| M3 | Medium | Subscriptions revoked on any failure | Fixed. `PushProvider::send` returns `PushOutcome` (Sent, Expired, Failed); only Expired (404/410) revokes | M2/M3 test |
| L1 | Low | Webhook has no replay window | Deferred: P18-F6, with the real provider (EV-10, Prompt 40). Applying a report is idempotent (final status only once) | — |
| L2 | Low | A push subscription can move between users of one school | Accepted. Moving needs the secret endpoint of that browser; the expected case is a shared school device where a different person signs in, and the newer user should then get the notices | — |
| L3 | Low | Push lookup hash keyed on `app.key` | Deferred: P18-F6 (Prompt 30, when push is switched on) | — |
| L4 | Low | Recipient preview has no rate limit | Deferred: P18-F6 (Prompt 30) | — |
| L5 | Low | Ledger triggers can be dropped by a DB user with DDL rights | Recorded in ADR 0023: a migration-only DDL user in production is part of Prompt 40 | — |
| L6 | Low | `web-token` pulls the unsecured `none` and RSA1_5 algorithms | Arch test bans both in `app/`, `config/` and `routes/`. `composer audit` and Trivy run in `make scan` | `tests/Arch/NoUnsafeJwtAlgorithmsTest.php` |

## Architecture review

| ID | Severity | Resolution |
|---|---|---|
| 1 | Condition | Fixed. ADR 0023 §2a lists each foreign table read (`users`, `guardians`, `student_guardians`, `enrollments`, `class_sections`, `staff`, `tenants`, `schools`, `districts`, `counties`, `central_users`, `onboarding_records`), read-only, as an IMPL-REC exception. `tests/Arch/NotificationsForeignTablesTest.php` pins the list and forbids writes to them. Moving to module read APIs is P18-F5 |
| 2 | Condition | Fixed. ADR 0023 §2 lists every ledger column, states the guarantee (no message text, no phone numbers), and records `agreed_amount` as AfroLandTech commercial data (D-32), not school finance (D-71). The triggers cover `sms_credit_ledger` and `sms_capacity_purchases` |
| 3 | Condition | Fixed. ADR 0023 §2 states that `fake_sms_outbox` is never written outside local and testing. `Ac5ProviderGateTest` now asserts that the Fake provider refuses in production and that the outbox stays empty |
| 4 | Condition | Fixed. `sends_per_minute` 20 and `max_segments` 6 are in ADR 0023 §6 as IMPL-REC values, and Q-156 now asks AfroLandTech to confirm them |
| 5, 6 | Pass | No action |

The architect's conditions were documentation and test only. A first re-check found the `open-questions.md` Q-156 row still missing the two send limits; after that fix the chief architect's verdict is **PASS** (11 December 2026), recorded in the addendum of `docs/reviews/prompt-18-architecture-review.md`. Its further note (the arch test does not see other modules' Eloquent models `SchoolUser` and `ClassLevel`) is part of P18-F5.
