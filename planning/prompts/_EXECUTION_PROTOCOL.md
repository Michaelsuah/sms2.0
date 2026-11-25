# Standard Execution Protocol (applies to every prompt)

Paste a prompt file into Claude Code, or run `/implement-module NN`. This protocol is binding, and each prompt adds its own specifics.

## A. Before changing anything
1. Read `CLAUDE.md`, `.claude/rules/00-governance.md`, this protocol and the prompt.
2. Confirm the **dependencies** and **conditions before proceeding** listed in the prompt against `planning/IMPLEMENTATION_PROMPT_EXECUTION_REGISTER.md`. If they are not met, **stop** and report what is missing.
3. Re-read the architecture sections the prompt lists, from the authoritative document. Don't rely on memory.
4. **Inspect the existing code**: `git log --oneline -20`, `git status`, the relevant directories, and the tests. Write a short "current state" note. Preserve valid existing work and don't rewrite it without a reason you can state.
5. Create the branch `prompt/NN-<slug>` from `main`. Set the execution register row to `In progress`.

## B. While implementing
6. Work in small commits that reference requirement IDs, e.g. `feat(TEN-03): tenant resolver`.
7. Delegate to the agents the prompt names. Critical components get independent review (see `planning/AGENT_RESPONSIBILITY_MATRIX.md`).
8. Write tests **with** the code. Acceptance tests go in `tests/Acceptance/PromptNN/`, one per acceptance criterion and named after it.
9. Every new endpoint, Livewire action, job, file path, export or map query gets authorization, a feature gate, tenant scoping and an isolation test (from Prompt 05 onward).
10. When you need an external input (price, agreement, legal answer, authorization, measurement), implement the **safe interim behaviour** from the risk register and record the gate. Never invent the value.
11. Write technical choices that the document doesn't fix as ADRs (`docs/adr/NNNN-*.md`). Label them as implementation recommendations.

## C. Finishing
12. Run `make test` (Pint check, PHPStan, Pest including the isolation group) and, where the prompt requires it, `make e2e`. Fix every failure. Never skip or weaken a test.
13. Run `/code-review`. For sensitive prompts, also run `/security-audit` and `/tenant-isolation-test`. Resolve every blocking finding.
14. Run `/verify-requirements NN` and update `docs/traceability/TRACEABILITY_MATRIX.md`.
15. Store evidence in `docs/evidence/PROMPT_NN/`: test output (junit or text), coverage summary, screenshots where useful, review reports, and a checklist mapping each acceptance criterion to its evidence.
16. Update documentation (`/docs-update NN`) and `CHANGELOG.md`.
17. Open a PR. Merge only when CI is green and the required reviews are approved. Set the register row to `Passed` (or `Passed with recorded deferrals`, listing only EV-gated items).

## D. Final report (required format, saved to `docs/evidence/PROMPT_NN/REPORT.md` and printed)
```
# Prompt NN — <title> — Final Report
Status: Passed | Passed with recorded deferrals | Blocked
Branch/PR/commit:
Current state found at start: <summary>
Requirements addressed: <IDs with Done/Partial/Gated-EV>
What was built: <bullets with file paths>
Database changes: <central / tenant migrations>
Tests: <counts by suite; command; result>  Isolation: <n tests, result>
Acceptance criteria: <each criterion → PASS + evidence path>
Reviews: <code-review / security / architecture verdicts>
External gates honoured: <EV IDs + safe interim behaviour>
ADRs written:
Deviations / open issues / questions for AfroLandTech:
Next prompt readiness: <yes/no + why>
```
Never claim anything in the report that isn't backed by evidence.
