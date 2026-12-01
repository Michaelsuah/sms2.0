# Prompt 09 — review resolution

Two independent reviews ran on the branch before merge (protocol step 13, governance rule 9):

- **Code review:** `docs/reviews/prompt-09-code-review.md`. Verdict: Request changes (2 blocking, 9 should fix, 13 nits).
- **Security review:** `docs/reviews/prompt-09-security-review.md`. Verdict: Request changes (1 blocking, 5 should fix, 5 nits).

Every finding was resolved in code, tests or evidence. None is accepted as a risk. Tests that prove each fix are named below. All of them pass in the final runs (`test-output/`).

## Security review

| ID | Severity | Finding | Resolution | Proof |
|---|---|---|---|---|
| SEC9-01 | Blocking | SweetAlert2 renders `title` and the button captions as HTML: stored XSS through a school-entered name | `confirm.js` passes `titleText` and `text` (plain text) and escapes both button captions (`escapeHtml`) | `tests/e2e/ui/security.spec.ts` "SEC9-01" (payload `<img onerror>` in title, text and both buttons: shown as text, `window.__xss` never set), desktop and phone |
| SEC9-02 | Should fix | DataTable did not force authorization on every request | Trait `EnforcesTableAuthorization` runs the abstract `authorizeTable()` on mount and hydrate; a subclass cannot opt out | `DataTableTest` "a table authorizes on every request, not only on mount"; "demo table refuses … on later requests" |
| SEC9-03 | Should fix | Bulk actions ran in Read-only state | `runBulk` calls `requireWritable()` for feature-gated tables; a table without a feature refuses unless `bulkWithoutFeature()` (gallery only) | `DataTableTest` "bulk actions fail closed …" |
| SEC9-04 | Should fix | `SetupChecklist::complete/reopen` accepted any identity | Only an active staff identity of the resolved school; otherwise `AuthorizationException` | `tests/Isolation/SetupChecklistIsolationTest.php` "a school A administrator, a central identity or a parent cannot change school B steps" |
| SEC9-05 | Should fix | Missing tests: hydrate after revocation, governance on platform widget, A-vs-B assignments, demo table on hydrate | Added all four. `GroupResolver` now also returns no groups for a school identity outside its resolved school | `DashboardPagesTest` (permission withdrawn → 403, feature switched off → 404, governance → 403); `DashboardVisibilityTest` "isolation of assignment queries" (isolation group); `DataTableTest` demo table |
| SEC9-06 | Should fix | Component `href`s accepted `javascript:` / `data:` URLs | `App\View\SafeUrl::href()` (relative or http(s) only) used by button, dropdown item, stat card, breadcrumbs, menu, public nav and table rows | `tests/Feature/Ui/SafeUrlAndIconsTest.php` |
| SEC9-07 | Nit | The placeholder flag could be switched on anywhere | `placeholdersEnabled()` also requires the local or testing environment | `DashboardVisibilityTest` flag tests |
| SEC9-08 | Nit (pre-existing) | No Content-Security-Policy header | Recorded as follow-up **P09-F7** for Prompt 38, with the Alpine/Livewire constraint | `docs/decisions/2026-12-01-prompt-09-decisions.md` |
| SEC9-09 | Nit | The writable snapshot mount was active on every e2e run | Mount moved to `compose.snapshots.yaml`, used only by `make e2e-update-snapshots`. Playwright `testIgnore` covers `__snapshots__`. Baselines are recorded and committed | `compose.test.yaml`, `compose.snapshots.yaml`, `playwright.config.ts`, `tests/e2e/__snapshots__/` |
| SEC9-10 | Nit | Icons are inlined unescaped | A unit test allows only drawing elements and safe attributes in every vendored SVG | `tests/Unit/Ui/IconFilesTest.php` |
| SEC9-11 | Nit | The URL-search test covered only the base property | Arch test over every DataTable subclass (no `#[Url]`, no `queryString`) | `tests/Arch/ViewsAndComponentsTest.php` |

## Code review

| ID | Severity | Finding | Resolution |
|---|---|---|---|
| B1 | Blocking | No `docs/evidence/PROMPT_09/` and no `page-weight.md`, but the traceability matrix claimed results | This folder: checklist, test output, page weight, accessibility record, report. The traceability matrix was re-checked (UI-02 is now Partial, see S5) |
| B2 | Blocking | No snapshot baselines, so the e2e job would fail | Baselines recorded with `make e2e-update-snapshots` (desktop 1280 and phone 360), committed, and compared in the normal `make e2e` run |
| S1 | Should fix | Placeholder flag in any environment | = SEC9-07 |
| S2 | Should fix | `runBulk` without `requireWritable()` | = SEC9-03 |
| S3 | Should fix | The inline-handler regex missed `<button onclick=…>`; inline `<script>` not checked | Regex now matches any `on*=` attribute inside a tag, plus a self-test of the regex. Inline scripts are refused except on the self-contained device page (Prompt 06) |
| S4 | Should fix | The governance test was vacuous | It now grants every governance permission, a same-named key (`identity.administer`) and national scope, registers a platform widget on that key, and asserts governance widgets appear while platform widgets and the platform group do not |
| S5 | Should fix | UI-02 "Done" overstated | Changed to Partial, naming the working widgets and P09-F1 |
| S6 | Should fix | An unknown icon breaks pages | `WidgetRegistry` validates the icon at registration. A test checks every menu and widget icon exists |
| S7 | Should fix | Tabs default ids collide | `id` / `tabs-id` are required props |
| S8 | Should fix | The money field hard-coded the currencies and 2 decimals | Currencies come from `config('alt.money.currencies')` unless the screen passes the school's list, and the decimal places from the `scale` prop or the currency's configured scale (FIN-03) |
| S9 | Should fix | The Livewire failure toast was untested | `tests/e2e/ui/security.spec.ts` S9 (403, 419, 500 with an `ERR-` reference; no error frame), desktop and phone |
| N1 | Nit | The docblock named a non-existent test | Fixed |
| N2 | Nit | Weak pagination test | Now asserts "Page 1 of 3", then "Page 2 of …", and "42 records" |
| N3 | Nit | The Escape test does not check that no server action ran | The gallery confirmation has no server action. The server side of confirm is covered by the bulk-action tests, where cancelling never calls `runBulk`. No change |
| N4 | Nit | `busy` reset after a form submit | Stays busy after a form submit (the page navigates) |
| N5 | Nit | Error toasts auto-dismissed | Errors stay until dismissed; warnings last 10 s |
| N6 | Nit | `x-effect` sent an update on load | Replaced by `$watch`: an input event only on change |
| N7 | Nit | No explicit tenant check in the checklist widget | Added (defence in depth) |
| N8 | Nit | Empty-dashboard text was school-specific | Wording now fits every domain |
| N9 | Nit | Page weight measured on sign-in, not the dashboard | The sign-in page loads exactly the same first-load assets as every signed-in page (app.css, app.js, Livewire; widgets are lazy). Stated in `page-weight.md`. No change |
| N10 | Nit | `replace()` skipped validation | `replace()` requires an existing key and validates like `register()` |
| N11 | Nit | Error-page colours not in the contrast test | They are the token hex values whose pairs are tested (ink on canvas and neutral-bg, white on brand-700). axe checks the 404 page in the browser. No change |
| N12 | Nit | Existing databases keep Dashboard in development | Stated in CHANGELOG and REPORT (deployment note): set Dashboard to Pilot on the catalog screen |
| N13 | Nit | `rel` on `<button>` | Removed |

## Additional fix found by the browser run

Phones had **no way to sort** a list: column headers exist only in the table view (`md` and up), and phones see cards. A labelled "Sort by" select now appears below `md`. It is validated on the server like the headers (`DataTableTest` "the phone sort select accepts only declared sortable columns"; e2e "phones sort with a labelled select").
