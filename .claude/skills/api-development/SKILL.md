---
name: api-development
description: "Build authenticated, tenant-scoped JSON endpoints (PWA sync, webhooks, map GeoJSON, public verification) with idempotency, validation and rate limits."
---

# api-development

Covers: API development. Applies to AfroLandTech SMS 2.0 (architecture v1.4, `docs/architecture/`).

## Workflow
1. Version under /api/v1; group by domain.
2. Authenticate (session for PWA same-origin, signed webhooks for providers).
3. Resolve tenant before any query; reject any cross-tenant identifier unless audited platform context.
4. Validate input; return problem+json style errors without internals.
5. Require Idempotency-Key header for retryable writes; store via the idempotency store.
6. Rate limit per user/IP/consumer.
7. Contract-test with Pest; document in docs/api/.

## Checklist
- [ ] No internal numeric IDs in public responses (use opaque/UUID)
- [ ] GeoJSON [lon,lat]
- [ ] Webhook signature + replay window
- [ ] Pagination on lists

## Quality bar
Every endpoint has auth, validation, rate-limit and isolation tests.

## Always
- Inspect existing code first; preserve valid work.
- Cite requirement IDs and § numbers.
- Never present placeholders as complete; never invent prices, agreements, legal answers or approvals.
