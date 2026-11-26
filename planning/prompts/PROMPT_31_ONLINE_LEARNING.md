# PROMPT 31 — Lightweight Online Learning (Phase 4A)

## 1. Purpose
Deliver the default Online Learning mode (D-10): lessons and topics, learning materials and recorded lessons, assignments and submissions, basic quizzes, moderated discussions, batched progress tracking, and role dashboards. All of it reuses existing academic records, is tenant-isolated, uses file storage (never MySQL binaries) with signed URLs, quotas and malware scanning, and is designed for low bandwidth.

## 2. Architecture sections to review
§10.11 intro, §10.11.1, §10.11.3–§10.11.6, §10.11.10, §10.11.11, §10.11.13–§10.11.15, §10.4.11 (explicit import into Assessment Components), §10.8 (Homework relationship), §14.7 (offline learning), §18.7, §19.2.3 (storage shares), D-63, D-65, §12.6 (learning notifications).

## 3. Implementation objectives
- A student can complete a lesson without any live session.
- Classroom assessments never become formal grades automatically.
- No per-heartbeat database writes.
- No heavy transcoding on the app server.
- Storage quotas are enforced, with warnings at 80% and 95%.

## 4. Detailed tasks
1. **Catalog.** `online_learning` capability (separate from `live_classroom`, which depends on it; §10.11.13). Deactivation preserves records, and the pending-items provider covers scheduled items.
2. **Lessons and topics.**
   - Organised by school, academic year, class, subject, topic and authorized student group, reusing existing IDs by reference (§10.11.1, D-65).
   - Teachers create, edit, save drafts, publish, schedule availability, archive, and add objectives and descriptions.
   - Access is restricted to the assigned teacher (class-subject assignment) and enrolled students.
3. **Materials and recorded lessons.**
   - Formats: PDF, DOC/DOCX, PPT/PPTX, JPG/PNG, MP4 (other video formats only after review).
   - Validation: extension plus content-type, per-type size limits (school-configurable within platform maximums), filename sanitisation, and **malware scanning** with ClamAV behind a `MalwareScanner` interface (IR-04; ClamAV container added to dev and test, with production host service documented). Failures are quarantined.
   - Stored in FileStore with metadata (owner, permissions, checksum, lifecycle). Short-lived signed URLs after a permission check. Download permission per material. No public URLs.
   - Delivery: click-to-play, no autoplay, quality selection and resume where practical. Teachers are guided to upload compressed video. Optional server-side processing only in a separately controlled, resource-limited worker outside peak hours (off by default).
4. **Storage quotas (D-63).** Per-school quota from platform entitlements (central metadata only). Usage is shown to the school with warnings at 80% and 95%, and uploads are blocked at 100%. Learning content must be in the off-server backup set (Prompt 39 verifies).
5. **Assignments.**
   - Instructions, materials, class and subject, open and deadline dates, accepted formats.
   - Student submissions (text plus approved attachments) use idempotency keys. Late status is judged by **server time**.
   - Missing and late views; review, grade and feedback.
   - The Homework menu maps here when this module is active (§10.8).
6. **Quizzes.** Multiple-choice, true/false and short-answer; availability windows; optional time limits (server-enforced); attempt tracking; automatic marking for supported types and manual marking; results and feedback. **Import to Assessment Components only by explicit teacher action** (D-50 link; record who imported, when and what).
7. **Discussions.** Text threads per lesson, teacher moderation, content reporting. No new real-time system.
8. **Progress.** Tracks lesson opened and completed, recording progress (batched: at pause, at completion, and at most every few minutes), assignment submitted and graded, and quiz attempted and completed. "Opened" is never treated as understanding. Aggregation runs in a queue. No job per heartbeat.
9. **Dashboards (§10.11.3).** Teacher, student and school administrator widgets, with reports that reuse the platform report service.
10. **Notifications (§12.6).** New lesson published, assignment due reminders, assignment graded, all via the engine with batching.
11. **Offline (§14.7, Prompt 30 framework).**
    - Previously downloaded or cached materials (where the teacher allowed download) open offline, within a device storage budget, and are cleared on sign-out or revoke.
    - Draft assignment answers and quiz responses in an open activity are queued and submitted on reconnect (idempotent; late by server time).
12. **Retention.** School-set retention (e.g. end of year + 1). Deletion only by authorized roles, audited. Offboarding follows §9.10 (classification registry).
13. **Queues.** Notifications, reminders, progress aggregation, quiz marking, metadata processing and reports, with priorities, bounded retries and monitoring.

## 5. Required Claude Code agents
laravel-backend-engineer (lead), livewire-frontend-engineer, security-engineer (uploads, signed URLs), pwa-offline-specialist, performance-engineer, code-reviewer.

## 6. Required skills
laravel-module-development, secure-documents, laravel-security, pwa-offline-sync, blade-livewire-tailwind, performance-testing, pest-testing.

## 7. Required external tools
ClamAV (container `clamav/clamav`, pinned), Pest, Playwright, k6 (basic).

## 8. Expected files and deliverables
`app/Modules/OnlineLearning/**`, `app/Integrations/MalwareScanner/**`, compose additions (clamav), UIs, docs, and `docs/privacy/online-learning.md`.

## 9. Database changes
- Tenant: `lessons`, `lesson_topics`, `lesson_groups`, `learning_materials` (metadata), `assignments`, `assignment_submissions`, `submission_files`, `quizzes`, `quiz_questions`, `quiz_attempts`, `quiz_answers`, `discussion_threads`, `discussion_posts`, `content_reports`, `learning_progress_events` (batched), `learning_progress_summary`, `component_imports`.
- Central: `learning_storage_quotas`, `learning_storage_usage`.

## 10. Security requirements
- Signed expiring URLs.
- Upload validation, malware scanning and quarantine.
- Rate limiting and session expiry; audit logging of downloads and deletions (§10.11.12).
- Moderation.
- Server-time deadlines.
- Minors' data protections.
- No public content.

## 11. Tenant isolation requirements
A user from one school can never access another school's lessons, materials, submissions, recordings or assessments, including via file URLs (§10.11.11). Isolation tests cover all routes and signed URLs.

## 12. Automated tests
- Upload validation, with the EICAR test file quarantined.
- Signed URL expiry and wrong-tenant failure.
- Quota warnings and block.
- Submission idempotency.
- Late by server time.
- Quiz auto-marking.
- Import to components is explicit only.
- Progress batching: N heartbeats produce at most the expected writes.
- Deactivation preserves data.
- Offline cached material and draft submission (Playwright).
- Isolation.

## 13. Manual verification
A teacher publishes a lesson with a PDF and a short MP4. A student on a throttled phone profile completes it and submits an assignment.

## 14. Acceptance criteria
- AC1: The §10.11.14 Phase 4A acceptance list passes: lesson access, upload and download, recorded playback, assignment submission, progress sync, PWA and mobile behaviour, security, tenant isolation, resource consumption.
- AC2: No binaries in MySQL; signed URLs; malware scan; quotas (D-63).
- AC3: Classroom assessments reach grades only by explicit import.

## 15. Dependencies on previous prompts
17, 18, 20, 30 Passed (may run in parallel with 33).

## 16. Conditions before proceeding
None.

## 17. Documentation updates
Module doc, privacy note, teacher and student guides, CHANGELOG and the register.

## 18. Final report requirements
Protocol section D, plus resource measurements.
