# Prompt 09 — decisions, implementation notes and follow-ups (1 December 2026)

Written by Claude Code during Prompt 09 (design system, component library and dashboard layouts). Implementation recommendations are in ADR 0012. Nothing here changes a confirmed decision (D-01…D-71).

## Decisions answered by AfroLandTech in the session (1 December 2026)

Each was asked with a recommended option; AfroLandTech chose the recommended option.

| ID | Question | Decision | Open question |
|---|---|---|---|
| D9-1 | **Dashboard release status vs Prompt 08 AC1.** Prompt 08 says "the prompt that builds a module moves it to pilot", but its acceptance test AC1 asserted that *only* `platform.features` is released. Keeping Dashboard in development would hide every school dashboard widget (including the guided setup checklist) in real use. | Dashboard (`dashboard`) moves to **Pilot** in code (catalog version 2). `tests/Acceptance/Prompt08/Ac1CatalogSeededTest.php` AC1 now asserts that the released entries are **exactly** those whose building prompt has passed (`platform.features` in 08, `dashboard` in 09), each in Pilot. It is just as strict: any other released entry still fails. Existing databases keep the status an administrator set: a platform administrator sets Dashboard to Pilot on the catalog screen (audited) | — |
| D9-2 | **Toastr needs jQuery.** §30.1 names Toastr for brief messages, but the `toastr` package requires jQuery, which D-06 / AC5 forbid and the CI dependency check blocks (also in the lockfile). | AfroLandTech's **own Toastr-style toast** on the Alpine bundled with Livewire (`resources/js/ui/toast.js`, `<x-alt.toasts>`): the four Toastr types, a corner stack, auto-dismiss with pause on hover/focus, close button, `window.altToast.*` and Livewire `alt-toast` events. No new dependency. The governance rule `.claude/rules/40-frontend.md` still says "Toastr"; it is read as "Toastr-style toasts" under this decision | Q-112 |

## Implementation notes (no AfroLandTech decision needed)

| ID | Note |
|---|---|
| N9-1 | **ADR number.** The prompt names "ADR 0011-ui-components". 0011 is the feature-activation ADR (Prompt 08), so this is **ADR 0012** |
| N9-2 | **Gallery environments.** Task 9 says "local only". The Playwright suite that snapshots and tests the gallery runs in the test stack as `testing`, so `/dev/components` is registered in `local` and `testing` only. It does not exist on staging or production, and its demo table refuses to run elsewhere |
| N9-3 | **Error page references.** Task 6 asks the error pages to "show the reference ID from Prompt 04". Prompt 04 decided (and its AC6 tests) that only logged server errors get a reference; client errors (403, 404, 419, 429) are not logged and carry none, because a number support cannot find would mislead. So: 500 shows its `ERR-…` reference, and the 4xx pages give plain-language next steps. Failed Livewire requests now show a toast with the same rule |
| N9-4 | **Prompt 06 acceptance text kept.** Prompt 06 AC1 checks that the signed-in home says "You are signed in". The dashboard intro keeps that sentence ("You are signed in. Here is what needs your attention."), so no Prompt 06 test was changed. Only the e2e line that matched the provisional page's second sentence was updated |
| N9-5 | **Home route.** `routes/identity.php` `<guard>.home` now renders `App\Modules\Dashboard\Http\DashboardController`. The provisional `AccountController::home` and `identity/home.blade.php` were removed, and the domain-switch check moved to `DomainSwitch::availableTarget()` (the topbar uses it) |
| N9-6 | **Small API additions in earlier modules.** `MenuItem` gained an optional `icon` (presentation only). `GuardianLinks` gained `hasAnyLink()`; the fail-closed `NoGuardianLinks` returns false until Prompt 16 binds the real links |
| N9-7 | **Optional central table not created.** `platform_ui_preferences` (Prompt 09 §9, "optional") is not needed by anything yet |
| N9-8 | **Restyle scope.** The Prompt 06 and 08 screens (sign-in, two-step login, password, sessions, feature management) now use the layouts, tokens and components. Their structure was kept (governance rule 8). The wide feature-management tables still scroll sideways on phones (follow-up P09-F2) |
| N9-9 | **Dependency pins.** sweetalert2 `11.26.25` (MIT, released 2026-05-23) and lucide-static `1.70.0` (ISC, released 2026-11-06), both exact versions older than two weeks. Newer releases from the last days were not taken (supply-chain caution) |

## Follow-ups

| ID | Follow-up | Owner |
|---|---|---|
| P09-F1 | Replace each dashboard placeholder with a working widget, and set each setup step's `route` and call `SetupChecklist::complete()` | Prompts 11, 12, 14–31, 34 (see docs/design/dashboards.md) |
| P09-F2 | Move the feature-management lists (catalog, schools, history) to `DataTable`, so they show as cards on phones | Prompt 12 (platform administration screens) |
| P09-F3 | Brand palette and logo when AfroLandTech supplies them (Q-113). Change the tokens only, then `make e2e-update-snapshots` | AfroLandTech → any prompt |
| P09-F4 | Sign-in forms usable before Livewire's script has loaded on slow phones (P06 note in `tests/e2e/auth-mfa.spec.ts`). Needs a non-Livewire fallback POST for the login forms | Prompt 30 (PWA, offline and slow-network behaviour) |
| P09-F5 | In-app help pages and printable quick guides per role (§30.3 "training support") | Prompt 46 (documentation) |
| P09-F7 | **Content-Security-Policy header** (security review SEC9-08, pre-existing): HTML pages send no CSP yet, so the "CSP-friendly" rules (no inline handlers, no injected styles, no `javascript:` URLs) are enforced by tests, not by the browser. A CSP must allow the Alpine bundled with Livewire (it evaluates expressions: `unsafe-eval`, or Livewire's CSP build with Alpine CSP-safe expressions) and the self-contained error pages' inline `<style>` (hash or nonce) | Prompt 38 (security hardening) |
| P09-F6 | Manual check: a person reviews the gallery and dashboards on a real low-end Android phone or a throttled emulator and records screenshots (Prompt 09 §13) | AfroLandTech / a person |
