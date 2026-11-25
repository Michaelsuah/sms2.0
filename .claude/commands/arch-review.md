---
description: "Architecture compliance review of the current branch or a given path against v1.4"
argument-hint: "[path-or-prompt-number]"
disable-model-invocation: true
---
Use the chief-architect agent and the alt-architecture-compliance skill.
1. Scope: `$ARGUMENTS` (default: `git diff main...HEAD`).
2. List requirement IDs and § sections touched.
3. Apply the §33.2 foundations checklist and §9.2.1 data placement rules; check relevant D-xx decisions and EV gates.
4. Write `docs/reviews/arch-$(date +%F)-<scope>.md` with PASS/FAIL per item and § citations.
5. Print a one-paragraph verdict. Do not edit application code.
