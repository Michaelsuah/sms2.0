# AfroLandTech component library (`x-alt.*`)

Blade components in `resources/views/components/alt/`, used as `<x-alt.name>`. The prompts call the family "x-alt-*". Interactive parts use the Alpine that Livewire bundles (D-06), through named `Alpine.data` components in `resources/js/ui/`. Lists use the Livewire `DataTable` base. Every component is shown on the gallery at `/dev/components` (local and testing environments only). Prompt 09, §30.1–§30.5, ADR 0012.

**Rules for every screen**

1. **Compose pages from these components.** Don't style raw HTML with ad-hoc colours (`docs/design/tokens.md`).
2. **Components never decide authorization.** They display data that the controller, Livewire component or service has already authorized. Every action they trigger is authorized again on the server. `tests/Arch/ViewsAndComponentsTest.php` enforces this.
3. **Views never query the database.** Data comes from tenant-scoped services (same arch test).
4. **No inline event handlers** (`onclick=`, `javascript:`). Use Alpine directives only, which keeps pages CSP-friendly.
5. **Write plain-language labels and messages.** Mark required fields, put examples in `help`, and give every status a text label.

## Layouts and navigation

| Component | Purpose / notes |
|---|---|
| `x-alt.layout.app` | Signed-in layout for every domain: skip link, responsive sidebar, topbar, `main#main`, toasts, Livewire scripts. Its `$shell` (menu, user, domain switch) comes from `App\View\Shell\ShellComposer`, which uses the domain menu (permission- and feature-filtered). Props: `title` |
| `x-alt.layout.auth` | Sign-in, two-step login and password screens: centred card, no navigation |
| `x-alt.layout.public` | Public pages. **CSS only**: no Livewire and no Alpine, which keeps them under the 100 KB budget. Props: `title` or `fullTitle`, `description`, `nav` (list of `[label, url]`). The phone menu uses `<details>` |
| `x-alt.layout.print` | Print-friendly page: black on white, no navigation, A4. Props: `title`, `subtitle`, `generatedAt` |
| `x-alt.nav.sidebar` | Fixed on `lg`. Below that it is a dialog opened from the topbar menu button (focus trapped, Escape closes) |
| `x-alt.nav.menu` | The domain menu list (`data-menu="<domain>"`). The current page has `aria-current="page"` |
| `x-alt.nav.topbar` | Menu button, domain switcher, profile dropdown (sessions, sign out) |
| `x-alt.nav.domain-switcher` | The Principal's school ⇄ school-reporting switch (§16.3). Shown only with a verified link, and the switch route checks again |
| `x-alt.breadcrumbs` | `items`: list of `[label, url\|null]`. The last item is the current page |
| `x-alt.page-header` | `title`, `description`, `breadcrumbs`, slot `actions` (primary actions top-right, hidden in print) |

## Content

| Component | Purpose / notes |
|---|---|
| `x-alt.card` | `title`, `description`, `headingLevel` (default 2), slots `actions` and `footer` |
| `x-alt.stat-card` | `label`, `value` (pre-formatted text), `icon`, `hint`, `href` |
| `x-alt.badge` | Status pill: **icon + text**. `status`: success, warning, danger, info or neutral. `icon` overrides the default |
| `x-alt.alert` | Inline message. `type`: success, warning, danger or info. `title`. Danger and warning use `role="alert"`, the others `role="status"` |
| `x-alt.empty-state` | `title`, `description`, `icon`. The slot holds the next action ("No classes yet — add your first class") |
| `x-alt.skeleton` | Loading placeholder for lazy widgets (`lines`, `label`). Announced once |
| `x-alt.stepper` | `steps`: list of `['label', 'status' => done\|current\|upcoming]`. Each status is written in words |
| `x-alt.timeline` | Recent activity. `items`: `['title', 'time', 'description'?, 'icon'?]` |
| `x-alt.pagination` | View for every Laravel paginator (registered as the default). Inside Livewire use `->links('components.alt.pagination', ['livewire' => true])`. Shows "Page X of Y · N records" |
| `x-alt.icon` | **The only icon component (D-64, Lucide).** `name`, `label` (only for an icon that stands alone), `size`. Icons are inlined from `resources/icons/lucide/`, so they cost no JavaScript. To add one, list it in `scripts/sync-lucide-icons.mjs`, run `make icons` and commit the SVG |
| `x-alt.button` | `variant`: primary, secondary, danger or ghost. `type`, `href` (renders a link), `icon`, `iconRight`, `size` (md or sm). Always 44px high |

## Forms (`x-alt.field.*`)

Every field gets a visible label, "(required)" written in words, `help` text with an example, and its error shown next to it in simple language (`role` and `aria-describedby` are wired). In Livewire, bind with `wire:model`; the error key follows it.

| Component | Purpose / notes |
|---|---|
| `x-alt.field` | The wrapper (`field/index.blade.php`). Use it to wrap a custom control: `id`, `label`, `help`, `errorKey`, `required`, `as="fieldset"` |
| `x-alt.field.input` | Text-like inputs (`type`: text, email, tel, password…) |
| `x-alt.field.select` | Native select for short lists. `options` `[value => label]`, `placeholder` |
| `x-alt.field.select-search` | **Searchable select for long lists** (§30.3): an ARIA combobox (type, arrow keys, Enter, Escape). Posts a hidden input named `name` and forwards `wire:model` |
| `x-alt.field.date` | Native date picker (`YYYY-MM-DD`), with `min` and `max` |
| `x-alt.field.money` | Amount plus currency (LRD or USD by default). The amount is text with a decimal keypad, **never a float**. The server parses it with `App\Support\Money`. It never converts currencies |
| `x-alt.field.file` | States the limits in words ("Allowed: PDF, JPG. Largest size: 5 MB."). `accept`, `maxKb`, `multiple`. The server validates again and stores through `FileStore` |
| `x-alt.field.textarea` | `rows` |
| `x-alt.field.checkbox` | Single checkbox with its label beside it (large touch area) |
| `x-alt.field.choice-group` | Radio (`type="radio"`) or checkbox group in a fieldset with a legend |

## Interaction

| Component | Purpose / notes |
|---|---|
| `x-alt.tabs` + `x-alt.tab-panel` | WAI-ARIA tabs (arrow keys, Home, End). Give the same `id` / `tabs-id` to both |
| `x-alt.dropdown` + `x-alt.dropdown-item` | Disclosure menu: Escape closes and returns focus to the trigger, a click outside closes it. Items are links (`href`) or buttons (`type`) |
| `x-alt.modal` | Add, edit, view or assign (§30.4). Focus is trapped (`x-trap`), the page behind is inert, focus returns to the opener, and Escape or the close button closes it. Open with `$dispatch('alt-modal-open', { name })`, or from Livewire with `$this->dispatch('alt-modal-open', name: '…')`. **Never use it for a confirmation** |
| `x-alt.drawer` | Side panel (filters on phones, supporting information). Events `alt-drawer-open` and `alt-drawer-close` |
| `x-alt.confirm` | **SweetAlert2 confirmation** (§30.4) for deletions, sensitive or irreversible actions, promotion, finalising results, approvals and rejections, and important financial operations. `title` and `text` say *exactly* what will happen. After "yes" it calls the Livewire `action` (with `args`) or submits the enclosing form. **The server action must authorize again.** A destructive action never has the default focus. SweetAlert2 loads on first use |
| `x-alt.toasts` | Toast stack, one per layout. **Our own Toastr-style toast (decision D9-2, Q-112)**: the toastr package needs jQuery, which D-06 forbids. Types: success, info, warning, error. Raise one from Livewire with `$this->toast('success', 'Saved.')` (trait `App\Livewire\Ui\Toasts`) or `dispatch('alt-toast', …)`. After a redirect use `session()->flash('alt.toast', [...])`. In JavaScript use `window.altToast.success()`. Text only. Pauses on hover and focus. Errors are announced at once. Use toasts for routine saves; confirm irreversible actions first |
| Failed Livewire requests | Show a plain-language toast instead of Livewire's error dialog, with the reference number for server errors (`resources/js/ui/index.js`) |

## Lists: `App\Livewire\Ui\DataTable`

The base of every list screen (§30.1 "Livewire-powered tables are the default"). Extend it and implement:

- `columns()`: `Column::text|number|status(key, label, sortable, primary)`. The primary column is the row header and the card title on phones.
- `rows()`: a `LengthAwarePaginator` of display-ready arrays (`id`, one value per column, optional `url`) **from a tenant-scoped service**. Apply `$this->search`, `sortColumn()` and `sortDescending()` (only declared sortable columns) and `activeFilters()` (only declared options).
- Optional: `filterDefinitions()` (`Filter`), `bulkActions()` (`BulkAction` with the exact confirmation sentence), `emptyState()`, `recordName()`.
- Bulk actions **fail closed**. Override `authorizeBulk()` and `handleBulk()`, and re-scope `$ids` through your own query, because they come from the browser.
- Authorize the component in `mount()` and `hydrate()` (`AuthorizesComponent`, `FeatureGatedComponent`).

What you get: debounced search (never in the URL), sortable headers with `aria-sort`, filters, rows per page (10/15/25/50), pagination, select-all for the page (ids re-read on the server), a bulk bar, a table from `md` up and **cards below `md`**, arrow-key row navigation (roving tabindex), and empty states for "nothing yet" and "no match". The gallery example is `App\Livewire\Ui\Gallery\DemoTable`.

## Dashboards and guided setup

| Component | Purpose / notes |
|---|---|
| `x-alt.dashboard.widget` | Frame of one dashboard widget (receives an already-authorized `Widget`). Livewire widgets load lazily |
| `x-alt.dashboard.placeholder` | "Coming in Prompt NN" placeholder. **Developer-only** (`alt.ui.dev_placeholders`, local) |
| `x-alt.setup-checklist` | Guided setup (§30.3): "N of M steps done", a progress bar, "Do this next", and each step with its status in words |

See `docs/design/dashboards.md`.
