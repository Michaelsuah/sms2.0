---
name: blade-livewire-tailwind
description: "Build UI with Blade, Livewire 4, Tailwind and the Alpine bundled with Livewire using the AfroLandTech component library (x-alt-* components)."
---

# blade-livewire-tailwind

Covers: Blade + Livewire + Tailwind + Alpine. Applies to AfroLandTech SMS 2.0 (architecture v1.4, `docs/architecture/`).

## Workflow
1. Compose pages from x-alt-* components (layout, card, table, form fields, modal, badge, empty-state).
2. Livewire component: authorize in mount() and in every action; #[Locked] for IDs; validate with plain-language messages.
3. Tables: search (debounced), sort, filter, pagination, selection, bulk actions, responsive card view below md.
4. Irreversible actions → SweetAlert2 confirmation stating exactly what will happen, then server authorization.
5. Success/info → Toastr.
6. Icons → Lucide only.
7. Lazy-load heavy widgets; keep initial payload small.

## Checklist
- [ ] No Bootstrap, no jQuery, no separate alpinejs import
- [ ] Every status has text/icon, not colour only
- [ ] Labels on inputs; visible focus
- [ ] Print-friendly views for reports

## Quality bar
Component renders tested; Playwright smoke at 360×640 viewport passes.

## Always
- Inspect existing code first; preserve valid work.
- Cite requirement IDs and § numbers.
- Never present placeholders as complete; never invent prices, agreements, legal answers or approvals.
