# PROMPT 30 — PWA shell, offline workflows and device console (Phase 4 exit)

## 1. Purpose
Make AfroLandTech SMS 2.0 a real PWA. Build offline support only for the functions §14.2 allows, following the §14.3 reference pattern:
- attendance
- period grade entry
- student registration
- homework drafts
- cached read-only lookups
- location capture (and the transport and learning additions later)

Also deliver the device management console (block and revoke, statistics, retention). Then pass the Phase 4 exit gate.

## 2. Architecture sections to review
§14 (all subsections: 14.1–14.7), §10.4.6 (offline grades stay Draft), §10.4.9 (offline discards are not grade changes), §18.3 (encrypted offline storage), §16.2 ("register students offline" permission), §21 (offline registration dependencies), D-41, D-42, §24 (PWA, offline).

## 3. Implementation objectives
- Installable on low-end Android.
- The offline queue is encrypted, idempotent and visible.
- Sync uses the normal authenticated, tenant-resolved APIs with the same validation.
- Grades: the server wins on conflicts. Attendance: conflicts go to review.
- Never offline: money, documents, identity and Learner IDs, finalization, report submission, admin config, plus the other §14.2 "No" rows (grade approval and review, examination result publishing, bulk SMS sending, graduation approval, transfer verification, payroll processing).
- Device block or revoke works at the next contact and clears local data.

## 4. Detailed tasks
1. **PWA shell.**
   - Web app manifest (name, icons, theme, start URL per domain).
   - Service worker (Workbox or hand-written; choose by ADR). Precache the app shell and static assets. Use network-first for data with a cache fallback only for allowed read-only lookups. Offline fallback page.
   - Update management: a prompt to refresh that **never** interrupts an in-progress offline session.
   - Network status detection.
   - Push (from Prompt 18) where supported.
2. **Secure local storage.**
   - IndexedDB with application-level encryption (WebCrypto AES-GCM). The key is derived and held per session and device, and cleared on sign-out, device revoke, and after a successful sync of personal data (§14.4.4).
   - No credentials or tokens in localStorage. The session survives offline periods per the ADR (for example a short-lived offline grace window). No secret material is ever stored in plain form.
3. **Generic sync framework.**
   - Every record has a client UUID (idempotency key) and a status: Saved locally → Pending synchronization → Synchronizing → Successfully synchronized / Synchronization failed / Requires user attention (+ Pending duplicate review / Accepted for registration).
   - A per-record status UI and a global "Sync Now" button, which is always available.
   - Background Sync is used opportunistically only.
   - Retry with backoff.
   - A sign-out warning when unsynced records exist.
   - Age warnings for old unsynced records (school-configured).
4. **Prerequisite sync (§14.3.1).** Teachers download the reference data for their assigned classes, subjects, students and periods. Offline entry is impossible for combinations that were never synced. Cached data is governed by sponsor and assignment permissions (§10.3.1). Rosters show "data as of".
5. **Offline attendance.** Uses the Prompt 19 batch API; conflicts are shown as "Requires user attention — sent for review".
6. **Offline period grades.** Uses the Prompt 20 grade sync. Offline records are Drafts. If the server value was finalized or changed, the server wins: the offline value is discarded, the discard is logged against the grade audit (not a grade change), and the teacher is notified (shown as informational).
7. **Offline student registration (§14.4).**
   - Needs the permission and a registered, non-blocked device.
   - Syncs the form definition (with custom fields), class levels, academic years, and a lightweight roster index for local duplicate warnings.
   - Captures bio-data, guardians, custom fields, intended class, a compressed photo and limited scans.
   - Local validation is identical to the online form (Liberian phone formats, etc.).
   - A provisional reference (device code + sequence) is issued as a receipt.
   - On sync, the server repeats duplicate matching. Probable matches are held for review (create new, link, reject; audited).
   - The form-definition-changed path → Requires user attention.
   - Learner IDs and Student IDs are assigned **only** on acceptance. School configuration decides whether accepted registrations go directly into Student Management or into an approval queue (§14.4.4).
   - Personal data is removed from the device after acceptance.
   - Revoked or blocked devices: refused and logged, told to clear data.
8. **Other offline additions (§14.7) available now.** Homework drafts and quiz answers in an open activity (the server marks lateness by server time), governance dashboard last-viewed aggregates cached read-only with "data as of" (wired when Prompt 34 lands), and school location capture offline → Pending (Prompt 14 API). Transport marks and learning materials are wired in Prompts 35 and 31 using this framework.
9. **Online-only enforcement.** The service worker never caches or queues POSTs to finance, subscription, documents, identity and Learner ID, promotion finalization, report submission or feature admin endpoints, nor to the other §14.2 online-only functions: grade approval, review and finalization, examination result publishing, bulk SMS and Mobile Money sending, administrative configuration, graduation approval, transfer verification and payroll processing. Add a test that enumerates the routes and asserts they are network-only.
10. **Device console (§14.6).**
    - Platform: installations and active devices (7 and 30 days) by school, county and district; distribution by device type, OS, browser and app version; activity over time; inactive detection (configurable period; uninstalls are not reliably reported).
    - Block or revoke with a mandatory reason. It takes effect at the next contact, which clears local data and refuses pending records. Blocked is reversible (an authorized administrator can unblock); Revoked is permanent and the device re-registers as a new installation (§14.6.3).
    - School admins manage their own users' devices.
    - Notifications (D-42): school admin always, with the reason category; the user at next contact unless the action is flagged as a security investigation (then only the school admin and Principal).
    - Retention (D-41): device records kept for 12 months after the last server contact or the user's departure, whichever is later, then anonymized by a scheduled job, keeping only aggregates.
    - The name lookup from the opaque user reference is audited.
11. **Phase 4 exit.** Documents verify centrally, transfers complete across tenants, portals are live, offline flows pass on the mobile profile, and holds are gated. Write `docs/evidence/PHASE_4_EXIT.md`.

## 5. Required Claude Code agents
pwa-offline-specialist (lead), security-engineer (mandatory: local encryption), laravel-backend-engineer, qa-automation-engineer, chief-architect (Phase 4 sign-off), code-reviewer.

## 6. Required skills
pwa-offline-sync, playwright-browser-testing, laravel-security, data-privacy, api-development.

## 7. Required external tools
Workbox (optional), WebCrypto, IndexedDB (via the idb library), Playwright (offline emulation, mobile profile), Lighthouse (PWA audit).

## 8. Expected files and deliverables
`resources/js/pwa/**`, `public/manifest.webmanifest`, the service worker, sync UI components, server sync endpoints (registration), the device console, the anonymization job, ADR 0019 (PWA/session/encryption), docs, and `docs/evidence/PHASE_4_EXIT.md`.

## 9. Database changes
- Tenant: `offline_registrations` (pending, held for review), `offline_registration_reviews`, `offline_discard_log`.
- Central: `device_statistics_daily`, `device_actions` (block, revoke with reason category and investigation flag).

## 10. Security requirements
- Encrypted local data.
- No secrets in localStorage.
- Online-only enforcement.
- Device revoke clears data.
- Sync uses the same auth and validation as online.
- Device data is minimised.

## 11. Tenant isolation requirements
- Local stores are keyed per tenant and user and cleared on a tenant switch.
- Sync endpoints have isolation tests.
- Device statistics are aggregates only.

## 12. Automated tests
Playwright offline E2E (mobile 360×640):
- take attendance offline → online sync → success
- conflicting online change → review item
- enter grades offline → one grade finalized online meanwhile → discard logged + notice
- register a student offline → duplicate hold → review
- sign-out warning
- revoked device refusal and data clearing
- idempotent retry creates a single record

Unit tests for encryption and decryption, and that localStorage holds no credentials. A Lighthouse PWA installability check. The online-only route test. The D-41 anonymization job. D-42 notifications.

## 13. Manual verification
On a real low-end Android phone: install the PWA, go offline (airplane mode), take attendance and register a student, reconnect and sync. Record a video or screenshots.

## 14. Acceptance criteria
- AC1: §14.1 PWA requirements met. Installable.
- AC2: Offline attendance, grades and registration exactly per §14.3–§14.5, with conflict rules.
- AC3: Never-offline list enforced.
- AC4: Device console, block and revoke, D-41/D-42 implemented.
- AC5: **Phase 4 exit** signed off.

## 15. Dependencies on previous prompts
16, 19, 20, 27, 28, 29 Passed.

## 16. Conditions before proceeding
None.

## 17. Documentation updates
PWA doc, ADR 0019, a teacher guide "Working offline", an admin guide "Managing devices", CHANGELOG, and the register (tag `phase-4`).

## 18. Final report requirements
Protocol section D, plus the real-device test notes and the Phase 4 verdict.
