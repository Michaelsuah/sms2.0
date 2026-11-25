---
name: code-review-checklist
description: "Independent review checklist for AfroLandTech SMS 2.0 diffs (correctness, architecture, security, tests, placeholders)."
---

# code-review-checklist

Covers: Code review. Applies to AfroLandTech SMS 2.0 (architecture v1.4, `docs/architecture/`).

## Workflow
1. Read the prompt's acceptance criteria and the diff (git diff main...HEAD).
2. Run tests and static analysis.
3. Apply the checklist; classify findings Blocking / Should-fix / Nit.
4. Write docs/reviews/PROMPT_NN-review.md.

## Checklist
- [ ] Requirement IDs addressed and traceable
- [ ] No TODO/FIXME/NotImplemented/placeholder in delivered paths
- [ ] Authorization server-side incl. Livewire actions
- [ ] Tenant scoping on every query/job/file
- [ ] Money/IDs/codes handled per skills
- [ ] Tests assert the acceptance criteria; no weakened/skipped tests
- [ ] Migrations safe
- [ ] No secrets, no debug calls
- [ ] Docs updated

## Quality bar
No Blocking items open at merge.

## Always
- Inspect existing code first; preserve valid work.
- Cite requirement IDs and § numbers.
- Never present placeholders as complete; never invent prices, agreements, legal answers or approvals.
