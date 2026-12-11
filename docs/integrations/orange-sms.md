# Orange SMS — adapter contract and what the agreement must provide

Status: **Gated — EV-10.** No Orange agreement, API documentation, sender ID or credential exists yet, and none is assumed (governance rule 5). Until EV-10 is recorded in `docs/decisions/external-inputs/`, `OrangeSmsProvider` delivers nothing:

- `SmsProviders` refuses `alt.sms.provider = orange`, naming EV-10;
- the adapter's `canDeliver()` returns false and its `send()` refuses;
- its delivery-report webhook returns 404.

Every environment uses `FakeSmsProvider`. Register row: INT-R01. Design: ADR 0023 §7.

## The contract every SMS provider implements

`App\Integrations\Sms\SmsProvider`:

| Method | What the engine expects |
|---|---|
| `key(): string` | A short lowercase key (`fake`, `orange`), used in the webhook path `/integrations/sms/{key}/reports`. |
| `canDeliver(): bool` | True only when configured with real credentials. The engine never hands a message to a provider that cannot deliver. |
| `send(OutboundSms $message): SmsSendResult` | One message to one number (E.164 `+231…`). The result is one of three: **accepted** (with the provider's message id), **rejected** before acceptance (not charged, D-30), or `TransientSmsFailure` thrown for an outage (retried with backoff; on the last try the credits are released). `priority` marks Emergency SMS. `reference` is the engine's own id and must never be shown to the recipient. |
| `verifyWebhook(Request): bool` | Proves a delivery report came from the provider (signature, shared secret or certificate as the agreement specifies). Unverified reports get 403. |
| `parseReports(Request): list<DeliveryReport>` | Provider message id, delivered or undelivered, and an optional short error code. At most 500 are processed per request. Repeats are ignored. |

Phone numbers and message text are `#[\SensitiveParameter]`; an adapter never logs them. Credentials come from the environment or secret files only, never from code or the database.

## What the Orange agreement must provide before the adapter is built (Prompt 40)

1. **API documentation:** endpoint, authentication (token flow, expiry), the request format for single and bulk sends, and the response codes that mean accepted, rejected or "retry".
2. **Sender ID(s):** approved alphanumeric sender name(s) and whether a school may have its own.
3. **Delivery reports:** whether they exist, how they are pushed or polled, how they are signed, and their status vocabulary.
4. **Charging rule for undelivered messages (D-30):** whether AfroLandTech is charged for a message Orange accepted but could not deliver. If not, `alt.sms.refund_undelivered_after_acceptance` is switched on and undelivered messages are refunded automatically. Until then they are listed for goodwill review.
5. **Segment rules:** confirm 160/70 characters for one part and 153/67 per part for longer messages (D18-3), and the maximum number of parts.
6. **Throughput limits:** messages per second or minute, and the size of bulk batches.
7. **Unicode and character set:** GSM-7 extension handling and UCS-2 support.
8. **Prices and capacity purchases:** recorded by AfroLandTech by hand (`sms_capacity_purchases`). No price is entered in code (D-32).
9. **Sandbox access** for the Prompt 40 adapter tests, and the production credentials, handed over through the secrets process.
10. **Data processing terms:** retention of message content and numbers by Orange, and the location of processing.

## Switching on (after EV-10)

1. Build `OrangeSmsProvider` against the documentation, with sandbox tests.
2. Add it to `SmsProviders::AVAILABLE` and remove it from `GATED`.
3. Set `ALT_SMS_PROVIDER=orange` and the credentials in the environment.
4. Set the webhook secret.
5. Run the manual check: one SMS to a test phone, then the delivery report.
