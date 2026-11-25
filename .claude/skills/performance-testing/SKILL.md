---
name: performance-testing
description: "Plan and run k6 load tests and profiling for AfroLandTech SMS 2.0 against local/staging only; record benchmarks, never assume capacity."
---

# performance-testing

Covers: Performance testing. Applies to AfroLandTech SMS 2.0 (architecture v1.4, `docs/architecture/`).

## Workflow
1. Scenarios: morning attendance peak; grade entry burst; bulk SMS queueing; report card Print All; PWA sync storm; LMS PDF/video + live session token issuing.
2. Measure p50/p95 response, error rate, queue wait, DB latency, CPU/RAM.
3. Compare against §24.1 targets (page <3s, server <1s for common tasks on 3G profile).
4. Write docs/performance/<date>-report.md with environment specs.

## Checklist
- [ ] Never against production or third parties
- [ ] State the environment; no extrapolated school counts

## Quality bar
Each run reproducible from tests/load scripts.

## Always
- Inspect existing code first; preserve valid work.
- Cite requirement IDs and § numbers.
- Never present placeholders as complete; never invent prices, agreements, legal answers or approvals.
