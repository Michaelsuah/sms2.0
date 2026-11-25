---
paths:
  - "tests/**"
  - "phpunit.xml"
  - "playwright.config.*"
---
# Testing
- Acceptance tests live in `tests/Acceptance/PromptNN/`. They must never be deleted, skipped (`->skip()`, `markTestSkipped`) or weakened without a recorded AfroLandTech decision. The guard hook asks for confirmation before any edit here.
- Use factories with fake, Liberian-plausible data. Never use real personal data.
- Freeze time for date rules (for example, D-20 day 106/120).
- Isolation tests use the `isolation` group. Golden calculation fixtures live in `tests/Fixtures/golden/`.
