---
name: alt-architecture-compliance
description: "Check a design, prompt or diff against the AfroLandTech SMS 2.0 v1.4 architecture and decision register before and after implementation."
---

# alt-architecture-compliance

Covers: Architecture compliance. Applies to AfroLandTech SMS 2.0 (architecture v1.4, `docs/architecture/`).

## Workflow
1. Identify the requirement IDs and § sections the change touches (REQUIREMENTS_CATALOGUE.md).
2. Read those § sections in the authoritative document (convert with python-docx if needed; never edit the .docx).
3. Check the 12 foundations in §33.2 one by one (see checklist).
4. Check data placement against §9.2.1 (CDB vs SDB vs FS) and the four allowed cross-tenant paths.
5. Check the relevant decisions in §32 (D-xx) and §26.2 gates.
6. Write a verdict: PASS, or FAIL listing each violation with § citation and the smallest compliant fix.

## Checklist
- [ ] Database-per-school; no school-operational table in central DB
- [ ] Learner IDs generated only centrally
- [ ] Codes/IDs permanent strings; 99-district limit
- [ ] Issued documents immutable; grade changes, ledgers, audit append-only
- [ ] Exactly three grade sheets
- [ ] Authorization server-side (role+permission+scope+feature state)
- [ ] Four separate authorization domains
- [ ] Subscription billing separate from school finance (D-71 only bridge)
- [ ] No live media via PHP/MySQL or on main VPS
- [ ] No binary files in MySQL
- [ ] Governance from snapshots with 1–4 suppression
- [ ] Deactivation never deletes data
- [ ] No invented prices/agreements/legal answers; EV gates honoured

## Quality bar
Every FAIL cites a § and a decision ID where relevant. IMPL-REC items are labelled as such, never as product decisions.

## Always
- Inspect existing code first; preserve valid work.
- Cite requirement IDs and § numbers.
- Never present placeholders as complete; never invent prices, agreements, legal answers or approvals.
