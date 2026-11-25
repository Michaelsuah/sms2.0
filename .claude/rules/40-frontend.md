---
paths:
  - "resources/**"
  - "app/Livewire/**"
  - "package.json"
---
# Frontend (§30, D-06, D-64)
- Use Blade + Livewire + Tailwind + the Alpine bundled with Livewire, plus the AfroLandTech `x-alt-*` components.
- Don't add Bootstrap, jQuery, a separate `alpinejs` package, React, Vue or Inertia.
- Use SweetAlert2 for irreversible actions (after the server authorization check), Toastr for routine messages, Lucide for icons and MapLibre only for maps.
- Write plain-language labels and errors. Every status needs text or an icon, never colour alone. Pages must work at 360px on a slow connection.
- Never show stack traces, SQL or JSON to users. Show a friendly message with a reference number instead.
