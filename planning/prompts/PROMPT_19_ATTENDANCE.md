# PROMPT 19 — Student and staff attendance

## 1. Purpose
Implement daily and period student attendance, staff attendance and attendance reports. This includes the offline-ready, idempotent sync API and the confirmed attendance conflict rule (flag for review, never last-write-wins). Notifications go through the engine.

## 2. Architecture sections to review
§10.5, §14.2 (attendance offline), §14.5 (attendance conflict rule), §9.11.4 (attendance locks structure), §10.10 (staff attendance; never applied to pay automatically, §11.8), §12.2 (Attendance triggers notifications), §17 (attendance reports), §21 (dependencies: Timetable, Notification Engine).

## 3. Implementation objectives
- Teachers record attendance quickly on phones.
- Schools choose daily or per-period mode per level.
- Offline submissions sync idempotently, and conflicts with online changes go to a review queue.
- Reports by student, class and staff.
- Optional absence notifications.

## 4. Detailed tasks
1. **Configuration.** Per academic level: mode (daily, or per timetable period), status codes (Present, Absent, Late, Excused, plus school-defined codes with labels), whether parent absence notification is enabled and its channels (SMS consumes credits).
2. **Student attendance.**
   - Register screen for a class (daily) or class-subject period (from the timetable).
   - Defaults to all Present with quick toggles; fast on a 360px screen.
   - Saved per student per date per period.
   - Permission: teachers for their assigned classes or periods (assignment scope); admins school-wide.
   - First attendance record locks the academic structure (call `StructureLock`).
3. **Corrections.** Edits after the same-day window (school setting) are administrative corrections with a reason and are audited.
4. **Sync API (for Prompt 30).**
   - `POST /api/v1/school/attendance/batches` with an `Idempotency-Key`. Each record carries a client UUID and `client_recorded_at`.
   - The server validates exactly as online (assignment, feature state, structure).
   - Conflict: if the server record was changed online after the device's base version, the incoming change is **not applied**. Create an `attendance_conflicts` row for review (teacher or admin resolves it by choosing a value, with a reason). There is no automatic last-write-wins (§14.5).
   - The response returns per-record status.
5. **Staff attendance.** Daily capture by an authorized admin (and optional self-check-in later). Never linked automatically to payroll (§11.8).
6. **Notifications.** Optional absence notice to guardians via the engine, batched per class and day with an idempotency key. SMS only if the school enables it.
7. **Reports.** Through the ReportOutput service: by student (period range), class (daily summary, rates), staff, and chronic absence list. PDF and XLSX. These feed governance aggregates later (Prompt 34) and the transfer packet summary (Prompt 28).
8. **Dashboard widgets.** Teacher "today's registers to take"; admin "attendance today" summary.
9. **Feature gating.** `attendance.student` and `attendance.staff` capabilities (central activation), and pending-items provider entries.

## 5. Required Claude Code agents
laravel-backend-engineer (lead), livewire-frontend-engineer, pwa-offline-specialist (API contract review), code-reviewer.

## 6. Required skills
laravel-module-development, api-development, pwa-offline-sync, blade-livewire-tailwind, pest-testing.

## 7. Required external tools
Pest, Playwright (mobile).

## 8. Expected files and deliverables
`app/Modules/Attendance/**`, Livewire register UI, the sync API, the conflict review UI, reports, `docs/modules/attendance.md`, and `docs/api/attendance-sync.md`.

## 9. Database changes
Tenant: `attendance_settings`, `attendance_status_codes`, `student_attendance`, `staff_attendance`, `attendance_corrections`, `attendance_conflicts`, `attendance_sync_batches`.

## 10. Security requirements
- Assignment-scoped access.
- Corrections audited.
- The sync API is authenticated, rate-limited and idempotent.
- No PII in URLs.

## 11. Tenant isolation requirements
Isolation tests for register routes, the sync API, reports and notification jobs.

## 12. Automated tests
- Daily and period modes.
- Teacher restricted to assigned classes.
- Structure lock on first record.
- Idempotent batch replay creates nothing new.
- A conflict after an online change creates a review item and doesn't overwrite.
- Corrections audited.
- Absence notification batching with no duplicates and credit checks.
- Reports correct against fixtures.
- Playwright mobile register in under 60 seconds for 40 students (performance budget).

## 13. Manual verification
A teacher takes a register on a phone-sized viewport. An admin corrects one entry with a reason.

## 14. Acceptance criteria
- AC1: Student daily and period attendance and staff attendance work as configured.
- AC2: The sync API is idempotent, and conflicts are routed to review (§14.5).
- AC3: Reports in PDF and XLSX through ReportOutput.
- AC4: Notifications only through the engine, with credit enforcement.
- AC5: Isolation and assignment-scope tests pass.

## 15. Dependencies on previous prompts
17, 18 Passed.

## 16. Conditions before proceeding
None.

## 17. Documentation updates
Module doc, API doc, a teacher quick guide "Taking attendance", CHANGELOG and the register.

## 18. Final report requirements
Protocol section D.
