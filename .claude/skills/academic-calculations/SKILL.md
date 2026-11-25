---
name: academic-calculations
description: "Implement and verify school-configurable formulas, results, ranking, promotion rules, vacation school and descriptive assessment without hardcoded national rules."
---

# academic-calculations

Covers: Academic calculations. Applies to AfroLandTech SMS 2.0 (architecture v1.4, `docs/architecture/`).

## Workflow
1. Formula = whitelisted expression over named variables (P1..Pn, EXAM, PERIOD_AVG, SEM1, SEM2); parse to AST; evaluate with decimal arithmetic; configurable rounding.
2. Store formula version with approval (who/when); lock once results calculated.
3. Results recalculated only from finalized grades; store calculated values with the formula version used.
4. Ranking: finalized only; tie method configurable (shared with gap / without gap); disabled → not shown.
5. Promotion: ordered rules, first match wins, default outcome; simulation in a read-only transaction; approval locks.
6. Vacation school: separate result rows linked to yearly result.
7. Descriptive levels: descriptor scales/domains; no numeric rule; promotion by approved decision.

## Checklist
- [ ] School A formula ((P1+P2+P3)/3)+(EXAM/2) reproduces doc example
- [ ] Illustrative rule table in §10.4.8 yields expected outcomes
- [ ] Rule change never alters finalized/approved outcomes
- [ ] Financial category never an input

## Quality bar
Golden tests pass; fuzz tests show parser rejects anything outside the grammar.

## Always
- Inspect existing code first; preserve valid work.
- Cite requirement IDs and § numbers.
- Never present placeholders as complete; never invent prices, agreements, legal answers or approvals.
