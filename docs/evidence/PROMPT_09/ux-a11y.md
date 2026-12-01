# Prompt 09: usability and accessibility record (ux-accessibility skill, §30.3, §30.5, §24.1)

## Automated (all passing in the final runs; see `test-output/`)

| Check | Where | Result |
|---|---|---|
| axe (WCAG 2.0–2.2 A/AA): 0 serious or critical | Gallery (every component), gallery with the modal open, phone menu open, `/platform/login`, `/governance/login`, `/school/login`, 404 page, the platform dashboard and School Administrator dashboard after sign-in, welcome page; desktop 1280 and phone 360 with Fast 3G | **0 serious or critical** |
| Keyboard: modal | Opens with Enter; focus moves inside; 8×Tab and 4×Shift+Tab stay inside; Escape closes; focus returns to the opener | Pass |
| Keyboard: data table | ArrowDown, ArrowUp, Home and End move between rows (roving tabindex); sortable headers work with Enter; search works | Pass |
| Keyboard: tabs, dropdown, confirmation | Arrow keys switch tabs (only the selected tab is in the Tab order); Escape closes the dropdown and returns focus to its button; a destructive confirmation focuses Cancel | Pass |
| Contrast | `tests/Unit/Ui/ContrastTokensTest.php`: 23 text pairs at ≥ 4.5:1, 8 control and focus pairs at ≥ 3:1 | Pass |
| Text size | Base 16px; components never use text below 14px (test) | Pass |
| Status never colour only | Every badge has an icon and text (render test for each status) | Pass |
| 360 px | No horizontal scrolling on the welcome, sign-in and gallery pages; the table becomes cards and sorting becomes a select | Pass |
| Touch targets | Buttons, inputs, menu items and pagination: 44px minimum (`min-h-touch`) | By construction; render test |
| Plain-language errors | A field error sits next to its field, wired with `aria-describedby` and `aria-invalid`; error pages and failed-request toasts show no internals | Pass |

## Manual review by Claude Code (desktop gallery screenshot)

The approved baseline `tests/e2e/__snapshots__/gallery-snapshots.spec.ts/gallery-desktop-chromium.png` was reviewed: a clear hierarchy (page title, sections, cards), consistent button order (Cancel before the primary action), required fields marked "(required)" in words, examples under labels, statuses with icons, and an uncluttered layout. One improvement came out of the browser run: phones had no sort control, so one was added.

## Still to do by a person (§13)

Review on a real low-end Android phone. See `MANUAL_CHECK.md`.
