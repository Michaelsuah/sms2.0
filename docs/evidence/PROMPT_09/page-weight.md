# Prompt 09: page-weight budgets (task 7, AC6, §24.1)

**Budget:** the first load of JS+CSS, gzipped, is at most 200 KB on signed-in pages and at most 100 KB on public pages.

## Measured in the browser (`tests/e2e/ui/page-weight.spec.ts`, 1 December 2026)

The test collects every script and stylesheet the page loads and gzips each one (level 9). Raw results are in `test-output/page-weight-*.json`.

| Page | Project | JS + CSS (gzip) | Budget | Result |
|---|---|---|---|---|
| `/school/login` (signed-in-type page: app.css + app.js + Livewire) | desktop 1280 | 142,932 B (139.6 KB) | 200 KB | **Met** |
| `/school/login` | phone 360, Fast 3G | 142,932 B (139.6 KB) | 200 KB | **Met** |
| `/` (public layout: CSS only) | desktop and phone | 11,009 B (10.8 KB) | 100 KB | **Met** |

Breakdown for the signed-in-type page:

| File | Gzip size |
|---|---|
| `app.css` | 11,009 B |
| `app.js` | 3,688 B |
| `livewire.js` | 128,235 B |

**Why the sign-in page:** every signed-in page (dashboard, module screens) loads exactly the same first-load assets: `x-alt.layout.app` and `x-alt.layout.auth` both include `app.css`, `app.js` and Livewire. Dashboard widgets load lazily after the first paint, and SweetAlert2 loads on the first confirmation. The sign-in page can be measured without a second factor, so this test stays independent of the MFA tests.

**The test stack serves Livewire's unminified `livewire.js`** (128 KB gzipped) because the test environment runs with debug assets. In production, Livewire serves `livewire.min.js`, which is 86,306 B gzipped (measured from `vendor/livewire/livewire/dist/livewire.min.js`). That makes the production first load about **101 KB**.

## Measured from the build (`tests/Acceptance/Prompt09/Ac6PageWeightTest.php`)

The build check gzips the manifest entries plus `livewire.min.js` and asserts both budgets on every test run: about 101 KB signed-in and about 11 KB public. It also asserts that SweetAlert2 is only a dynamic import (a lazy chunk of 15.5 KB JS plus 5.0 KB CSS, gzipped) and that no view uses `autoplay`.

## What keeps it small

- System fonts only, so there is no web-font download.
- Icons are inlined SVG (no icon font, no icon JavaScript).
- Public pages load no Livewire and no Alpine.
- SweetAlert2 and the dashboard widgets load lazily.
- Tailwind emits only the classes that are used.

## Not measured here

Time to usable page on a real phone over a real Liberian network. The throttled "Fast 3G" project is a repeatable test profile, not a field measurement (§24.1: "targets to benchmark, not guarantees"). That is part of the manual check (`MANUAL_CHECK.md`) and of Prompt 39 (capacity and performance).
