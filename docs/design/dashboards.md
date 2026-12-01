# Role dashboards and guided setup

§30.2: "Each user group gets its own dashboard, built from what its role and scope permit … There is never one identical dashboard for everyone, and governance dashboards never show platform administration menus." Prompt 09, UI-02, ADR 0012 §5–6.

## How a dashboard is built

The signed-in home of every domain (`platform.home`, `governance.home`, `school.home`, `student.home`, `parent.home`) is `App\Modules\Dashboard\Http\DashboardController`.

1. **Groups:** `GroupResolver` maps the identity to one or more `DashboardGroup`s. Staff and governance users are mapped by their baseline template roles (§16.1). Students and parents are mapped by their guard. A Class Sponsor needs an **active** sponsor or assistant-sponsor assignment, because sponsorship is an assignment, not a role (§10.3.1). Staff whose roles match none of the groups (for example Librarian, or a custom role) get the neutral "My work" group.
2. **Widgets:** `DashboardBuilder` gives each group the registered widgets (`WidgetRegistry`, `DefaultWidgets`) that `WidgetVisibility` allows. All of these must hold:
   - the **permission**, in the viewer's own domain catalog;
   - the **feature state** permits viewing for the school (without a school, the release status);
   - the **scope**: a class-subject assignment (Teacher), a sponsor assignment (Class Sponsor), a district, county or national geographic assignment (DEO, County, Ministry), own records (Student) or a verified guardian link (Parent). These fail closed.
3. A widget offered to several of a person's groups appears once. Groups with no visible widget are left out. With nothing at all, the page explains that tools will appear as modules are switched on.
4. A "Your account" section (two-step login status, signed-in sessions) is always shown.

Widgets are presentation. Every Livewire widget authorizes itself again on mount and on every request, and every link leads to a route that authorizes on the server.

## The twelve groups and their widgets

| Group | Working now | Placeholders (developer-only until the owning prompt) |
|---|---|---|
| AfroLandTech Platform Administrator | Feature catalog overview (`features.activate`) | Schools and onboarding (12), subscription payments (26), SMS credits (18), learner identity reviews (16), backups and monitoring (11) |
| Principal | Your school's modules (`features.request`) | Approvals (22), attendance today (19), results overview (21), fees collected (23), school reports to the district (34, governance side) |
| School Administrator | **Guided setup**, your school's modules | Students (16), staff and accounts (17), subscription (26) |
| Finance Officer | — | Payments today, outstanding fees (23), spending awaiting approval (24) |
| Registrar | — | Admissions (16), transfers (28), documents to issue (27) |
| Teacher | — | My classes today (17), attendance to take (19), grades due (20). Assigned classes only |
| Class Sponsor | — | My sponsored class (17), grade sheets to compile (21). Sponsored class only |
| Student | — | My results (29), lessons and assignments (31) |
| Parent | — | My children, fees and payments (29). Linked students only (no links until Prompt 16) |
| District Education Officer | — | School reports to review (34), schools in my district (14). Assigned district only |
| County Education Officer | — | District reports to review (34), schools in my county (14) |
| Ministry / National | — | County reports (34), statistics for publication (34) |

**Placeholders** carry the real permission, feature and scope of their future module, so their visibility is already tested. They are shown only when `config('alt.ui.dev_placeholders')` is on: `ALT_UI_DEV_PLACEHOLDERS`, which defaults to on in the `local` environment only. They are labelled "Coming in Prompt NN · Developer preview only", so they are never shown to users as working features.

**Owning prompts** replace their placeholder with a working widget: `app(WidgetRegistry::class)->replace(new Widget(...))` in the module's service provider, with a view or `livewire:` component that reads through a tenant-scoped service. They then add the widget to their own visibility tests.

## Guided setup checklist (§30.3)

- **Data:** tenant table `setup_checklist_items` (`key`, `position`, `status` pending or done, `completed_at`, `completed_by_ref`). It is seeded at provisioning (`SetupChecklistSeeder` in `alt.tenancy.seeders`; the Prompt 12 onboarding uses the same hook).
- **Steps** (`SetupItems`, permanent keys): `school_profile` (12), `academic_structure` (15), `classes_subjects` (17), `staff` (17), `grading_promotion` (20), `fees` (23), `users` (17).
- **Owning prompts** set the step's `route` when they add the screen, and call `app(SetupChecklist::class)->complete('<key>', $actor)` when the school finishes the step (audited `setup.step_completed`). `reopen()` exists for data that is removed later.
- **"Do this next"** links only when the screen exists **and** the person holds the step's permission. Otherwise it says the step opens later, or asks the responsible person. No link that does not work is ever offered.
- Shown to holders of `config.manage` (School Administrator) through the lazy `SetupChecklistWidget`.
