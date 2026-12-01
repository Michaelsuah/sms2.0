# ADR 0012: AfroLandTech UI component library, dashboards and guided setup

- **Status:** Proposed (Prompt 09). Review findings resolved: `docs/evidence/PROMPT_09/REVIEW_RESOLUTION.md`. Reviews: `docs/reviews/prompt-09-code-review.md`, `docs/reviews/prompt-09-security-review.md`.
- **Type:** implementation recommendation. Every choice the document does not fix is marked **[IMPL-REC]**. Nothing here changes a confirmed decision (D-01…D-71). The ADR implements D-06 (Blade + Livewire + Tailwind + the Alpine bundled with Livewire) and D-64 (one icon library, Lucide; an AfroLandTech component library that uses Flux UI free components only where they fit and the licence is confirmed), and covers §30.1–§30.5, §24 and §24.1. The session decisions D9-1 and D9-2 are in `docs/decisions/2026-12-01-prompt-09-decisions.md`.
- **Date:** 1 December 2026 (Prompt 09).
- **Numbering:** the prompt names this "ADR 0011-ui-components". 0011 is the feature-activation ADR (Prompt 08), so this is **0012** (N9-1).
- **Requirements:** UI-01, UI-02, UI-03, SEC-09.

## 1. Context

§30 requires a professional, consistent interface that staff with limited computer experience can use on low-end Android phones over expensive, slow connections. §30.1 confirms the stack (D-06) and names SweetAlert2 for confirmations, Toastr for brief messages, Lucide for icons (D-64) and Livewire tables as the default. §30.2 requires a dashboard per user group, built from role, scope and feature state. §30.3 requires guided setup and plain language. §30.4 requires confirmations to end in server authorization. §30.5 and §24.1 require accessibility and low page weight.

## 2. Starting point: Flux UI (D-64)

D-64 allows Flux UI free components "only where they fit and licensing is confirmed". We evaluated `livewire/flux` v2.22.0 on 1 December 2026:

- **Compatibility:** it requires `livewire/livewire ^3.7.4|^4.0` and `illuminate/* ^10–^13`, so it is compatible with Laravel 13 and Livewire 4.
- **Licence:** the Composer metadata declares the licence as **"proprietary"**. The licence of the free components is therefore **not confirmed** as open source for a commercial SaaS. Confirming it needs a legal reading that AfroLandTech has not given.

**[IMPL-REC] Decision: Flux UI is not used.** Every component is AfroLandTech's own Blade/Alpine code on Tailwind. Flux would also bring its own styling layer and component naming, which makes "a custom AfroLandTech design, not an unmodified template" harder. If AfroLandTech confirms the Flux licence later, individual Flux components may replace ours behind the same `x-alt.*` names, without touching screens.

## 3. Components and tokens

- **[IMPL-REC] Anonymous Blade components** in `resources/views/components/alt/`, used as `<x-alt.name>` (the prompt's "x-alt-*" family). The only class component is `App\View\Components\Alt\Icon`. Interactive behaviour uses named `Alpine.data` components (`resources/js/ui/`) registered on Livewire's Alpine. No second Alpine is loaded (D-06), and nothing is written inline (CSP).
- **[IMPL-REC] Tokens** are defined in Tailwind v4 `@theme` in `resources/css/app.css` and documented in `docs/design/tokens.md`: colour roles, status colour triples, 44px touch size, radii, shadows and system fonts (no web-font download). **The brand palette is provisional (Q-113).** A unit test checks AA contrast for every text and control pair.
- **[IMPL-REC] Rules** are enforced by `tests/Arch/ViewsAndComponentsTest.php`: components make no authorization decision, views make no database query, there are no inline event handlers or `javascript:` URLs, and icons come only from Lucide.
- **Icons (D-64):** `lucide-static` is pinned (1.70.0, ISC). `scripts/sync-lucide-icons.mjs` (`make icons`) copies an allow-list of SVGs and the licence to `resources/icons/lucide/`. **[IMPL-REC]** Server-side inlining means no icon JavaScript, no icon font, and icons that work on the self-contained error pages.

## 4. Confirmations, toasts and Livewire errors

- **SweetAlert2** (MIT, pinned 11.26.25) sits behind `x-alt.confirm` and `altAsk()`. **[IMPL-REC]** It is loaded by dynamic import on first use, using the build without injected styles (`sweetalert2.esm.js` plus its stylesheet), so it adds nothing to the first load and inserts no `<style>` tag at run time. Its text is passed as text, never HTML. Cancel comes first and a destructive action never has the default focus. After "yes" the component **only calls** the Livewire action or submits the form, and the server authorizes again (§30.4).
- **Toasts (decision D9-2, Q-112):** the `toastr` package depends on jQuery, which D-06 and AC5 forbid and the CI dependency check blocks. AfroLandTech chose its **own Toastr-style toast**: the four Toastr types, a corner stack, auto-dismiss that pauses on hover and focus, a close button, `window.altToast.*`, the `alt-toast` Livewire event (`App\Livewire\Ui\Toasts`) and a session flash after redirects. It is text only and an ARIA live region.
- **[IMPL-REC] Failed Livewire requests** (403, 404, 419, 429, 5xx) show a plain-language toast through `Livewire.interceptRequest(...onError)` instead of Livewire's error dialog, which frames the error page. Server errors keep their `ERR-…` reference.

## 5. Dashboards

- **[IMPL-REC] Module `app/Modules/Dashboard`.** The home route of every domain renders `DashboardController`, which replaces the provisional Prompt 06 home page.
- **[IMPL-REC] Groups** (`DashboardGroup`) are the twelve groups of §30.2 plus a neutral fallback for staff with no matching role. `GroupResolver` maps baseline template role keys (§16.1) for staff and governance users, the guard for students and parents, and the **active** sponsor assignment for Class Sponsors (§10.3.1). A school may rename its roles; a custom role falls back to "My work" and still sees the widgets its permissions allow. The role-key mapping is the starting point. If schools need custom roles to map to a named dashboard, a later prompt can add a per-role "dashboard group" setting without changing widgets.
- **Widgets** (`Widget`, `WidgetRegistry`, `DefaultWidgets`) name their permission, feature key and scope (`WidgetScope`). `WidgetVisibility` requires all three, each failing closed (§8.7.3, §16.2, §16.4). Livewire widgets are lazy and authorize again on mount and on every request.
- **[IMPL-REC] Placeholders** for modules not built yet carry their real permission, feature and scope. They are shown only when `alt.ui.dev_placeholders` is on (default: `local` only) and are labelled "Coming in Prompt NN · Developer preview only". The owning prompt replaces each one (`WidgetRegistry::replace`).
- **Release status (decision D9-1):** this prompt builds the Dashboard module, so its catalog entry moves to **Pilot** (catalog version 2). Prompt 08's AC1 now asserts that the released entries are exactly those whose building prompt passed.

## 6. Guided setup (§30.3)

**[IMPL-REC]** The tenant table `setup_checklist_items` holds one row per step: `school_profile`, `academic_structure`, `classes_subjects`, `staff`, `grading_promotion`, `fees` and `users`. Keys are permanent. The table is seeded at provisioning through `alt.tenancy.seeders`, the Prompt 05 hook that Prompt 12's onboarding uses. Steps are completed by the module that does the work (`SetupChecklist::complete()`, audited). Reading never writes: a missing row counts as not done. "Do this next" links only to an existing route, for a holder of the step's permission. The optional central `platform_ui_preferences` table was **not** created, because nothing needs it yet (it can be added when a preference exists).

## 7. Lists

**[IMPL-REC]** `App\Livewire\Ui\DataTable` is the base of list screens. Subclasses return display-ready rows from tenant-scoped services. Sort and filter values are accepted only from declared lists. The search text is never placed in the URL (§24, it may be a learner's name). Select-all re-reads ids on the server. Bulk actions fail closed unless the subclass authorizes them and re-scopes the ids. Below `md` the table becomes cards, and rows support arrow-key navigation. No JavaScript table library is used (§30.1).

## 8. Low bandwidth (§24.1)

The budget is initial JS+CSS of at most 200 KB gzipped on signed-in pages and at most 100 KB on public pages. These were measured at build (see `tests/Acceptance/Prompt09/Ac6PageWeightTest.php`) and in the browser (`tests/e2e/ui/page-weight.spec.ts`); the figures are in `docs/evidence/PROMPT_09/page-weight.md`. Public pages load CSS only: no Livewire and no Alpine. SweetAlert2 and dashboard widgets load lazily. There are no web fonts, no autoplay and no icon JavaScript.

## 9. Gallery

**[IMPL-REC]** `/dev/components` is registered only in the `local` and `testing` environments. The prompt says "local only", but the Playwright suite that snapshots it runs in the test stack as `testing` (N9-2). It never exists on staging or production, and its demo table refuses to run elsewhere. It uses fictional data only.

## 10. Consequences

- Every later module composes screens from `x-alt.*`, extends `DataTable` for lists, raises toasts through `Toasts`, and confirms with `x-alt.confirm`.
- Owning prompts replace their dashboard placeholders and complete their setup steps.
- Prompt 08's screens keep their structure and now use the tokens and components (restyle, task 8). Converting their wide tables to `DataTable` card views is follow-up P09-F2.
- When AfroLandTech supplies brand colours (Q-113), only the token values change, and the snapshots are refreshed.
