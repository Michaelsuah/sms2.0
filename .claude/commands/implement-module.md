---
description: "Implement the next module task following the standard execution protocol"
argument-hint: "<prompt-number> [task]"
disable-model-invocation: true
---
Read `planning/prompts/PROMPT_$0_*.md` and `planning/prompts/_EXECUTION_PROTOCOL.md`.
1. Verify entry conditions in the execution register.
2. Inspect existing code/tests; summarise what exists.
3. Plan tasks; delegate to specialist agents listed in the prompt.
4. Implement with tests (tests first for rules), feature-gate and authorize server-side.
5. Run `make test`; fix failures.
6. Run /code-review and, for sensitive modules, /security-audit.
7. Update docs, traceability and evidence; report.
