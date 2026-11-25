---
name: notifications-sms
description: "Use and extend the central Notification Engine (SMS-first, push, in-app, email) and SMS credit ledger with send-time reservation."
---

# notifications-sms

Covers: SMS and notification integration. Applies to AfroLandTech SMS 2.0 (architecture v1.4, `docs/architecture/`).

## Workflow
1. Modules emit a NotificationRequest (type, recipients, template key, data, channels, idempotency key).
2. Engine resolves template, channels (per school config), segments × recipients cost, reserves credits atomically, queues per channel.
3. Adapters: SmsProvider (Orange first; Fake for tests), WebPush, InApp, Mail.
4. Track status per recipient/channel/attempt; retry with backoff; release/refund per D-30.
5. Emergency SMS: permission check; allowance (500/term) → negative balance; recovery entries on next allocation; notify AfroLandTech + school admin.

## Checklist
- [ ] GSM-7 160 / Unicode 70 segment calc
- [ ] No duplicate notification per (event, recipient, channel)
- [ ] Failure never rolls back the triggering business action
- [ ] Message content stays in school DB; ledger in central DB holds quantities only

## Quality bar
Concurrency test proves no overspend; recovery/carry-forward tests pass.

## Always
- Inspect existing code first; preserve valid work.
- Cite requirement IDs and § numbers.
- Never present placeholders as complete; never invent prices, agreements, legal answers or approvals.
