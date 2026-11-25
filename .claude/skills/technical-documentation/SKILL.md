---
name: technical-documentation
description: "Write and maintain developer docs, ADRs, runbooks and plain-language role guides for AfroLandTech SMS 2.0."
---

# technical-documentation

Covers: Technical documentation. Applies to AfroLandTech SMS 2.0 (architecture v1.4, `docs/architecture/`).

## Workflow
1. Per prompt: update docs/modules/<module>.md (purpose, data placement, permissions, feature key, jobs, tests).
2. ADRs in docs/adr/NNNN-title.md (context, decision, consequences, § references).
3. Runbooks in docs/runbooks/ with exact commands.
4. Role quick guides in docs/user-guides/<role>.md — short, printable, plain language.
5. CHANGELOG.md entry per prompt.

## Checklist
- [ ] Never describe EV-gated features as available
- [ ] Commands copy-pasteable

## Quality bar
A new engineer can run, test and deploy (staging) from docs alone.

## Always
- Inspect existing code first; preserve valid work.
- Cite requirement IDs and § numbers.
- Never present placeholders as complete; never invent prices, agreements, legal answers or approvals.
