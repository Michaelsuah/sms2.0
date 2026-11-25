# PROMPT 32 — Live Virtual Classroom with Jitsi Meet on a separate server (Phase 4B)

## 1. Purpose
Integrate the optional live classroom mode using Jitsi Meet, the confirmed starting engine (D-53). It is self-hosted **on a separate server only** (D-54) and sits behind a replaceable `LiveMediaProvider` boundary. Laravel controls scheduling, authorization, short-lived JWT access, attendance from webhooks, moderation settings and reports. Run and measure the required pilot; production use stays gated until the pilot results are approved (EV-14). Recording stays disabled in production until the legal and consent prerequisites are met (D-55).

## 2. Architecture sections to review
§10.11.2, §10.11.7–§10.11.9, §10.11.10, §10.11.12, §10.11.14, §10.11.15, §9.6, §19.2.2, §19.2.5, §25.1, §26.0 (D-53, D-54, D-55), §26.2 (Jitsi pilot), §18.7, §27 Phase 4B, §33.7 (D-54 note).

## 3. Implementation objectives
- No permanent, unrestricted room URLs exist.
- Media never flows through Laravel, PHP workers or MySQL, and never runs on the main VPS.
- Sessions are audio-first, with cameras optional and off by default.
- A concurrency cap is set from load tests, and new sessions above it are refused.
- Pilot measurements are recorded before any production decision.

## 4. Detailed tasks
1. **Boundary.**
   - `LiveMediaProvider` interface: `createRoom(session)`, `issueToken(user, session, role)`, `endRoom(session)`, `handleWebhook(payload)`.
   - `JitsiMeetProvider` (JWT, unguessable room names) and `FakeLiveMediaProvider` for tests.
   - The configuration holds only references; secrets live outside the repository.
2. **Session workflow (§10.11.8).**
   - A teacher schedules a session for a class and subject.
   - Laravel validates the school, teacher assignment, class, subject, feature activation (`live_classroom` depends on `online_learning`) and permissions, then creates the session record (tenant DB) and asks the provider to prepare a room.
   - Tokens: short-lived (valid from 15 minutes before the start to the scheduled end), role-specific (teacher = moderator; student = participant with camera and screen share off unless allowed).
   - Each participant is re-validated at entry: enrolled in the class, active account, same school.
   - Joins, leaves and durations arrive via webhooks (signed and replay-protected) and are stored as attendance and session events.
   - When the teacher ends the class, Laravel ends the room and closes the record.
   - Students can never create rooms or join another school's sessions.
3. **Audio-first configuration.** Document the Jitsi config to be applied on the media server: cameras off by default, low default resolution, adaptive quality, lobby or moderator controls, chat moderation, and recordings disabled (Jibri not installed until approved).
4. **Media server deployment (separate server) — `infra/media-server/`.**
   - A runbook for installing Jitsi Meet on a **separate** VPS sized from pilot measurements: re-verify the current licence and deployment requirements, configure JWT authentication with Laravel's issuer and audience, TLS, firewall (UDP 10000 + 443), monitoring of CPU, RAM, network and response time, and a hard concurrency cap enforced in Laravel (refuse new sessions above the cap) and, where supported, in Jitsi.
   - **Never** add Jitsi services to this repository's compose files or to the main VPS (the hook denies it).
   - Running the runbook against a real server needs an authorization record (EV-20/EV-21) and AfroLandTech's budget approval for the separate server (D-54).
5. **Pilot (EV-14).**
   - With authorization, run a pilot on the separate server with real or simulated classes.
   - Measure: concurrency (rooms and participants), bandwidth per participant under Liberian network conditions (throttled profiles at minimum), CPU, RAM and network on the media server, Laravel response time during sessions (token issuing and webhooks versus the no-session baseline), recording behaviour (if tested in non-production with consenting adults only), and operating cost.
   - Combined load test (§10.11.14): normal SMS activity plus students opening PDFs, watching recordings, submitting assignments and joining several live classes. Verify the main application stays available and responsive (monitor CPU, RAM, disk, DB latency, queue delay and response time).
   - Record results in `docs/performance/live-classroom-pilot.md` and set the initial concurrency cap and scale triggers from them (§10.11.9 table).
6. **Production gate.** Feature release status stays `pilot` until AfroLandTech records approval of the pilot results in `docs/decisions/external-inputs/EV-14.md`. Until then, only Online Learning (4A) is available to schools.
7. **Recording policy (§10.11.12, D-55).**
   - The school enables recording only after recording its policy and consent approach.
   - The session's teacher records with an on-screen notice.
   - Viewing: students and teachers of that class.
   - Downloads: teachers and admins if allowed.
   - Never public. Sharing outside the class needs admin approval.
   - Deletion: admin or teacher, audited; automatic deletion at the end of retention.
   - **In production, recording is technically disabled until the EV-03 record exists.** Recordings, when enabled, are stored in FileStore (later object storage), never on the main VPS disk beyond its quota.
8. **Session reports.** Attendance, durations and participation, reusing the platform report service.
9. **Notifications.** Live session scheduled, starting soon and cancelled.
10. **Scale triggers.** Wire the §10.11.9 thresholds into monitoring (Prompt 39 dashboards): Laravel median response during sessions more than 50% above the no-session baseline; media CPU or bandwidth above 70% sustained; recurring refusals.

## 5. Required Claude Code agents
integrations-notification-engineer (lead), infrastructure-dr-engineer (separate server runbook, pilot), security-engineer (tokens and webhooks), performance-engineer (pilot measurements), code-reviewer, chief-architect.

## 6. Required skills
api-development, laravel-security, production-deployment (runbook), performance-testing, monitoring-observability, data-privacy.

## 7. Required external tools
Jitsi Meet (separate server only), a JWT library, k6 and browser-based load tools for the pilot, monitoring.

## 8. Expected files and deliverables
`app/Modules/LiveClassroom/**`, `app/Integrations/LiveMedia/**`, webhook endpoint, `infra/media-server/**` (runbook and config templates), `docs/performance/live-classroom-pilot.md`, ADR 0020, docs.

## 9. Database changes
- Tenant: `live_sessions`, `live_session_participants`, `live_session_events`, `live_session_attendance`, `recordings` (metadata), `recording_policies`.
- Central: `live_media_services` (config refs, health), `live_concurrency_caps`.

## 10. Security requirements
- Short-lived role-scoped JWTs.
- Unguessable rooms.
- Entry re-validation.
- Signed webhooks.
- No media through PHP.
- Recordings off by default and never public.
- Production recording gated (EV-03).
- Audit of session creation, joins, recordings, downloads and deletions.

## 11. Tenant isolation requirements
Room names and tokens are bound to tenant and session. Tests: a user from school B can't obtain a token or join a session of school A; webhooks for A can't write into B.

## 12. Automated tests
- Token claims and expiry.
- Role rights.
- Entry re-validation refuses unenrolled and cross-tenant users.
- Webhook signature and replay protection, with attendance recorded.
- Concurrency cap refuses new sessions.
- Feature dependency on Online Learning.
- Recording disabled in production config.
- No Jitsi service in compose (static test).
- Isolation.

## 13. Manual verification
In the pilot, a teacher runs an audio-first class with students on throttled phones. Measurements are recorded.

## 14. Acceptance criteria
- AC1: Laravel control plane, tokens, workflow and attendance per §10.11.8 (tested against the Fake and, in the pilot, against Jitsi).
- AC2: The separate media server runbook is complete; nothing media-related runs on the main VPS (D-54).
- AC3: Pilot measurements recorded, cap and triggers set. Production stays gated until EV-14 is approved.
- AC4: The recording policy is implemented, and production recording stays disabled until EV-03.

## 15. Dependencies on previous prompts
31 Passed.

## 16. Conditions before proceeding
The pilot needs a separate server, its budget and an authorization record. Without them, AC1 and AC2 can pass with the Fake provider, and the prompt is recorded as `Passed with recorded deferrals` (EV-14).

## 17. Documentation updates
Module doc, ADR 0020, media server runbook, pilot report, teacher guide "Running a live class", CHANGELOG and the register.

## 18. Final report requirements
Protocol section D, plus the pilot metrics table or the deferral record.
