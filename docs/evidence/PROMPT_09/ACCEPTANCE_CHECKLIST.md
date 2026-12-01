# Prompt 09: acceptance checklist

Each acceptance criterion with its tests and evidence. Test output is in `test-output/`; `MANIFEST.md` lists the commit, date and SHA-256 of each file.

Commands:
- `make test-fast`: hooks, Gitleaks, Pint, PHPStan, Pest with the coverage gate, and the isolation group.
- `make e2e`: Playwright + axe, desktop 1280 and phone 360 with Fast 3G.
- `make scan`: the security scanners.

Final runs (1 December 2026):

| Run | Result |
|---|---|
| Pest | 912 passed |
| Isolation | 85 passed |
| Coverage | 89.7% (gate passed) |
| E2E | 51 passed, 0 failed, 0 flaky, 0 skipped |
| Scans | 0 findings |

| Criterion | Status | Tests | Evidence |
|---|---|---|---|
| **AC1** The component library covers the §30.1–§30.4 elements and is documented | PASS | `tests/Acceptance/Prompt09/Ac1ComponentLibraryTest.php` (all 42 components exist; every one is in `docs/design/components.md`; tokens, dashboards and ADR 0012 documented; SweetAlert2 ends in a server call; toasts bound to Livewire events). `tests/Feature/Ui/ComponentRenderTest.php` (render and ARIA structure of every component). `DataTableTest` (search, validated sort and filters, pagination, selection, fail-closed bulk actions, card view, phone sort). `SafeUrlAndIconsTest` | `test-output/pest/junit.xml`; gallery baselines in `tests/e2e/__snapshots__/` |
| **AC2** Layouts and dashboard shells exist for all 12 user groups; widgets are permission-, scope- and feature-aware | PASS | `Ac2DashboardsTest.php`. `tests/Feature/Dashboard/DashboardVisibilityTest.php` (groups by role, guard and sponsorship; permission, feature and scope each decide; teaching widgets need an active assignment and disappear when it ends; geographic level; parent links fail closed; governance never sees platform widgets even with every governance permission; developer-only placeholders; A-vs-B assignment isolation). `DashboardPagesTest.php` (every guard's home renders; Livewire widgets refused on mount and on later requests after the permission or feature is withdrawn) | `test-output/pest/junit.xml`, `test-output/pest/isolation-junit.xml` |
| **AC3** The guided setup checklist exists | PASS | `Ac3SetupChecklistTest.php` (seeded at provisioning; shown with progress and "do this next"). `tests/Feature/Dashboard/SetupChecklistTest.php` (7 steps of §30.3; complete and reopen audited; reading never writes; no dead links). `tests/Isolation/SetupChecklistIsolationTest.php` (A vs B; another school's administrator, a central identity or a parent cannot change steps). e2e `auth-mfa.spec.ts` (shown on the School Administrator dashboard after sign-in) | `test-output/pest/*.xml`, `test-output/playwright/summary.txt` |
| **AC4** axe shows 0 serious or critical issues; keyboard and contrast tests pass | PASS | `tests/e2e/ui/accessibility.spec.ts` (gallery, modal open, phone menu, sign-in pages, 404). `auth-mfa.spec.ts` (platform and School Administrator dashboards). `tests/e2e/ui/keyboard.spec.ts` (modal trap and restore, table rows, sort headers, tabs, dropdown, confirmation, toasts). `tests/Unit/Ui/ContrastTokensTest.php` (31 colour pairs). `Ac4AccessibilityTest.php` (gates wired) | `test-output/playwright/summary.txt`, `ux-a11y.md` |
| **AC5** No Bootstrap, jQuery, second Alpine, React or Vue (CI check green) | PASS | `Ac5StackRestrictionsTest.php` (lockfile, source imports, no CDN scripts, Alpine only from Livewire, Lucide only). `tests/Unit/Engineering/ForbiddenFrontendDependenciesTest.php` (CI job "Forbidden frontend dependencies"). Toastr not installed because it needs jQuery (D9-2) | `test-output/pest/junit.xml`; `test-output/security/npm-audit.txt` |
| **AC6** Page-weight budgets are met or measured and recorded | PASS (met) | `Ac6PageWeightTest.php` (build: about 101 KB signed-in with production Livewire, about 11 KB public; SweetAlert2 lazy; no autoplay; lazy widgets). `tests/e2e/ui/page-weight.spec.ts` (browser: 139.6 KB signed-in-type with the unminified test Livewire, 10.8 KB public, desktop and phone) | `page-weight.md`, `test-output/page-weight-*.json` |

## Tests asked for in Prompt 09 §12

| Test | Where |
|---|---|
| Component render tests | `tests/Feature/Ui/ComponentRenderTest.php`, `SafeUrlAndIconsTest.php` |
| Playwright snapshots of the gallery at desktop and 360px | `tests/e2e/ui/gallery-snapshots.spec.ts` with baselines in `tests/e2e/__snapshots__/gallery-snapshots.spec.ts/` |
| axe: 0 serious or critical | `tests/e2e/ui/accessibility.spec.ts`, `auth-mfa.spec.ts`, `smoke.spec.ts` |
| Keyboard tests (modal focus trap, table navigation) | `tests/e2e/ui/keyboard.spec.ts` |
| Page-weight budget check in CI | `tests/e2e/ui/page-weight.spec.ts` (CI e2e job), `Ac6PageWeightTest.php` (CI Pest job) |
| Dashboard widget visibility tests by role and feature | `tests/Feature/Dashboard/DashboardVisibilityTest.php`, `DashboardPagesTest.php`, `Ac2DashboardsTest.php` |
| Isolation: dashboard widgets read only tenant-scoped data; no direct DB calls in views (arch) | `tests/Isolation/SetupChecklistIsolationTest.php`, `DashboardVisibilityTest` (isolation group), `tests/Arch/ViewsAndComponentsTest.php` |

## Security requirements (Prompt 09 §10)

| Requirement | Evidence |
|---|---|
| Components make no authorization decisions | Arch test "x-alt components make no authorization decisions"; widgets authorize in `WidgetVisibility` and the Livewire components |
| Confirmations end in a server call that re-authorizes | `confirm.js` calls `$wire.call` or submits the form; `DataTable::runBulk` authorizes (fail closed) and checks writability; e2e SEC9-01 |
| No inline secrets | Gitleaks: `test-output/security/gitleaks.json` |
| CSP-friendly | Arch test: no inline handlers, no `javascript:` URLs, no inline scripts (except the Prompt 06 device page); SweetAlert2 build without injected styles. A CSP header is follow-up P09-F7 (Prompt 38) |

## Manual verification (§13)

**Not yet done by a person.** See `MANUAL_CHECK.md` (follow-up P09-F6). The automated phone checks pass.
