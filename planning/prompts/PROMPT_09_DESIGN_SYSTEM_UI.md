# PROMPT 09 — AfroLandTech design system, component library and dashboard layouts

## 1. Purpose
Create the AfroLandTech Blade/Livewire/Tailwind component library and the dashboard layouts for each user group (§30), so that every module screen is consistent, beginner-friendly and accessible, and works on low-end Android devices and slow connections.

## 2. Architecture sections to review
§30 (all), §24 and §24.1 (usability, accessibility, low bandwidth, performance targets), §5 (Liberian context: limited computer experience, low-end Android, expensive data), D-06, D-64.

## 3. Implementation objectives
- An `x-alt-*` component library.
- Layouts for platform, governance, school, portal and public pages.
- Role dashboard shells for 12 user groups.
- A guided setup checklist component.
- Confirmation and toast patterns.
- Accessibility baselines enforced in CI.

## 4. Detailed tasks
1. **Design tokens.**
   - Tailwind theme: colours (AfroLandTech brand; AA contrast verified), typography scale (readable base ≥16px on mobile), spacing, radius, shadows.
   - Light theme first.
   - Document the tokens in `docs/design/tokens.md`.
2. **Starting point (D-64).**
   - Evaluate Flux UI free components. Confirm the licence and that they work with Livewire 4.
   - Use them only where they fit. The result must be a custom AfroLandTech design, not an unmodified template.
   - Record the decision in ADR `0011-ui-components`.
3. **Components (Blade, plus Livewire where interactive).**
   - Layout family: `layout.app`, `layout.public`, `layout.auth`.
   - Navigation: sidebar (responsive; collapses on mobile), topbar with profile, domain switcher (Principal), breadcrumbs, page header.
   - Content: card, stat card, table (Livewire: debounced search, sort, filters, pagination, row selection, bulk actions, responsive card view under `md`, empty state), form fields (text, select with search for long lists, date, money input with currency, file upload with limits, textarea, checkbox/radio groups, field help and errors), tabs, dropdown, modal (focus trap, restore focus), drawer, badge/status pill (text + icon, never colour only), alert, empty state, skeleton loader, pagination, stepper, timeline, print layout.
   - Icons: Lucide only, through one Blade icon component.
   - Confirmations: SweetAlert2 wrapper `alt-confirm` that states exactly what will happen and calls the server action. The server re-authorizes.
   - Toasts: Toastr wrapper bound to Livewire events.
4. **Dashboards (§30.2).**
   - Shell pages with widget slots for: Platform Administrator, Principal, School Administrator, Finance Officer, Registrar, Teacher, Class Sponsor, Student, Parent, DEO, County Education Officer, Ministry/National.
   - Widgets render only when the feature is active and the user holds the permission and scope.
   - Use placeholder widgets labelled "Coming in Prompt NN". These are visible to developers only and hidden in non-dev environments, never shown to users as functional.
5. **Guided setup checklist (§30.3).**
   - Component plus data model (tenant `setup_checklist_items`): school profile, academic year and structure, classes and subjects, staff, grading and promotion rules, fees, users.
   - Each item shows progress and a "do this next" link.
   - Provisioning seeds the items (hook used in Prompt 12).
6. **Errors and empty states.** Friendly error pages (403, 404, 419, 429, 500) that show the reference ID from Prompt 04. Plain-language copy.
7. **Low bandwidth.**
   - Budget: initial page JS+CSS ≤ 200 KB gzipped on authenticated pages and ≤ 100 KB on public pages. Adjust after measurement and record the result.
   - Lazy-load charts. Compress images. No autoplay.
8. **Restyle existing screens.** Restyle the login, MFA and feature management screens with the library.
9. **Component gallery.** A `/dev/components` route, available only in the local environment, for visual review and Playwright snapshot tests.
10. **Accessibility CI.** axe checks on the gallery and key pages, a keyboard navigation test for the modal and table, and a contrast check.

## 5. Required Claude Code agents
ux-accessibility-designer (lead), livewire-frontend-engineer, code-reviewer.

## 6. Required skills
blade-livewire-tailwind, ux-accessibility, playwright-browser-testing.

## 7. Required external tools
Tailwind, Livewire 4, Vite, Lucide, SweetAlert2, Toastr, Playwright, axe-core, optionally Flux UI (free).

## 8. Expected files and deliverables
`resources/views/components/alt/**`, `app/View/Components/**`, `app/Livewire/Ui/**`, `resources/css/app.css` tokens, `resources/js/ui/*.js`, dashboard shells, the setup checklist, `docs/design/*`, ADR 0011.

## 9. Database changes
Tenant: `setup_checklist_items`. Central: `platform_ui_preferences` (optional).

## 10. Security requirements
- Components never include authorization decisions; they receive pre-authorized data.
- The confirmation flow always ends in a server call that re-authorizes.
- No inline secrets.
- CSP-friendly (no inline event handlers outside Alpine directives).

## 11. Tenant isolation requirements
Dashboard widgets query only through tenant-scoped services. No direct DB calls in views (arch test).

## 12. Automated tests
- Component render tests.
- Playwright snapshots of the gallery at desktop and 360px widths.
- axe with zero serious or critical violations.
- Keyboard tests (modal focus trap, table navigation).
- Page-weight budget check in CI.
- Dashboard widget visibility tests by role and feature.

## 13. Manual verification
A human reviews the gallery on a real low-end Android phone or a throttled emulator and records screenshots.

## 14. Acceptance criteria
- AC1: The component library covers the §30.1–§30.4 elements and is documented.
- AC2: Layouts and dashboard shells exist for all 12 user groups. Widgets are permission-, scope- and feature-aware.
- AC3: The guided setup checklist exists.
- AC4: axe shows 0 serious or critical issues. Keyboard and contrast tests pass.
- AC5: No Bootstrap, jQuery, second Alpine, React or Vue (CI check green).
- AC6: Page-weight budgets are met or measured and recorded.

## 15. Dependencies on previous prompts
04, 07, 08 Passed. This prompt can run in parallel with Prompt 10 after 08.

## 16. Conditions before proceeding
None.

## 17. Documentation updates
Design docs, ADR 0011, CHANGELOG and the register.

## 18. Final report requirements
Protocol section D, plus screenshots and the axe summary.
