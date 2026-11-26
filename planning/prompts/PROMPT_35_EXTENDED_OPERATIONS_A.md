# PROMPT 35 — Transportation, library, hostel, inventory, procurement activation and student ID cards

## 1. Purpose
Build the first group of centrally activated extended school modules (§11, Phase 6):
- Transportation, with offline boarding marks
- Library, Hostel and Inventory
- Procurement as its own activatable module, linking goods received to inventory
- Student ID Cards (CR80 print-ready PDF, designer, printer profiles)

Each adds zero footprint when inactive.

## 2. Architecture sections to review
§11 intro, §11.1, §11.2, §11.3, §11.4, §11.7, §11.10, §14.7 (transport offline marks), §16.1.1 (transport coordinator and driver), §17 (library, hostel, transport, inventory and ID card reports), §21, §21.1, §27 Phase 6, §28 (GPS, direct printer integration and chip encoding are out of scope).

## 3. Implementation objectives
Each module is complete per its §11 attribute table, feature-gated, permission-scoped, tenant-isolated and tested. An inactive module has no menus, no jobs and no data growth.

## 4. Detailed tasks
1. **Transportation (§11.3).**
   - Vehicle register: ownership (school-owned, leased, contracted), registration, capacity, insurance (insurer, policy, expiry), roadworthiness certificate (expiry), status.
   - Drivers: linked to HR staff, or contracted without HR; licence number, class and expiry.
   - Routes with ordered stops and pickup and drop-off times; assigned vehicle and driver per term.
   - Student assignment to route and stop per year, with a capacity check against the vehicle.
   - Trips (vehicle, driver, date, morning or afternoon) with boarding and drop-off marks per student, **offline-capable** on the coordinator's or driver's phone through the Prompt 30 sync framework. Conflicts are flagged for review like attendance. An unaccounted-student alert goes to the coordinator.
   - Transport fee items through the Fee Structure (Prompt 23) where charged; transport fund tracking (Prompt 24).
   - Fuel records (date, quantity, cost, odometer), maintenance and repairs, inspections.
   - Incidents (accident, breakdown, behaviour, injury) with severity, actions and follow-up; **restricted access**.
   - Notifications of route changes, delays and incidents to the affected parents.
   - Expiry alerts for insurance, licences and roadworthiness.
   - Reports: rosters, bus attendance, capacity utilisation, fuel and maintenance cost per vehicle, document expiry, incidents, fee status.
   - Roles: drivers see only their own trips and rosters. Rosters are visible only to transport staff and the affected families.
   - **No GPS tracking** (§28).
2. **Library (§11.1).** Catalogue; members (enrolled students and active staff); borrow, return and renew; overdue tracking; optional digital resource catalogue and reservation queue; loan periods and fine rules (if any) as configuration; overdue reminders through the engine (SMS if enabled); circulation, overdue and most-borrowed reports. No cross-tenant catalogue sharing.
3. **Hostel (§11.2).** Hostels, rooms and beds; allocation to students; occupancy; incident and log notes; optional visitor log and check-in/out; hostel fees billed through Finance or tracked separately (config); allocation confirmation to the parent; incident notices where configured (§11.2); occupancy and fee status reports. Only relevant staff and the student's own guardians can view a student's hostel record.
4. **Inventory (§11.4).** Item catalogue, stock in and out, a basic asset register, low-stock indication and alerts; optional depreciation tracking (informational only, not accounting) and supplier link; stock and asset reports. Restricted to store and admin roles.
5. **Procurement module (§11.10).** Expose the Prompt 24 procurement workflow as its own catalog entry with dependencies (Finance, Budgets, Inventory). Goods received update inventory stock when Inventory is active.
6. **Student ID Cards (§11.7).**
   - A visual designer that positions elements on a CR80 card (85.60 × 53.98 mm), front and back, portrait or landscape. Elements are **bound to student-record fields** (including custom fields), not typed text. Logo, colours and background. Signature image (restricted, rendering only).
   - Templates are versioned per school; a new year just regenerates the cards.
   - Photo capture or upload with cropping (restricted, tenant-scoped).
   - Optional barcode or QR encoding **only the student ID number**.
   - Output: PDF at exact card dimensions, front and back as separate pages for duplex printing, printed via the OS driver. No direct printer integration.
   - Printer profiles (page size, orientation, simplex or duplex, small x/y offsets for calibration) and a test print.
   - Batch print by class, single print and reprint.
   - Issuance log: student, template version, academic year, user, date, reason (new, reprint, lost or replaced).
   - Optional replacement-card fee through the Fee Structure.
   - Reports: cards issued, students missing photos, reprints.
7. **Pending-items providers** for deactivation previews, e.g. open loans, active hostel allocations, scheduled trips.
8. **Notifications** through the engine only.

## 5. Required Claude Code agents
laravel-backend-engineer (lead), pwa-offline-specialist (transport marks), livewire-frontend-engineer, financial-integrity-specialist (fees and fund links), security-engineer, code-reviewer.

## 6. Required skills
laravel-module-development, pwa-offline-sync, secure-documents, blade-livewire-tailwind, pest-testing, playwright-browser-testing.

## 7. Required external tools
A PDF renderer (with exact dimension support), a barcode or QR library, Pest, Playwright.

## 8. Expected files and deliverables
`app/Modules/{Transportation,Library,Hostel,Inventory,Procurement,IdCards}/**`, UIs, card templates, docs and role guides.

## 9. Database changes
Tenant tables per module, for example:
- `vehicles`, `drivers`, `routes`, `route_stops`, `transport_assignments`, `trips`, `trip_marks`, `trip_mark_conflicts`, `fuel_records`, `maintenance_records`, `vehicle_inspections`, `transport_incidents`
- `library_items`, `library_copies`, `library_members`, `loans`, `reservations`, `library_fines`
- `hostels`, `hostel_rooms`, `hostel_beds`, `hostel_allocations`, `hostel_logs`, `hostel_visitors`
- `inventory_items`, `stock_movements`, `assets`
- `id_card_templates`, `id_card_template_versions`, `printer_profiles`, `id_card_issuances`

Register every table in the data classification registry (Prompt 13).

## 10. Security requirements
- Role-scoped access per module.
- Incidents restricted.
- Minors' photos restricted.
- QR encodes only the ID number.
- Signature images are used only in rendering.

## 11. Tenant isolation requirements
Isolation tests for all routes, offline sync endpoints, PDFs and jobs.

## 12. Automated tests
- Per-module feature tests.
- Transport capacity checks; offline marks sync with conflict flagging; unaccounted alert; expiry alerts.
- Library overdue reminders with no duplicates.
- Hostel visibility.
- Inventory stock math.
- Procurement GRN updates stock.
- ID card PDF dimensions exactly 85.60 × 53.98 mm, duplex page order, offsets applied; QR content equals the student ID only.
- Inactive modules: no menus, no jobs.
- Isolation.

## 13. Manual verification
Print a test ID card on a real card printer or an inkjet PVC tray with a printer profile and record the calibration offsets. A coordinator marks boarding offline on a phone.

## 14. Acceptance criteria
- AC1: Each module matches its §11 attribute table (features, configuration, notifications, reports, security, dependencies).
- AC2: Transport offline marks work through the shared sync framework, with conflicts going to review.
- AC3: ID cards are print-ready per §11.7 with the issuance log.
- AC4: Zero footprint when inactive. Isolation passes.

## 15. Dependencies on previous prompts
23, 24, 25, 27, 30 Passed. Order within Phase 6 follows onboarded schools' needs (§27); may run in parallel with 36.

## 16. Conditions before proceeding
AfroLandTech confirms which Phase 6 modules pilot schools need first. Unneeded modules may be deferred and recorded in the register.

## 17. Documentation updates
Module docs, role guides (transport coordinator, librarian, warden, store officer, registrar for ID cards), CHANGELOG and the register.

## 18. Final report requirements
Protocol section D, plus a per-module completion table.
