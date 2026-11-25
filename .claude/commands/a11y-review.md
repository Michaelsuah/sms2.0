---
description: "Accessibility check with axe-core and keyboard pass"
argument-hint: "<route-or-module>"
disable-model-invocation: true
---
Run Playwright + @axe-core/playwright on `$ARGUMENTS` pages (desktop and 360×640). Then keyboard-only pass (tab order, focus visibility, modal focus trap), colour-only status check, labels. Zero serious/critical violations required. Save report to docs/evidence.
