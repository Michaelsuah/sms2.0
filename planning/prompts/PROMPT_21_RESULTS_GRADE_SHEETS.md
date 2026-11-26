# PROMPT 21 — Results, the three grade sheets, ranking and grade change alerts

## 1. Purpose
Produce exactly the three grade-document types (Master Grade Sheet, Periodic Grade Sheet/Report Card, Final Yearly Grade Sheet/Report Card) with assignment-scoped access, compilation (Print All / Download All) and audit. Add school-configurable ranking, and grade change alerts, including parent notification of finalized-grade changes with idempotent delivery.

## 2. Architecture sections to review
§10.4.4 (complete, including access control), §10.4.5, §10.4.9 (complete), §10.3.1 (access table), §10.4.12 (descriptive report cards), §14.3.1 (sponsor access governs offline caching), §17 (Grade Change Report), §18.2, §30.4 (Print All confirmations), §12.5 (parent SMS credit check).

## 3. Implementation objectives
- Three sheets only, built from finalized data.
- The periodic sheet is cumulative: it fills in as each period is finalized.
- Access requires permission and an active assignment, checked on the server, including PDF generation.
- Every sponsor action is audited.
- Ranking follows the school's tie rule.
- Alerts are consolidated. Parent notices are deduplicated and never block the grade change.

## 4. Detailed tasks
1. **PDF renderer ADR (`0017-pdf`).** Choose a headless Chromium approach (e.g. spatie/browsershot inside a controlled container) or dompdf. Criteria: fidelity of the school's templates, A4/Letter support, performance on KVM 4, and no remote resource loading. Generate PDFs in the `reports` queue for batches.
2. **Master Grade Sheet.**
   - Selection: Academic Year → Class → Subject.
   - Rows: every student in the class. Columns: the configured periods and the semester exam(s) as applicable.
   - Actions: view, print, PDF.
   - Access: a subject teacher only for their assigned subjects. The sponsor gets all subjects, with "Print All Subjects" and "Download All Subjects".
3. **Periodic Grade Sheet (per student, cumulative).**
   - Selection: Academic Year → Class. Students are listed, each with Print and Download, plus Print All and Download All.
   - One document per student with a column for every configured period and exam. Columns fill in as periods are finalized.
   - Shows semester averages, and rank if enabled.
   - Descriptive levels use the descriptive template.
4. **Final Yearly Grade Sheet / Report Card.**
   - All finalized period grades, both semester exams, semester and yearly averages, grade/remark, promotion status (from Prompt 22 when available; until then show "pending promotion decision", never a fake value), rank where enabled, and school-configured fields.
   - Generated from calculated data only, never from a manually entered average.
5. **No fourth type.** Add an arch test: the registered grade-sheet types enum equals exactly three. Any component breakdown sheet (D-50) is registered as an "extra output" of the Master sheet, not as a new grade-sheet type.
6. **Access control.**
   - Policies combine permission AND assignment (subject teacher, primary sponsor, assistant grants, admin role).
   - Checked for view, compile, print and download, **including inside the queued PDF job** (re-authorize the requesting user when the job runs).
   - Assistant permissions are honoured per report type and action.
   - Audit every view, compile, print and download by sponsors and assistants (user, class, report type, year/period, time), and every export and download by any user (§18.5).
7. **Ranking (§10.4.5).** Config: enabled/disabled, scope (class by default), tie method (shared rank with gap, or shared rank without gap). Calculated from finalized overall results only. The periodic sheet shows the current rank; the final sheet shows the yearly rank. When disabled, rank never appears.
8. **Grade change alerts (§10.4.9).**
   - Listen to `GradeChanged` for non-Draft changes. Record all the required fields, including dependent recalculations (semester, yearly, rank, promotion).
   - Staff recipients (configurable defaults): the original submitter if someone else made the change, the class sponsor, and holders of `grade.receive_change_alerts`.
   - Channels: in-app always; email/push if enabled; SMS only if the school opts in.
   - One consolidated alert per action.
9. **Parent notification for finalized changes.**
   - Recipients: all linked guardians with contact details.
   - Content: student and class, subject and period/exam, previous and revised grade, date, and the optional parent-facing explanation. The internal reason is never sent unless the school chose it as the explanation.
   - PWA push and in-app by default; SMS if the school enabled parent grade-change SMS (credit check; on insufficient credit the SMS isn't sent, the failure is logged and push still goes).
   - One combined notice per guardian per channel per correction action.
   - Idempotency key = (grade change record, recipient, channel).
   - Failures never roll back the change; they go to a follow-up list where staff can retry.
10. **Issued document flag.** If an issued report card or transcript is affected (Prompt 27 registry), flag it "affected by a later grade change". Implement the hook now; Prompt 27 consumes it.
11. **Grade Change Report** (§17) by class, subject, teacher, period and date range, with delivery status, through ReportOutput.

## 5. Required Claude Code agents
academic-rules-specialist (lead), livewire-frontend-engineer, integrations-notification-engineer (alerts), identity-access-specialist (access matrix), code-reviewer.

## 6. Required skills
academic-calculations, secure-documents, notifications-sms, auth-mfa-authorization, blade-livewire-tailwind, pest-testing.

## 7. Required external tools
A PDF renderer, Pest, Playwright.

## 8. Expected files and deliverables
`app/Modules/GradeSheets/**`, `app/Modules/Ranking/**`, `app/Modules/GradeChangeAlerts/**`, Blade PDF templates (numeric and descriptive), ADR 0017, golden PDF data tests, and docs.

## 9. Database changes
Tenant: `ranking_settings`, `calculated_ranks`, `grade_change_alerts`, `grade_change_notifications` (unique on change, recipient and channel), `grade_sheet_access_log` (append-only), `report_card_fields` (school-configured), `notification_followups`.

## 10. Security requirements
- Server-side authorization including queued jobs.
- Audit of all sponsor actions.
- No financial category on any sheet (test).
- PDFs generated without remote resources.
- Parent notices carry no internal reasons.

## 11. Tenant isolation requirements
Isolation tests for sheet routes, PDF jobs, alert jobs and the report.

## 12. Automated tests
- Access matrix (subject teacher, sponsor, assistant with each grant combination, admin, other staff) for each sheet and action, including the PDF job path.
- The periodic sheet fills in as periods are finalized.
- The final sheet uses calculated values only.
- Exactly three types (arch).
- Ranking ties: both methods; disabled hides rank.
- Alert consolidation.
- Parent notices: single per guardian per channel; retry doesn't duplicate; insufficient SMS credit leaves push delivered; failure doesn't block.
- Golden data for sheets from a fixture school.

## 13. Manual verification
A sponsor prints all report cards for a class. An assistant with only "view Master" can't download the Periodic sheet. A finalized grade correction notifies a test guardian once.

## 14. Acceptance criteria
- AC1: Exactly three grade-sheet types with the selections and content of §10.4.4.
- AC2: Access rules per §10.3.1/§10.4.4 enforced server-side (including jobs) and audited.
- AC3: Ranking per §10.4.5.
- AC4: Grade change alerts and parent notifications per §10.4.9, with no duplicates and non-blocking failures.
- AC5: The Grade Change Report works.

## 15. Dependencies on previous prompts
20 Passed.

## 16. Conditions before proceeding
None.

## 17. Documentation updates
Module docs, ADR 0017, a sponsor quick guide "Printing report cards", CHANGELOG and the register.

## 18. Final report requirements
Protocol section D, plus the access matrix test results.
