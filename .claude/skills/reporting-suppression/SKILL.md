---
name: reporting-suppression
description: "Build reports and governance analytics on aggregated snapshots with the single shared small-count suppression layer (D-59) and completeness labels."
---

# reporting-suppression

Covers: Reporting and analytics. Applies to AfroLandTech SMS 2.0 (architecture v1.4, `docs/architecture/`).

## Workflow
1. Define indicators in versioned report definitions (source module, calculation, period, owner).
2. Tenant-scoped aggregation job computes counts/rates by dimensions; writes snapshot rows to central DB (no identifiers).
3. All above-school outputs (dashboards, tables, exports, downloads, public pages) pass through SuppressionService: cells 1–4 suppressed; complementary suppression when totals/filters/subtraction would reveal; isolating filters return suppressed.
4. Attach completeness label (Complete/Incomplete n missing/Unverified) and coverage statement.
5. Exports: PDF/XLSX with user, scope, date, completeness headers; audited.

## Checklist
- [ ] Governance never queries school DBs live
- [ ] Threshold not configurable below platform standard
- [ ] Payroll and financial-category data excluded cross-tenant

## Quality bar
Property tests: no combination of two outputs recovers a 1–4 value.

## Always
- Inspect existing code first; preserve valid work.
- Cite requirement IDs and § numbers.
- Never present placeholders as complete; never invent prices, agreements, legal answers or approvals.
