---
name: release-management
description: "Manage branches, tags, changelogs, phase gates and the execution register for the prompt programme."
---

# release-management

Covers: Release management. Applies to AfroLandTech SMS 2.0 (architecture v1.4, `docs/architecture/`).

## Workflow
1. Branch prompt/NN-slug from main; small commits referencing requirement IDs.
2. PR with acceptance checklist and evidence links; required reviews per AGENT_RESPONSIBILITY_MATRIX.
3. Merge only with CI green and review approvals.
4. Tag phase exits (phase-0, phase-1, …) and releases (vX.Y.Z).
5. Update IMPLEMENTATION_PROMPT_EXECUTION_REGISTER.md.

## Checklist
- [ ] No force-push to main
- [ ] Release notes list gated (EV) capabilities

## Quality bar
Register and tags consistent with git history.

## Always
- Inspect existing code first; preserve valid work.
- Cite requirement IDs and § numbers.
- Never present placeholders as complete; never invent prices, agreements, legal answers or approvals.
