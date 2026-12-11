# Prompt 18 §13 — manual verification (to be done by a person)

Status: **open**. §13 asks for a class SMS sent with the Fake provider in demo1, then a look at the balance, the history and the platform view. This is a check by a real person of the wording and the result on screen. The automated tests below do not replace it.

What the automated tests already show:
- Every audience, bulk permissions, queues, scheduled SMS, templates, tracking, failed handling, history, usage and reporting: `tests/Acceptance/Prompt18/Ac2CapabilitiesTest.php`.
- The ledger and its invariants, including 20 parallel bulk sends: `tests/Acceptance/Prompt18/Ac3LedgerTest.php` and `Ac3ConcurrencyTest.php`.
- Emergency SMS (D-31): `tests/Acceptance/Prompt18/Ac4EmergencyAllowanceTest.php`.
- Orange gated, the Fake used, no price in code: `tests/Acceptance/Prompt18/Ac5ProviderGateTest.php`.
- Pages, console and isolation: `tests/Feature/Notifications`, `tests/Isolation/NotificationsIsolationTest.php`.

Use a local development stack only, never production. No SMS reaches a phone: the Fake provider records messages only.

## Before you start

1. Run `make up`, then use the `run-demo` skill (`php artisan demo:accounts`) to get the accounts: the platform administrator and the demo1 **admin** (School Administrator).
2. As the platform administrator, open **Features** and make sure **SMS** is active for demo1. Activate it if not.
3. Give the platform administrator `sms.view` and `sms.allocate` if they do not have them.
4. demo1 needs a class with learners whose guardians have phone numbers. Register two or three learners if there are none (`docs/guides/register-a-learner.md`, `docs/guides/classes-subjects-and-sponsors.md`).

## Steps

1. Platform → **SMS credits** → **Schools**.
   - Expected: demo1 is listed, under "Initial allocation pending" if it never received credits.
2. Press **Allocate or correct** on demo1. Enter a top-up of 50 credits, a reference such as *TEST-001*, and optionally an agreed amount and currency. Press the allocate button.
   - Expected: a success message. demo1 shows a balance of 50 and is no longer pending.
3. Sign in as the demo1 administrator → **Send SMS**. Choose **Parents of a class** and the class, and type a short message.
   - Expected: **Before you send** shows the number of recipients, 1 part, the cost (recipients × 1) and Available 50.
4. Press **Send message**.
   - Expected: a success message with the number of recipients and the credits used. The message appears under **Your recent messages**.
5. **SMS history**: open the message's **Recipients**.
   - Expected: each guardian is listed with a masked number (+231 •••• 1234) and the status *Sent*. The report shows module *sms*, the credits used and a delivery rate.
6. **SMS credits**.
   - Expected: the balance is 50 minus the cost. Usage by *Part of the system*, *Person* and *Day* shows the same credits. **Allocation history** shows the top-up with its reference.
7. Type a message long enough to need more credits than are left, or choose a larger audience.
   - Expected: the shortfall is shown in plain words, and the send button is disabled.
8. Platform → **SMS credits** → **Usage**.
   - Expected: demo1's usage appears by module and date, and by county and district.
9. Note anything unclear, hard to find, or worded in a way an administrator might misread.

Record the date, the person and the result here. Pass: every "Expected" above holds and the wording was understood without help.

| Date | Person | Device / screen | Result | Notes |
|---|---|---|---|---|
| | | | | |
