---
name: financial-integrity
description: "Rules for money: decimal arithmetic, dual currency with immutable dated rates, ledgers, allocations, maker-checker, reversals, and separation of AfroLandTech subscription records from school accounts."
---

# financial-integrity

Covers: Financial transaction integrity. Applies to AfroLandTech SMS 2.0 (architecture v1.4, `docs/architecture/`).

## Workflow
1. Represent money as Money(amount decimal-string, currency) with explicit rounding per currency.
2. Every monetary record stores original amount+currency, rate reference/value if converted, converted operating-currency amount.
3. Rates: insert-only, dated; rates in use never edited.
4. Ledgers append-only; balance = SUM(entries); corrections by reversal entries with reason.
5. Allocations: deterministic, idempotent (idempotency key + unique constraints), never exceed outstanding.
6. Maker-checker: preparer ≠ approver, thresholds from configuration.
7. Write invariant tests (sum of allocations = payment − unallocated; ledger never negative except emergency SMS within allowance).

## Checklist
- [ ] No floats anywhere in money paths
- [ ] No price/fee/rate hardcoded
- [ ] School code never writes central ledger; central never posts into school accounts
- [ ] D-71: no income category option; duplicate check across workflows

## Quality bar
Property-based tests on allocation and ledger invariants pass for randomized inputs.

## Always
- Inspect existing code first; preserve valid work.
- Cite requirement IDs and § numbers.
- Never present placeholders as complete; never invent prices, agreements, legal answers or approvals.
