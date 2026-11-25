---
name: alt-requirements-traceability
description: "Extract requirements from the v1.4 document and maintain requirement \u2192 code \u2192 test \u2192 evidence traceability; use when starting/finishing a module or auditing completeness."
---

# alt-requirements-traceability

Covers: Requirements extraction + traceability. Applies to AfroLandTech SMS 2.0 (architecture v1.4, `docs/architecture/`).

## Workflow
1. Load planning/requirements-analysis/requirements_data.py rows for the module.
2. For each row, locate implementing code (grep by class/route) and the test(s) that prove it.
3. Run those tests; capture output into docs/evidence/PROMPT_NN/.
4. Update docs/traceability/TRACEABILITY_MATRIX.md: Req ID | code refs | test refs | status (Not started/Partial/Done/Gated-EV) | evidence path.
5. List gaps: missing tests, stubs, placeholders, EV-gated capabilities.
6. If you find a requirement not in the catalogue, add it to requirements_data.py with its § and regenerate (python3 -I planning/requirements-analysis/generate.py).

## Checklist
- [ ] Every row has a § source
- [ ] Done only with a passing test reference
- [ ] Placeholders/TODO/NotImplemented counted as Not done
- [ ] EV-gated items show their gate and safe interim behaviour
- [ ] IMPL-REC rows not presented as product decisions

## Quality bar
Zero rows Done without evidence; zero untraced in-scope requirements at phase exit.

## Always
- Inspect existing code first; preserve valid work.
- Cite requirement IDs and § numbers.
- Never present placeholders as complete; never invent prices, agreements, legal answers or approvals.
