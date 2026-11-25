---
description: "Independent code review of the current branch"
argument-hint: "[base-branch]"
disable-model-invocation: true
---
Use the code-reviewer agent with code-review-checklist on `git diff <base>...HEAD`, where <base> is `$ARGUMENTS` or `main` when no argument is given. Run tests and phpstan. Classify findings Blocking/Should-fix/Nit; write docs/reviews/<branch>-review.md. Merge is not allowed with Blocking findings.
