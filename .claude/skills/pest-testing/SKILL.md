---
name: pest-testing
description: "Write Pest unit, feature, architecture and acceptance tests for AfroLandTech SMS 2.0 including multi-tenant fixtures and golden data."
---

# pest-testing

Covers: Automated testing. Applies to AfroLandTech SMS 2.0 (architecture v1.4, `docs/architecture/`).

## Workflow
1. Use the TenantTestCase helpers (create two tenants A and B per test class where isolation matters).
2. Name acceptance tests tests/Acceptance/PromptNN/<Criterion>Test.php — one test per acceptance criterion.
3. Golden tests for calculations: fixtures in tests/Fixtures/golden/*.json with expected outputs.
4. Concurrency tests using parallel processes or repeated transactions for counters.
5. Arch tests: modules don't depend on forbidden layers; tenant models extend TenantModel; no dd/dump/ray.
6. Run in Docker: make test (parallel).

## Checklist
- [ ] Tests assert behaviour, not implementation details
- [ ] No real personal data; factories with Liberian-plausible fake data
- [ ] Time frozen for date logic (D-20 schedule)
- [ ] Failing test written first for bugs

## Quality bar
Suite green; acceptance tests never skipped or deleted to pass.

## Always
- Inspect existing code first; preserve valid work.
- Cite requirement IDs and § numbers.
- Never present placeholders as complete; never invent prices, agreements, legal answers or approvals.
