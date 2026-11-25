# Traceability matrix

Requirement → code → test → evidence. Statuses: Done, Partial, Not started, Gated-EV.

| ID | § | Status | Code | Tests | Evidence |
|---|---|---|---|---|---|
| TEN-07 | 9.5 | Partial — local central + three tenant databases exist; provisioning by the application and tenant seeding are Prompt 05 | `compose.yaml`, `docker/mysql/` | `tests/Acceptance/Prompt00/Ac5DatabasesTest.php` | `docs/evidence/PROMPT_00/` |
| TEN-08 | 9.4 note | Done | `compose.dev.yaml` (profile `tools`, 127.0.0.1) | `bin/verify-stack.sh` passes without phpMyAdmin running | `docs/evidence/PROMPT_00/verify.txt` |
| UI-01 | 30.1, D-06, D-64 | Partial — Livewire, Tailwind and Vite installed; SweetAlert2, Toastr, Lucide and the component library are Prompt 09, MapLibre Prompt 14 | `composer.json`, `package.json`, `vite.config.js` | `tests/Acceptance/Prompt00/Ac4FrontendStackTest.php` | `docs/evidence/PROMPT_00/` |
