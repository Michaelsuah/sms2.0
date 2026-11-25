---
name: playwright-browser-testing
description: "End-to-end browser tests with Playwright in the Docker test stack, including mobile viewport, offline mode, and axe accessibility."
---

# playwright-browser-testing

Covers: Browser testing. Applies to AfroLandTech SMS 2.0 (architecture v1.4, `docs/architecture/`).

## Workflow
1. Tests in tests/e2e/<domain>/*.spec.ts; seed via artisan test seeder endpoint available only in testing env.
2. Use role fixtures (platform admin, DEO, school admin, teacher, sponsor, parent).
3. Mobile project: 360×640, 3G throttling.
4. Offline tests: context.setOffline(true), enter data, go online, assert sync states.
5. Attach traces/screenshots to docs/evidence on failure.

## Checklist
- [ ] No dependency on external internet
- [ ] Stable selectors (data-test attributes)

## Quality bar
E2E suite green in CI browser profile.

## Always
- Inspect existing code first; preserve valid work.
- Cite requirement IDs and § numbers.
- Never present placeholders as complete; never invent prices, agreements, legal answers or approvals.
