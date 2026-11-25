---
name: ci-cd-pipeline
description: "Maintain GitHub Actions: lint, static analysis, tests (with MySQL/Redis), isolation suite, E2E, security scans, build artefacts."
---

# ci-cd-pipeline

Covers: CI/CD. Applies to AfroLandTech SMS 2.0 (architecture v1.4, `docs/architecture/`).

## Workflow
1. Jobs: pint --test; phpstan; pest (parallel, MySQL service with central+tenant DBs); isolation suite; npm ci + build; playwright (browser profile); gitleaks; trivy fs/config/image; composer/npm audit.
2. Required checks on main via branch protection.
3. Cache composer/npm.
4. Upload evidence artefacts (junit, coverage, playwright report).

## Checklist
- [ ] No production secrets in CI
- [ ] No deployment job without manual approval environment

## Quality bar
Pipeline green on main; red blocks merge.

## Always
- Inspect existing code first; preserve valid work.
- Cite requirement IDs and § numbers.
- Never present placeholders as complete; never invent prices, agreements, legal answers or approvals.
