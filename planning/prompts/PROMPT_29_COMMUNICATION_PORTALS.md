# PROMPT 29 — Communication modules, internal memos and portals

## 1. Purpose
Complete the communication set and the self-service portals:
- Notice Board, Internal Chat, email, the notification inbox, and the full SMS sending UI on top of the Notification Engine
- formal Internal Memos (§10.7.1)
- Teacher, Student and Parent Portals with the Homework register, each showing only the user's own scope

## 2. Architecture sections to review
§10.7, §10.7.1 (complete), §10.8 (complete, including the Version 1.3 note), §12.3 (SMS capabilities UI), §10.4.9 (parent grade-change notices in the portal), §10.6.3 (hold status in portals), §13.7 and §13.9 (parent sees their own child's subscription charge), §11.8 (payslips in the Teacher Portal), §15.3 (notice board reused on the website), §16.2, §17 (memo, homework and parent reports).

## 3. Implementation objectives
- Formal, immutable memos with per-recipient delivery, read and acknowledgement tracking.
- Informal chat with staff-parent chat only where enabled.
- Portals that are fast on phones and show exactly the user's own data.

## 4. Detailed tasks
1. **Notice Board.**
   - Posts are school-wide, per class, or per audience, with publish and expiry dates and attachments.
   - Optional flag to publish to the school website News/Announcements (Prompt 33 consumes it; §15.3 avoids duplicate entry).
2. **Internal Chat.**
   - Direct and group messages between staff. Staff-parent messaging only where the school enables it (§10.7: "Parents (limited)").
   - Text and small attachments within limits.
   - No real-time infrastructure beyond Livewire polling or simple long-poll unless justified (§10.11.6 principle). Record the choice in an ADR.
   - Moderation and reporting of messages.
3. **Email and inbox.** The in-app notification inbox (from Prompt 18) gets read and unread states and filters. School email sending is used as a supplementary channel through the engine.
4. **SMS UI.** Compose for individual, bulk, class, grade, parents, teachers, staff and school-wide, plus scheduled and emergency sends. The UI shows a template picker, a segment and cost preview, the remaining balance, the recipient count and a confirmation (SweetAlert2). History and delivery status views. Permission-scoped.
5. **Internal Memos (§10.7.1).**
   - Reference number from a school pattern (e.g. `MEMO/PRIN/2026/014`), unique and never reused.
   - Fields: date; From (with "on behalf of the Principal" permission); To and CC (users, roles, departments, saved groups); subject and formatted body printable on letterhead (template engine from Prompt 27); attachments (tenant-scoped); classification Normal or Confidential (confidential = sender, recipients and explicit forwards only); acknowledgement required with an optional deadline.
   - Workflow: Draft → Approval (if required) → Issued → Delivered → Read → Acknowledged. Forward (with a note; the original is unchanged). Withdraw before acknowledgement (original retained, audited). Closed/Archived.
   - **Issued memos are immutable**: a correction is a new memo referencing the original.
   - Tracking dashboard of outstanding acknowledgements.
   - Notifications: in-app always, email and push if enabled, SMS only if the school opts in. Reminders before deadlines.
   - Register search by reference, date, sender, recipient and subject, respecting classification.
   - Permissions: who may issue, who may address all staff, and who may issue on behalf.
6. **Homework register (§10.8).** For schools without Online Learning: assignments with due dates, a submission tracking checklist and optional marks. When Online Learning is active, the Homework menu points to Online Learning assignments (Prompt 31).
7. **Teacher Portal.** My classes and subjects, today's registers, grade entry tasks, homework, memos and acknowledgements, and own payslips where Payroll is enabled.
8. **Student Portal.** Timetable, finalized results and released report cards (subject to holds), homework, attendance, notices, Online Learning items when activated, and the student's own AfroLandTech subscription status where activated (§10.8 Version 1.3 note; a student may pay their own charge, §13.7 A).
9. **Parent Portal.**
   - Linked children only: academic standing (finalized results, released report cards), attendance, notices, finalized grade change notices, document hold status ("on hold — contact …"), school fee balance and statement (Prompt 23 API), and the AfroLandTech subscription charge for **own child only**, with payment initiation (Prompt 26 API).
   - Optional staff-parent chat.
   - Accounts: guardians invited by phone or email. Phone + OTP or password login under the Prompt 06 rules.
10. **PWA readiness.** Portal pages are light; push subscription enrolment is reused by Prompt 30.

## 5. Required Claude Code agents
livewire-frontend-engineer (lead), integrations-notification-engineer, laravel-backend-engineer, ux-accessibility-designer, security-engineer, code-reviewer.

## 6. Required skills
blade-livewire-tailwind, notifications-sms, ux-accessibility, auth-mfa-authorization, data-privacy, pest-testing, playwright-browser-testing.

## 7. Required external tools
Pest, Playwright (mobile), axe-core.

## 8. Expected files and deliverables
`app/Modules/NoticeBoard/**`, `app/Modules/Chat/**`, `app/Modules/Memos/**`, `app/Modules/Homework/**`, `app/Modules/Portals/{Teacher,Student,Parent}/**`, the SMS compose UI, memo templates, docs, and user guides.

## 9. Database changes
Tenant: `notices`, `notice_audiences`, `chat_threads`, `chat_participants`, `chat_messages`, `chat_reports`, `memos`, `memo_recipients` (status per recipient), `memo_forwards`, `memo_counters`, `memo_attachments`, `saved_staff_groups`, `homework`, `homework_submissions_register`, `guardian_portal_accounts` (if separate).

## 10. Security requirements
- Memo confidentiality enforced server-side.
- Issued memos are immutable.
- Portals show strictly linked or own data.
- Financial category never shown.
- Holds respected.
- Chat moderation and rate limits.
- Attachments go through upload validation.

## 11. Tenant isolation requirements
Isolation tests for all routes, attachments and notification jobs. A parent linked in A sees nothing in B.

## 12. Automated tests
- Memo numbering and immutability; the confidential visibility matrix; forward and withdraw rules; acknowledgement tracking and reminders.
- SMS UI blocks insufficient credit and shows the correct segment counts.
- Portal scope tests: parent sees only linked children; student sees only self; payslip own only; subscription charge own child only.
- Holds shown and blocking downloads.
- Notice publishing to the website flag.
- Playwright mobile journeys for parent, student and teacher, with axe.
- Isolation.

## 13. Manual verification
A Principal issues a confidential memo requiring acknowledgement to all teachers. A teacher acknowledges on a phone. A parent views the child's results and fee balance.

## 14. Acceptance criteria
- AC1: The §10.7 modules work through the Notification Engine.
- AC2: Memos exactly per §10.7.1.
- AC3: Portals per §10.8 with strict scope, holds and subscription visibility rules.
- AC4: Mobile usability and accessibility pass.

## 15. Dependencies on previous prompts
18, 21, 23, 26, 27, 28 Passed (25 for payslips).

## 16. Conditions before proceeding
None.

## 17. Documentation updates
Module docs, parent, student and teacher quick guides, CHANGELOG and the register.

## 18. Final report requirements
Protocol section D.
