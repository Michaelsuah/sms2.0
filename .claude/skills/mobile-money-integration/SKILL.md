---
name: mobile-money-integration
description: "Implement AfroLandTech subscription payment channels behind a provider-agnostic adapter with manual verification always available; never invent provider APIs or terms."
---

# mobile-money-integration

Covers: Mobile Money integration. Applies to AfroLandTech SMS 2.0 (architecture v1.4, `docs/architecture/`).

## Workflow
1. Interface MobileMoneyProvider: initiate, queryStatus, verifyWebhook, parseStatement.
2. Ship ManualVerificationProvider and FakeProvider first.
3. Real adapters (Orange Money, Lonestar MTN MoMo) only when docs/decisions/external-inputs/ contains the signed-agreement record and sandbox credentials are provided via secrets.
4. Webhooks: signature verification, replay protection, idempotent processing by provider transaction ID.
5. Never mark payment successful from a user-entered reference; require provider confirmation or authorized manual verification (second approver above threshold).

## Checklist
- [ ] Unique provider reference + idempotency key
- [ ] LRD payments store LRD amount, rate, USD credited
- [ ] Reconciliation queue for unmatched

## Quality bar
Contract tests pass against FakeProvider; no production credentials in repo.

## Always
- Inspect existing code first; preserve valid work.
- Cite requirement IDs and § numbers.
- Never present placeholders as complete; never invent prices, agreements, legal answers or approvals.
