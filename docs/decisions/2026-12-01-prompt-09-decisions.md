# Prompt 09 — decisions, implementation notes and follow-ups (1 December 2026)

Written by Claude Code during Prompt 09 (design system, component library and dashboard layouts). Implementation recommendations are in ADR 0012. Nothing here changes a confirmed decision (D-01…D-71).

## Decisions answered by AfroLandTech in the session (1 December 2026)

Each was asked with a recommended option; AfroLandTech chose the recommended option.

| ID | Question | Decision | Open question |
|---|---|---|---|
| D9-1 | **Dashboard release status vs Prompt 08 AC1.** Prompt 08 says "the prompt that builds a module moves it to pilot", but its acceptance test AC1 asserted that *only* `platform.features` is released. Keeping Dashboard in development would hide every school dashboard widget (including the guided setup checklist) in real use. | Dashboard (`dashboard`) moves to **Pilot** in code (catalog version 2). `tests/Acceptance/Prompt08/Ac1CatalogSeededTest.php` AC1 now asserts that the released entries are **exactly** those whose building prompt has passed (`platform.features` in 08, `dashboard` in 09), each in Pilot. It is just as strict: any other released entry still fails. Existing databases keep the status an administrator set: a platform administrator sets Dashboard to Pilot on the catalog screen (audited) | — |
| D9-2 | **Toastr needs jQuery.** §30.1 names Toastr for brief messages, but the `toastr` package requires jQuery, which D-06 / AC5 forbid and the CI dependency check blocks (also in the lockfile). | AfroLandTech's **own Toastr-style toast** on the Alpine bundled with Livewire (`resources/js/ui/toast.js`, `<x-alt.toasts>`): the four Toastr types, a corner stack, auto-dismiss with pause on hover/focus, close button, `window.altToast.*` and Livewire `alt-toast` events. No new dependency. The governance rule `.claude/rules/40-frontend.md` still says "Toastr"; it is read as "Toastr-style toasts" under this decision | Q-112 |
