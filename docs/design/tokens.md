# Design tokens

The AfroLandTech colours, type, spacing and shapes. They are defined once in `resources/css/app.css` (Tailwind v4 `@theme`), and every component uses them. A screen never uses raw hex values or Tailwind's default palette. Prompt 09, §30, §30.5, §24.1.

Light theme first. A dark theme is not part of v1.4.

## Colour

> **The brand colours are provisional (open question Q-113).** AfroLandTech has not supplied a brand palette. Change the `--color-brand-*` values in `app.css` only. Then run `make test` (the contrast test) and refresh the gallery snapshots (`make e2e-update-snapshots`).

| Token (Tailwind class stem) | Value | Use |
|---|---|---|
| `brand-50` … `brand-950` | `#eef7f8` … `#07232a` | Brand scale. `brand-700` is the primary action colour, `brand-950` the sidebar |
| `ink` | `#0f172a` | Body text |
| `ink-muted` | `#475569` | Secondary text, help text (7.6:1 on white) |
| `surface` | `#ffffff` | Cards, inputs, dialogs |
| `canvas` | `#f6f7f9` | Page background |
| `line` | `#cbd5e1` | Decorative borders and dividers (not used alone to identify a control) |
| `line-strong` | `#64748b` | Control borders (inputs, secondary buttons): 4.8:1 on white |
| `success-fg / -bg / -line` | `#166534 / #f0fdf4 / #15803d` | Done, active, saved |
| `warning-fg / -bg / -line` | `#92400e / #fffbeb / #b45309` | Needs attention, read-only, waiting |
| `danger-fg / -bg / -line` | `#b91c1c / #fef2f2 / #dc2626` | Problems, destructive actions |
| `info-fg / -bg / -line` | `#1e40af / #eff6ff / #2563eb` | Information, scheduled |
| `neutral-fg / -bg / -line` | `#334155 / #f1f5f9 / #64748b` | Inactive, not started |

**Status is never shown by colour alone (§30.5).** A status always has text, and an icon as well, through `x-alt.badge` and `x-alt.alert`.

**Contrast (WCAG 2.2 AA)** is checked by `tests/Unit/Ui/ContrastTokensTest.php`. Text pairs must reach 4.5:1, and control borders and the focus outline 3:1. axe also checks the rendered pages (`tests/e2e/ui/accessibility.spec.ts`).

## Type

- **System fonts only** (`system-ui`, Roboto, Segoe UI, …). No web font is downloaded on expensive mobile data (§5, §24.1).
- **Base size 16px** on every device (`html { font-size: 100% }`). Body text uses `text-base`. Nothing is smaller than `text-sm` (14px), and components never use `text-xs`. A test enforces this.
- Headings: page title `text-2xl` (phone) to `text-3xl` (sm and up), bold. Section `text-xl` semibold. Card `text-lg` semibold.
- Numbers in tables and statistics use `tabular-nums`.

## Spacing, size and shape

| Token | Value | Use |
|---|---|---|
| `--spacing-touch` (`min-h-touch`, `min-w-touch`, `size-touch`) | 2.75rem = 44px | Minimum height and width of every button, input, link-button and menu item (§30.5 touch-friendly) |
| `--radius-control` (`rounded-control`) | 0.5rem | Buttons, inputs, alerts |
| `--radius-card` (`rounded-card`) | 0.75rem | Cards, dialogs, toasts |
| `--shadow-card` | subtle 1–3px | Cards |
| `--shadow-overlay` | 10–25px | Dropdowns, dialogs, toasts |

The page gutter is 16px on phones (`px-4`) and 24–32px on larger screens. Content is at most `max-w-7xl` wide.

## Focus and motion

- One visible focus style everywhere: `:focus-visible { outline: 3px solid brand-700; outline-offset: 2px }`. It is never removed.
- `prefers-reduced-motion: reduce` turns off animations and transitions.

## Print

`@page { size: A4; margin: 15mm }`. Anything marked `data-print="hide"` (sidebar, topbar, actions, filters, toasts) is hidden when printing, and `data-print="full"` content uses the full width. See `x-alt.layout.print`.
