---
name: ux-accessibility
description: "Review screens for beginner-first usability (\u00a730.3) and accessibility (\u00a730.5, \u00a724.1) including low-bandwidth behaviour."
---

# ux-accessibility

Covers: UI/UX review + accessibility. Applies to AfroLandTech SMS 2.0 (architecture v1.4, `docs/architecture/`).

## Workflow
1. Walk the task as a first-time user with limited computer experience; count clicks and levels.
2. Check labels, help text, examples, empty states, error wording.
3. Run axe-core via Playwright on the page; fix serious/critical.
4. Keyboard-only pass: tab order, focus visible, modals trap focus and restore.
5. Throttle to 3G in Playwright; check page weight and time-to-usable.
6. Record results in docs/evidence/PROMPT_NN/ux-a11y.md.

## Checklist
- [ ] Plain language; no jargon
- [ ] Required fields marked
- [ ] Errors next to fields in simple words
- [ ] Contrast ≥ WCAG AA
- [ ] Touch targets ≥ 44px
- [ ] No raw JSON/SQL/stack traces

## Quality bar
0 serious/critical axe violations; documented manual keyboard pass.

## Always
- Inspect existing code first; preserve valid work.
- Cite requirement IDs and § numbers.
- Never present placeholders as complete; never invent prices, agreements, legal answers or approvals.
