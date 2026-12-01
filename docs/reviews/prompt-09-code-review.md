# Prompt 09 — independent code review (code-reviewer)

- **Prompt:** 09, AfroLandTech design system, component library and dashboard layouts
- **Branch:** `prompt/09-design-system-ui`. Reviewed: `git diff origin/main...HEAD` (commit 3a51fd3), the uncommitted working tree (`git diff`), and the untracked files. `docs/evidence/PROMPT_16/` was out of scope.
- **Requirements:** UI-01, UI-02, UI-03, SEC-09 (restyle), TEN-03 (setup checklist isolation), FEA-* (catalog version 2, D9-1)
- **Architecture:** §30.1–§30.5, §24, §24.1, §16.2–§16.4, §8.7.3–§8.7.4, §10.3.1, §33.2 (foundations 6 and 7: server-side authorization, four domains), D-06, D-64, D-49
- **Method:** I read the code and ran git commands only. As instructed, I did not run the Docker test stacks, so this review records no test results. I checked Livewire 4.4.10's `interceptRequest`/`onError` contract against `vendor/livewire/livewire/dist/livewire.esm.js`. I checked the arch-test regex with Python.

## Verdict: **Request changes**

The design is sound. Widgets need group, permission, feature state and scope, and each check fails closed. Governance identities are kept off platform widgets in two ways: `DashboardGroup::allowsGuard` and the domain-scoped `Permissions::has`. The Livewire widgets authorize on mount and on hydrate (`AuthorizesComponent` + `FeatureGatedComponent`). The tenant checklist reads only through the `TenantModel`. The DataTable allow-lists sort, filter and page size. The gallery route exists only in `local`/`testing`.

Two items block merge. Both concern evidence and CI, not the logic. Several should-fix items are tests that assert less than their names claim, or fail-closed gaps in reusable base code.

### Verified (no finding)
- `tests/Acceptance/Prompt08/Ac1CatalogSeededTest.php` (D9-1) is **no weaker**. It still requires that the set of released keys is exactly the expected set, now `dashboard` + `platform.features`, with each entry in Pilot. Any other released entry still fails.
- The restyled identity and feature views keep every `wire:*` and `data-testid` attribute that was removed and re-added. I compared the removed and added attributes in the diff. The visible labels ("Where you are signed in", the session advice, the Prompt 06 "You are signed in" sentence) are kept. The old feature-layout nav links moved to `DomainMenu` entries, which are filtered by permission and feature.
- `DomainSwitch::availableTarget` is a verbatim move of `AccountController::switchTarget`. The switch route still re-checks.
- `MenuItem::$icon` and `GuardianLinks::hasAnyLink` (`NoGuardianLinks` returns false) are additive and fail closed.
- `routes/web.php` registers the gallery only when `ComponentGalleryController::enabled()` (`local`/`testing`). The controller and `DemoTable` both re-check on every request.
- No `on*=` handlers, `style="…"` attributes or CDN scripts appear in the new views (grep). The confirm options travel in data attributes. The toast and confirm text is inserted as text (`x-text`, SweetAlert2 `text`), never as HTML.

## Findings

### Blocking

**B1. The Prompt 09 evidence does not exist, yet the traceability matrix and ADR cite it as done.**
`docs/evidence/PROMPT_09/` is missing. Even so, `docs/traceability/TRACEABILITY_MATRIX.md:76,238-240` mark SEC-09/UI-02 "Done" and UI-03 "page-weight budgets met", with `docs/evidence/PROMPT_09/` as evidence. `docs/adr/0012-ui-components.md:53` and `tests/Acceptance/Prompt09/Ac6PageWeightTest.php:11` say the figures are in `docs/evidence/PROMPT_09/page-weight.md`.
*Scenario:* the branch merges with a "Done/met" claim and no stored evidence. Governance rule 6 and CLAUDE.md non-negotiable 7 forbid this.
*Fix:* run `make test` and `make e2e`. Store the results (Pest, isolation, axe summary, keyboard, page-weight figures, screenshots) in `docs/evidence/PROMPT_09/`, with the acceptance checklist and REPORT. Until then, mark UI-02, UI-03 and SEC-09 as "In progress".

**B2. The visual-snapshot test has no committed baseline.**
`tests/e2e/ui/gallery-snapshots.spec.ts:11` calls `toHaveScreenshot('gallery.png')`, but `tests/e2e/__snapshots__/` holds only `.gitkeep`. Playwright fails any `toHaveScreenshot` with no baseline ("A snapshot doesn't exist … writing actual"). The CI `e2e` job (`.github/workflows/ci.yml:141-151`) will therefore fail for both projects, desktop and 360 px. If someone "fixes" that by running with update mode, the test approves whatever renders, which is a weakened gate.
*Fix:* run `make e2e-update-snapshots` in the test stack. Review the PNGs at 1280 px and 360 px by eye (Prompt 09 §13), then commit them with the branch.

### Should fix

**S1. Developer placeholders can be turned on outside `local` by an environment variable.**
`config/alt.php:233` reads `env('ALT_UI_DEV_PLACEHOLDERS', APP_ENV === 'local')`, and `WidgetVisibility::placeholdersEnabled()` (`app/Modules/Dashboard/Widgets/WidgetVisibility.php:54-57`) trusts it alone.
*Scenario:* someone sets `ALT_UI_DEV_PLACEHOLDERS=true` on staging or production, for example copied from a developer environment file. Real users then see "Coming in Prompt NN" widgets and the "Developer preview" banner (`resources/views/dashboard/home.blade.php:13-17`). Prompt 09 task 4 says these must be "hidden in non-dev environments", and governance rule 4 forbids it.
*Fix:* `return app()->environment('local', 'testing') && (bool) config(...)`. Add a test that sets the config to true under a `production` environment and asserts no placeholder is shown. The banner text "hidden outside the local environment" then becomes true.

**S2. `DataTable::runBulk` bypasses the Read-only feature check, and the arch test cannot see it.**
`app/Livewire/Ui/DataTable.php:150-168` runs `authorizeBulk()` and then `handleBulk()`, but never `requireWritable()`. `tests/Arch/FeatureGatedComponentsTest.php:26` skips public methods not declared in the concrete class, so an inherited `runBulk` is never checked.
*Scenario:* Prompt 12 adds `SchoolsTable extends DataTable` with `FeatureGatedComponent` and a bulk action. A school whose feature is Read-only (§8.7.4) can still run the bulk write, because the page view check passes and `runBulk` is exempt from the arch rule.
*Fix:* in `runBulk`, call `$this->requireWritable()` when the class uses `FeatureGatedComponent`. Otherwise, add an abstract `authorizeWrite()` that fails closed. Extend the arch test to inherited public actions of `DataTable` subclasses. Also add an arch rule that every concrete `DataTable` outside `Gallery` uses `AuthorizesComponent` and `FeatureGatedComponent`. Today this rule lives only in the docblock.

**S3. The "no inline event handlers" arch test misses ordinary handlers.**
`tests/Arch/ViewsAndComponentsTest.php:62` uses `/\s on[a-z]+\s*=…/`, which needs **two** whitespace characters before `on…`. Checked: `<button onclick="x()">` does not match, and `<button  onclick="x()">` does. The test also ignores inline `<script>` blocks, for example `resources/views/identity/device-refused.blade.php:29` (an earlier prompt).
*Scenario:* a future view adds `onclick="…"` and the CSP gate (Prompt 09 §10) stays green.
*Fix:* use `/\son[a-z]+\s*=\s*["\']/i` with a positive-control dataset, as `DebugFunctionsTest` does. Add an inline-`<script>` check with an explicit allow-list for `device-refused`, or move that script to a Vite module.

**S4. The test "governance users never see platform widgets, even holding a same-named key" does not test what it says.**
`tests/Feature/Dashboard/DashboardVisibilityTest.php:417-422`. The officer has no geographic assignment and no released features, so `widgetKeys()` would be empty whatever the platform guard did. The "same-named key" case is never built.
*Fix:* release the platform features and give the officer a national assignment, so that some governance widgets are visible. Assert that `GroupResolver::groupsOf()` never contains `PlatformAdministrator` for a governance user, including one attached to a `platform`-domain role, and that the platform keys are absent. Also add a unit test of `DashboardGroup::allowsGuard` for all 13×5 combinations.

**S5. UI-02 is marked "Done", but 10 of the 12 dashboards have no working widget outside development.**
`docs/traceability/TRACEABILITY_MATRIX.md:239`. Outside `local`, only the School Administrator (setup checklist, modules) and Platform Administrator (feature overview) dashboards show anything. The Principal sees "Your school's modules". Every other group sees the empty state.
*Fix:* keep AC2 as met (shells plus aware widgets is what Prompt 09 asks for), but mark UI-02 "Partial: shells and visibility done; working widgets per owning prompt (P09-F1)". This avoids a "Done" that reads as functional dashboards (governance rule 4).

**S6. One unknown icon name causes a 500 on every signed-in page, and no test checks registered icon names.**
`app/View/Components/Alt/Icon.php:242-244` throws on an unknown name. Icon names come from `MenuItem` (`app/View/Shell/ShellComposer.php:157`), `Widget::$icon` and `SetupItem` callers.
*Scenario:* a later module registers `MenuItem(..., icon: 'book')` without vendoring it. The sidebar throws, and every page using `x-alt.layout.app` fails for that domain.
*Fix:* add a test that walks `DomainMenu`'s registered items and `WidgetRegistry::all()` and asserts `Icon::exists()` for each icon.

**S7. Duplicate ARIA ids when a page has two tab sets.**
`resources/views/components/alt/tabs.blade.php:7` and `tab-panel.blade.php:2` build ids from `id` or `tabsId`, both defaulting to `tabs`. Two `<x-alt.tabs>` without explicit ids give duplicate `tabs-tab-0` and `tabs-panel-0`. axe reports this as `duplicate-id-aria` (critical), and `aria-controls`/`aria-labelledby` point to the wrong elements.
*Fix:* generate a unique default with `'tabs-'.\Illuminate\Support\Str::random(6)`, or require `id`. Have the tabs component provide the id to the panels (for example via `@aware`) instead of a separate `tabsId` prop.

**S8. The money input hard-codes two decimals and its own currency list.**
`resources/views/components/alt/field/money.blade.php:5,22`. The pattern `[0-9]+([.][0-9]{1,2})?` and the inline `LRD`/`USD` list duplicate `config('alt.money.currencies')`. FIN-03 and §10.6.2 allow a per-school, per-currency scale.
*Scenario:* a school configures a scale of 0 or 3, and the browser blocks or wrongly accepts the value before the server validates it.
*Fix:* default `currencies` from `config('alt.money.currencies')`. Take a `scale` prop to build the pattern, or leave scale validation to the server and drop the pattern.

**S9. The Livewire failure toast has no test.**
`resources/js/ui/index.js:212-253` replaces Livewire's error handling for every failed request (`preventDefault()` on all of them, including 419). Neither `messageForFailure` nor the interceptor is exercised anywhere. A grep for `messageForFailure` or `interceptRequest` in `tests/` finds nothing. The Livewire 4.4.10 contract (`onError({ response, body, preventDefault })`) matches today. A Livewire upgrade could silently fall through to the `hook('request')` branch, or break the handler.
*Fix:* add a Playwright test on the gallery. Trigger a Livewire action that returns 403, and one that returns 500 with an `ERR-` reference. Assert the toast text and that no Livewire HTML modal appears.

### Nits

**N1.** `app/Livewire/Ui/DataTable.php:22` refers to `tests/Arch/NoDatabaseInViewsTest.php`, which does not exist. The rule lives in `tests/Arch/ViewsAndComponentsTest.php`.

**N2.** `tests/Feature/Ui/DataTableTest.php:27-29`, "pagination moves between pages", only asserts that the text "Page"/"of" appears. Assert `getPage() === 2` and that a row from page 2 is visible.

**N3.** `tests/e2e/ui/keyboard.spec.ts:293`, "…and Escape does nothing", asserts that the dialog closed, not that no server action ran. Assert that no `alt-toast` or Livewire request followed. Alternatively, rename the test.

**N4.** In `resources/js/ui/confirm.js:66-77`, on the form path (`requestSubmit`), `busy` resets at once in `finally`, so a quick double "Yes" can submit twice. Leave `busy` true after a form submission.

**N5.** `resources/js/ui/toast.js:267`: error toasts auto-dismiss after 10 s. They pause on hover and focus, but a slow reader on a phone can still miss them. Consider making `error` toasts sticky until dismissed (§30.4, §30.5, WCAG 2.2.1).

**N6.** In `resources/views/components/alt/field/select-search.blade.php:15`, the `x-effect` dispatches `input` on initialisation. With `wire:model.live` this sends a needless request on page load and marks the property as changed. Skip the first run.

**N7.** `app/Modules/Dashboard/Livewire/SetupChecklistWidget.php:32-37` relies on the permission lookup failing in another school's database for cross-school refusal (`tests/Isolation/SetupChecklistIsolationTest.php:233-242` passes for that reason). For defence in depth, also check `$user->tenantId() === app(TenantContext::class)->tenantId()`.

**N8.** `resources/views/dashboard/home.blade.php:29-30`: the empty-state copy ("as your school switches on its modules… ask your administrator") also appears to platform and governance users. Vary the copy by domain.

**N9.** `tests/e2e/ui/page-weight.spec.ts:340` measures `/school/login` as the "signed-in" weight. The dashboard also loads the lazy widget payloads. Measure a signed-in dashboard after enrolment as well; `auth-mfa.spec.ts` already reaches one.

**N10.** `app/Modules/Dashboard/Widgets/WidgetRegistry.php:34-37`: `replace()` skips the view-or-placeholder validation that `register()` performs, and accepts unknown keys. Validate both the same way.

**N11.** The error layout (`resources/views/errors/layout.blade.php`) keeps an inline `<style>` with hard-coded colour copies of the tokens. These are outside `ContrastTokensTest`, and inline styles conflict with a future strict `style-src`. This was already the case before this prompt. Consider a contrast assertion for those hex pairs.

**N12.** Deployment note: catalog `VERSION = 2` does not change an existing database's Dashboard status (D9-1). Every installed environment needs the audited catalog-screen step, or school widgets stay hidden. Add it to the Prompt 09 report's deployment notes and to the Prompt 43 runbook.

**N13.** In `resources/views/components/alt/pagination.blade.php:24,52`, `rel="prev"`/`rel="next"` on a `<button>` are invalid. Remove them in the Livewire branch.

## Checklist (code-review-checklist)
- [x] Requirement IDs addressed and traceable (UI-01/02/03, SEC-09; but see B1 and S5 on status)
- [ ] No placeholder risk in delivered paths: S1 (env override)
- [x] Server-side authorization, including Livewire mount and hydrate (widgets); [ ] DataTable bulk Read-only (S2)
- [x] Tenant scoping: checklist through `TenantModel`; isolation tests present (N7 defence in depth)
- [x] Money: no floats; but see S8
- [ ] Tests assert what they claim: S3, S4, S9, N2, N3
- [x] Migration safe (new tenant table, unique `key`, `insertOrIgnore` seeding)
- [x] No secrets, no debug calls
- [ ] Evidence and docs: B1, B2
