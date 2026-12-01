# Prompt 09 — AfroLandTech design system, component library and dashboard layouts — Final Report

**Status:** Passed with recorded deferrals. All six acceptance criteria pass. The deferrals are follow-ups with named owners (P09-F1–F7) and one manual check by a person (§13, P09-F6). None is EV-gated.

**Branch/PR/commit:** `prompt/09-design-system-ui` (from `main` dfcda52), code commit 89b14db, PR #10 https://github.com/Michaelsuah/sms2.0/pull/10 (awaiting CI and AfroLandTech approval).

## Current state found at start

- Prompt 08 was merged to `main` with CI green, but its register row still said "In review"; this was corrected.
- The UI consisted of provisional per-module layouts (identity, feature management, errors) styled with raw Tailwind classes. There was no component library, no icons, no SweetAlert2 and no toasts.
- The signed-in home was a provisional menu page.
- The e2e harness (axe gate, 360×640 Fast 3G project) and the D-06 dependency check already existed.
- Also found:
  - PR #9 (demo accounts) was merged into the already-merged Prompt 08 branch, so its two commits are **not on `main`**. This is unrelated to Prompt 09; see the open issues.
  - An untracked stale file `docs/evidence/PROMPT_16/requirement-verification.md` (from 2026-11-26) was left untouched.

## Requirements addressed

| ID | Status |
|---|---|
| UI-01 | Partial. Done except MapLibre (Prompt 14); Toastr-style toast per D9-2 |
| UI-02 | Partial. Library and the 12 dashboard shells done; most widgets are developer-only placeholders until their owning prompts (P09-F1) |
| UI-03 | Partial. Guided setup, accessibility, responsive, print and low-bandwidth done; help pages and role guides are Prompt 46 |
| SEC-09 | Done |

Details: `requirement-verification.md`, `docs/traceability/TRACEABILITY_MATRIX.md`.

## What was built

**Design tokens.** `resources/css/app.css` (Tailwind v4 `@theme`): a provisional brand palette (Q-113), status colour triples, 44px touch size, system fonts, a single 3px focus outline, reduced motion and print rules. Documented in `docs/design/tokens.md`.

**Component library.** 42 `x-alt.*` components in `resources/views/components/alt/`:
- Layouts: app, auth, public (CSS only) and print.
- Navigation: sidebar, topbar, menu, domain switcher, breadcrumbs, page header.
- Content: card, stat card, badge (icon + text), alert, empty state, skeleton, stepper, timeline, pagination.
- Interaction: tabs, dropdown, modal and drawer (focus trap and restore).
- Form fields (`x-alt.field.*`): input, select, searchable select (ARIA combobox), date, money (text plus configured currencies and scale), file (limits in words), textarea, checkbox, choice group.
- Icons: `x-alt.icon`, the only icon component (Lucide SVGs vendored by `scripts/sync-lucide-icons.mjs`, `make icons`).
- Feedback:
  - `x-alt.confirm`: SweetAlert2, loaded lazily, plain-text captions; ends in a server call.
  - `x-alt.toasts`: our own Toastr-style toast (D9-2). Failed Livewire requests show a toast instead of an error frame.

**Lists.** `App\Livewire\Ui\DataTable` provides:
- authorization on every request;
- validated sort and filters;
- server-side select-all and fail-closed bulk actions that require a writable feature;
- the search kept out of the URL;
- card view and a "Sort by" select on phones, and arrow-key rows on larger screens.

**Dashboards.** `app/Modules/Dashboard` (ADR 0012 §5):
- The home route of every domain renders `DashboardController`.
- There are 12 groups plus a neutral fallback.
- `WidgetVisibility` requires permission AND feature state AND assignment or geographic scope, each failing closed.
- Working widgets: guided setup, feature overview and school modules. "Coming in Prompt NN" placeholders appear in local and testing only.
- The Dashboard catalog entry moved to pilot (catalog v2, D9-1).

**Guided setup.** A tenant table `setup_checklist_items`, seeded at provisioning. `SetupChecklist::complete()` and `reopen()` are audited, and only staff of the resolved school can call them. A lazy widget shows progress and "do this next".

**Restyled screens.**
- Sign-in, two-step login, password and sessions screens.
- The feature-management screens. Their structure was kept; mobile cards are follow-up P09-F2.
- The error pages (self-contained, with icons).
- The welcome page, now on the public layout.

**Gallery.** `/dev/components`, registered in local and testing only, with fictional data.

**Small changes in earlier modules:**
- `MenuItem` gained an icon.
- `DomainSwitch::availableTarget()` replaces `AccountController::home`'s private check, and the provisional home page was removed.
- `GuardianLinks::hasAnyLink()` was added; it fails closed until Prompt 16.
- The test-only e2e seeder now syncs the feature catalog.

**Docs:**
- ADR 0012.
- `docs/design/{tokens,components,dashboards}.md`.
- `docs/decisions/2026-12-01-prompt-09-decisions.md` (D9-1, D9-2, N9-1–N9-9, P09-F1–F7).
- Open questions Q-112–Q-114.
- CHANGELOG, the traceability matrix and the regenerated feature-catalog table.

## Database changes

- **Tenant:** `setup_checklist_items` (migration `2026_12_01_100001`).
- **Central:** none. The optional `platform_ui_preferences` was not created because nothing needs it yet (N9-7). The central `features` data now gives Dashboard the pilot release status for **new** installations.

## Tests

| Suite | Result |
|---|---|
| Pest (`make test-fast`) | **912 passed** (11,526 assertions). Prompt 09 adds 19 acceptance, 30 dashboard, 70 UI feature, 33 UI unit and 6 arch tests |
| Isolation group | **85 passed** (80 before; +5) |
| Coverage | 89.7% of `app/` (gate passed) |
| Pint, PHPStan | Clean |
| Hook tests | 152 passed |
| Playwright (`make e2e`) | **51 passed, 0 failed, 0 flaky, 0 skipped**, desktop 1280 and phone 360 with Fast 3G |
| Scans (`make scan`) | Gitleaks no leaks; Trivy fs, config and image 0; composer audit 0; npm audit 0 |

Output is in `test-output/`.

**Changes to existing tests:**

| Test | Change |
|---|---|
| Prompt 08 AC1 | Amended per decision **D9-1**. Equally strict: released entries must be exactly those whose prompt passed |
| `tests/e2e/auth-mfa.spec.ts` | One line followed the provisional home text. Axe checks of both dashboards and a check of the guided setup were added |
| `tests/Authorization/matrix.php` | Lists the testing-only `dev.components` route |
| `tests/Arch/FeatureGatedComponentsTest.php` | Exempts the lazy-loading `placeholder()` hook (it only renders the skeleton, after the mount/hydrate checks) |

No Prompt 06 or 07 test was changed (N9-4).

## Acceptance criteria

| Criterion | Result | Evidence |
|---|---|---|
| AC1 Library covers §30.1–§30.4 and is documented | PASS | `ACCEPTANCE_CHECKLIST.md`, `docs/design/components.md` |
| AC2 12 user groups; widgets permission-, scope- and feature-aware | PASS | `ACCEPTANCE_CHECKLIST.md` |
| AC3 Guided setup checklist exists | PASS | `ACCEPTANCE_CHECKLIST.md` |
| AC4 axe 0 serious or critical; keyboard and contrast pass | PASS | `ux-a11y.md`, `test-output/playwright/` |
| AC5 No Bootstrap, jQuery, second Alpine, React or Vue | PASS | `ACCEPTANCE_CHECKLIST.md` |
| AC6 Page-weight budgets met and recorded | PASS: 139.6 KB measured (about 101 KB with production Livewire) against 200 KB; 10.8 KB against 100 KB | `page-weight.md` |

## Reviews

| Review | Verdict | Resolution |
|---|---|---|
| Code review (`docs/reviews/prompt-09-code-review.md`) | Request changes (B1–B2, S1–S9, N1–N13) | All resolved |
| Security review (`docs/reviews/prompt-09-security-review.md`) | Request changes (SEC9-01 blocking: HTML in SweetAlert2 title and buttons; SEC9-02–SEC9-11) | All resolved; SEC9-08 (CSP header) recorded for Prompt 38 |

One more fix came from the browser run: phones had no sort control. Details: `REVIEW_RESOLUTION.md`.

## External gates honoured

None applies (no EV item in Prompt 09). Nothing was invented:
- Brand colours are provisional and flagged (Q-113).
- Currencies come from `config('alt.money.currencies')`.
- The Flux UI licence was not assumed (Q-114).

## ADRs written

- ADR 0012 `docs/adr/0012-ui-components.md`. The prompt said "0011", which is already taken (N9-1).

## Deviations, open issues and questions for AfroLandTech

**Decisions taken in the session:** D9-1 (Dashboard to pilot; Prompt 08 AC1 amended) and D9-2 (own Toastr-style toast).

**Questions:**
- **Q-112:** confirm that `.claude/rules/40-frontend.md`'s "Toastr" means Toastr-style.
- **Q-113:** please supply brand colours and a logo.
- **Q-114:** Flux is not used unless its licence is confirmed.

**Deviations:**
- The gallery also exists in `testing`, because the Playwright suite needs it (N9-2).
- 4xx error pages show no reference number, consistent with Prompt 04 (N9-3).

**Deployment note:** an existing database keeps Dashboard "In development" until a platform administrator sets it to Pilot on the catalog screen. Also run `tenants:migrate`. Without that, school dashboards show only the account section.

**Manual check (§13)** is not yet done by a person: `MANUAL_CHECK.md` (P09-F6).

**Unrelated finding:** the demo-accounts commits (af4f1a5, 43a8675) are not on `main`, because PR #9 targeted the already-merged Prompt 08 branch. They need a new PR into `main` if they are wanted.

## Next prompt readiness

**Yes.** Prompt 10 (registries) depends on 04, 05 and 07, not on 09. Prompts that build screens (10 onward) can now use the component library, `DataTable` and the dashboard and setup hooks (P09-F1). Merging this PR needs CI green and AfroLandTech approval.
