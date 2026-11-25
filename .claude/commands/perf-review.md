---
description: "Performance check with k6 and query analysis (local/staging only)"
argument-hint: "<scenario>"
disable-model-invocation: true
---
Use performance-engineer with performance-testing. Run `tests/load/$ARGUMENTS.js` against local or staging only; collect p50/p95, error rate, queue wait, DB slow queries; compare to §24.1 targets; write docs/performance/<date>-$ARGUMENTS.md. No capacity claims beyond measured evidence.
