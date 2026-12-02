# Prompt 12 — Independent code review (code-reviewer)

- **Scope:** `git diff main...HEAD` on `prompt/12-platform-onboarding`: 371624d (code) and d124b05 (tests). 112 files, +6,592/−28.
- **Requirements:** PLT-01, PLT-02, PLT-03, GEO-04, GEO-05, TEN-09, AUZ-05 (also the D6-5 follow-ups P06-F6/F11/F17 and P10-F1).
- **Architecture:** §8.2, §8.4, §8.5 (Figure 6), §9.2.1, §9.3, §9.9, §10.2.2, §10.4.10, §10.6.2, §15.7, §16.1, §30.3, §33.2. Decisions D-49, D-52, D-60, D5-2, D6-5, D12-1…D12-4. ADR 0017.
- **Reviewer:** code-reviewer agent. Read-only. No code was changed.
- **Tests run (Docker, test stack):** `php artisan test tests/Acceptance/Prompt12 tests/Feature/Identity/AccountActivationTest.php`. The result is in the last section.

## Verdict: REQUEST CHANGES

There are 2 blocking findings. Both are concrete failure paths in the provisioning orchestration that break the resumability AC2 claims (C12-1), or record an invitation as "sent" when it was never delivered (C12-2). The rest of the work is careful:

- The state machine is locked: every transition runs inside `lockForUpdate` on the record.
- D12-1 is enforced in the service, and the approval is re-checked inside the run.
- The registry provisioning actor is narrowly scoped.
- Support sessions re-check the owner, the end time and `support.access` on every read.
- The console never renders tenant ids or credentials.
- The changes to existing tests do not weaken any check.

## §33.2 foundation check

| Foundation | Result |
|---|---|
| Database-per-school; no school-operational data in the central DB | PASS. The onboarding profile, principal contacts, runs and support sessions are central (§8.5 "lives in the central platform database"). Settings, numbering patterns, the Student ID sequence and activations are tenant-side. |
| Learner IDs only central / codes permanent strings / 99-district limit | PASS. The school code comes from `RegistryService::registerSchool`. `StudentIdPrefix` enforces D-52. Only the sequence row is created and no ID is issued. |
| Authorization server-side (role + permission + scope + feature) | PASS. `OnboardingAuthority` covers platform domain, not suspended, permission and `platform.tenancy`. It is used in every service method, and Livewire is re-authorized per request (`AuthorizesComponent`). |
| Four domains | PASS. The matrix rows were added for every new route. |
| Billing vs school finance | N/A. The plan is assigned only by `plan_ref` and no prices are invented. |
| No binaries in MySQL | PASS. Photos go through FileStore (platform files). |
| Deactivation never deletes | PASS. List entries are toggled, not deleted. Profile history and principal history are append-only. |
| No invented values / EV gates | PASS. The SMS allocation and academic structure are `pending_hook` with the owning prompt named. The 72 h activation expiry is labelled IMPL-REC. |

## Findings

### C12-1 — BLOCKING — A provisioning run killed by the worker timeout (or a worker restart) can never be resumed

- **Where:**
  - `app/Modules/Onboarding/Provisioning/ProvisionSchoolJob.php:23-28` (`$tries = 1`, `$timeout = 85`, no `failed()`).
  - `app/Modules/Onboarding/Actions/OnboardingService.php:179` (resume only when `run->status === FAILED`).
  - `app/Modules/Onboarding/Provisioning/ProvisionSchool.php:129` (900 s lock).
- **Scenario:**
  1. One job runs all 12 steps, including the full `TenantProvisioner::provision` (create DB, user, grants, all tenant migrations, seeders). The existing `ProvisionTenantDatabase` job budgets 80 s for that part alone. It also runs the catalog sync, the checklist seeding and a synchronous SMTP send.
  2. On a slow VPS, or during a deploy that restarts the worker, the job is killed. `ProvisionSchool::fail()` never runs, so the run stays `running` and the current step stays `running`.
  3. `startProvisioning` then refuses with "Set-up is already running for this school".
  4. The record page polls every 3 s for ever (`OnboardingRecordPage::render`, `polling`).
  5. The only recovery is manual database surgery.
- **Why it matters:** The prompt (task 4, AC2) and ADR 0017 §3 claim "a run that stops resumes at the first unfinished step". The Prompt 05 job (`ProvisionTenantDatabase::failed`) handles exactly this case, and the new job does not. Even after an operator fixes the status by hand, the `onboarding:provision:{run}` lock is held for up to 900 s, so an early resume waits 30 s, then throws `LockTimeoutException` outside the `try`, and the run is stuck in `queued`.
- **Fix:**
  - Add `failed(?Throwable)` to `ProvisionSchoolJob`. It should mark the run `failed` and the running step `failed` with a sanitized message, plus a critical log line and an audit entry (reuse `ProvisionSchool::fail`).
  - Treat `LockTimeoutException` the same way.
  - Optionally let `startProvisioning` resume a `running`/`queued` run whose `updated_at` is older than the job timeout plus a margin.
  - Release the lock in `failed()` (`Cache::lock(...)->forceRelease()`).
  - Give the job its own queue or a longer timeout if 85 s is not enough (this is already noted for Prompt 39).
  - Add a test that simulates a stale `running` run and proves it can be resumed.

### C12-2 — BLOCKING — A first-administrator invitation that failed to send is recorded as "sent" on resume, and is never sent

- **Where:**
  - `app/Modules/Onboarding/Provisioning/ProvisionSchool.php` `stepFirstAdmin` (≈ l. 395-397: `$pending = AccountActivation::...->exists(); $sent = $pending || ...issue(...)`).
  - `app/Modules/Identity/Activation/AccountActivations.php:76-99` (the token row is saved before the synchronous `messenger->send`).
- **Scenario:**
  1. During provisioning the SMTP server is unreachable. `issue()` saves the hashed token (`expires_at` = now + 72 h), then `Mail::raw` throws `TransportException`. The step fails and the run fails.
  2. The operator fixes mail and chooses "Resume set-up".
  3. `stepFirstAdmin` finds the unused, unexpired activation row, so `$pending === true` and `issue()` is skipped.
  4. The step is recorded `done` with detail `invitation: sent`. The run completes and the record becomes Provisioned.
  5. No email was ever delivered, and the raw token no longer exists anywhere. The school administrator can never sign in until someone notices and runs `onboarding:reinvite`.
- **Why it matters:** This presents an undelivered invitation as complete (governance rule 4, CLAUDE.md non-negotiable 7). It also breaks the §9.9 "first administrator invited" artefact.
- **Fix:**
  - Drop the `$pending` shortcut. `issue()` already replaces earlier unused links, so calling it again on resume is idempotent in effect: one valid link that was actually sent.
  - Alternatively, store the token row only after a successful send, or mark it delivered.
  - Add a test that injects a messenger failure on the first attempt and asserts that exactly one invitation is sent after the resume.

### C12-3 — SHOULD-FIX — `stepFirstAdmin` is not atomic: a failure after the user insert leaves an administrator without a role

- **Where:** `ProvisionSchool.php` `stepFirstAdmin` (≈ l. 381-392).
- **Scenario:** The `SchoolUser` is saved, then `Role::...firstOrFail()` or `roles()->syncWithoutDetaching()` or the audit write fails (a DB error, or the worker is killed). On resume the user already exists, so the whole `if ($user === null)` block is skipped. The role is never assigned and the audit entries are never written, yet the step finishes `done`. The invited person activates, signs in, and has no permissions (and possibly no MFA requirement, because `MfaRequirement` is role-based).
- **Fix:** Wrap the user creation, the role assignment and the audit in a transaction on the `tenant` connection. Alternatively, run `syncWithoutDetaching` and assert the role outside the `if`, so that a resume repairs a partial user.

### C12-4 — SHOULD-FIX — `sanitize()` passes through the message of any `RuntimeException`, which can expose infrastructure details on the record page

- **Where:** `ProvisionSchool.php:459-466` (`$e instanceof RuntimeException && ! $e instanceof QueryException => getMessage()`).
- **Scenario:** The following are all `RuntimeException`s, and their messages are stored in `provisioning_steps.error` / `provisioning_runs.last_error` and shown verbatim in the "Set-up stopped: …" alert:
  - Symfony Mailer `TransportException`, for example `Failed to authenticate on SMTP server with username "…" using …`, or `Connection could not be established with host "smtp…:465"`.
  - A raw `PDOException` from a non-Eloquent path.
  - `LockTimeoutException`.
  - Decryption errors.
- **Why it matters:** §30.3 says users never see technical details, and the docblock itself promises "without SQL, credentials or stack details".
- **Fix:** Show the message only for `ProvisioningRefused`, `OnboardingRefused`, `TenantProvisioningFailed` (whose message is already generic) and the messages the run throws itself. For example, throw a dedicated `ProvisioningGuard` exception for the approval and permission checks instead of a plain `RuntimeException`. Everything else should get the generic "stopped unexpectedly (Class)" text.

### C12-5 — SHOULD-FIX — The factor-reset change regresses Prompt 06: the notice can now break the request, and an undeliverable link is silent

- **Where:** `app/Modules/Identity/Admin/IdentityAdministration.php:80-86`.
- **Scenario 1, SMTP down:** Before Prompt 12 the reset notice went through `SafeSend::after` (deferred, failure logged and swallowed, the reset always completes). Now, for every MFA-required account (all central users, and the D-61 school roles), `issue()` sends synchronously. If SMTP fails:
  - the factors are already deleted,
  - the sessions are already ended,
  - the reset is already audited,
  - the link row is stored but undelivered,
  - and the administrator gets a 500 error page.
- **Scenario 2, no channel:** For a school D-61 account with a phone but no email while SMS cannot deliver (SMS is pending Prompt 18), `issue()` returns `false`. The return value is ignored. The account is flagged `activation_required` with no link, gets no notice at all, and the administrator is not told. The person can never enrol again.
- **Fix:**
  - Send the activation message through the same deferred, failure-safe path (store the token, then `SafeSend`-style dispatch).
  - Return whether a link could be issued, and show the administrator a plain message ("No email or deliverable phone: the person cannot set up two-step login until a contact is added").
  - Add tests for both paths.

### C12-6 — SHOULD-FIX — Test gaps on the critical authorization and resume paths (and one misleading test title)

There is no test for any of the following:

- (a) `RegistryActor::provisioning` is refused for every registry operation other than school registration. For example, `rename`, `registerDistrict` and governance assignments must throw `AuthorizationException`. This is the claim in `RegistryActor`/`RegistryAuthority:57-67`.
- (b) A run whose starter lost `tenant.provision`, or was suspended, after starting fails closed (`ProvisionSchool::run` re-check).
- (c) A failure inside `first_admin` or `profile` followed by a resume. This would have caught C12-2 and C12-3.
- (d) `ProvisionSchool::run` refusing outside the console. The AC2 test titled "provisioning never runs in a web request, and a finished run does nothing when started again" only proves the second half. The D5-2 test in `tests/Feature/Tenancy/OperationsTest.php` covers `TenantProvisioner`, not `ProvisionSchool`.

**Fix:** Add the four tests. Either rename the AC2 test or add an assertion that `run()` throws `LogicException` when `runningInConsole()` is false (for example, by swapping the app's console flag).

### C12-7 — SHOULD-FIX — The UI tells staff "the applicant is told" while the notifier is log-only (D12-3)

- **Where:**
  - `resources/views/platform-admin/livewire/onboarding-record.blade.php:62-63`.
  - `app/Modules/Onboarding/Livewire/OnboardingRecordPage.php:65`.
  - `OnboardingService.php:381`.
- **Scenario:** D12-3 binds `OnboardingNotifier` to `LogOnboardingNotifier` until Prompt 18, so no applicant receives anything. Platform staff are nevertheless told "The applicant is told it was approved" and "Rejected. The applicant is told the outcome." They will not contact the applicant themselves.
- **Why it matters:** This presents a placeholder as complete (governance rule 4).
- **Fix:** Use wording such as "Tell the applicant yourself: automatic notices arrive with Prompt 18", or show it conditionally on the notifier binding.

### C12-8 — NIT — The activation session marker can be lost between the link and the sign-in

- **Where:** `AccountActivations::consume` (marker in the session), `SignIn::start` (`invalidate()` when the browser is bound to another school).
- **Scenario:** The person opens the link in a browser that still holds a signed-in session of another school, or signs in after the session lifetime has ended (for example, the next day). The marker is gone and the link is already used. `MfaEnrol` then says "Open your activation link first", but no link exists. For school accounts the only recovery is the operator CLI `onboarding:reinvite`. For central accounts the only recovery is another factor reset.
- **Fix:** Make the `MfaEnrol` message say "ask your administrator for a new link", and document the recovery in `docs/runbooks/onboard-a-school.md`. Consider a platform console action for re-inviting.

### C12-9 — NIT — D12-1 checks only the creator and the submitter

- **Where:** `OnboardingService::assertDecidable` (l. 339-348).
- **Scenario:** A third person who edited the draft (`update()`, which does not record an editor) can approve it. This literally satisfies D12-1 as recorded ("created or submitted").
- **Fix:** Mention this in Q-123 so that AfroLandTech confirms whether editors count as preparers.

### C12-10 — NIT — Two open support sessions are possible under a double submit

- **Where:** `SupportSessions::start` (l. 41-62).
- **Scenario:** The `open()` check and the insert are not serialized, so a double click can create two open sessions for one person and school. Both are audited, so the risk is low.
- **Fix:** Take a lock (for example, `Cache::lock("support:{staff}:{tenant}")`) or add a unique constraint on open sessions.

### C12-11 — NIT — A same-day principal change overlaps by one day

- **Where:** `ProfileChanges::applyChange` (l. 159-165).
- **Scenario:** When the current principal started today, the code sets `effective_to = today` while the new principal's `effective_from` is also today. The AC5 test travels one day ahead, so this path is not tested.

### C12-12 — NIT — The `stepAudit` commit and the step row are not atomic

- **Where:** `ProvisionSchool.php:405-420`.
- **Scenario:** The record becomes `Provisioned` inside the step. If the process dies before the step and run rows are saved, `run()` later refuses ("not in provisioning") and the run shows stuck/failed for a school that is in fact provisioned.
- **Fix:** Address this together with C12-1: treat `Provisioned` + run not finished as completed.

### C12-13 — NIT — `LogOnboardingNotifier` keeps an unbounded in-memory list in production

- **Where:** `app/Modules/Onboarding/Notifications/LogOnboardingNotifier.php:16-23`.
- **Scenario:** The `$sent` list is a test helper that lives in a production class. If the notifier is bound as a singleton, the list grows inside a long-running worker.
- **Fix:** Move the recorder to a test fake.

### C12-14 — NIT — Monitoring database sizes come from `information_schema` as the central DB user

- **Where:** `MonitoringPage::render`.
- **Scenario:** In production the central user has no grants on the `alt_tenant_*` schemas (§9.3), so the sizes will always show "—". The list is also unpaginated.
- **Fix:** Read the sizes with the provisioner or monitoring account in a job (Prompt 39), or label the column as not yet available.

### C12-15 — NIT — `RegistryActor::provisioning()` can be built by any code

- **Scenario:** The "approved record only" invariant is enforced by the caller, not by the registry.
- **Fix:** Add an Arch test that restricts its use to `ProvisionSchool`, like the existing `RegistryConsoleActorTest`.

### C12-16 — NIT — Orphan files from `attachPhoto`

- **Where:** `OnboardingService::attachPhoto`.
- **Scenario:** The file is written inside the DB transaction, so a rollback leaves an orphaned file. A replaced photo is never retired.

## Changes to existing tests (focus 6)

None of these weakens a check:

- `tests/Acceptance/Prompt08/Ac1CatalogSeededTest.php`: adds `platform.tenancy` to the released (pilot) list. This follows D9-1 ("the prompt that builds a module moves it to pilot"), and the assertion stays exact.
- `tests/Feature/Dashboard/SetupChecklistTest.php`: the check is stricter now. It asserts that exactly `school_profile` has a link, and that every other step is still `availableLater` with no URL.
- `tests/Feature/Identity/RouteProtectionTest.php`: `.activate` is added to the public identity routes. This is correct, because activation links are used before sign-in. The matrix (`tests/Authorization/matrix.php`) pins the activate routes per domain.
- `tests/Fixtures/Identity/Identities.php`: fixture schools now get real registry codes, because of the new FK `tenants.school_code → schools.code` (P10-F1). This is stronger than before.
- `tests/Arch/FeatureGatedComponentsTest.php`: public methods declared by `Livewire\*` traits (`_startUpload`, `setPage`, …) are exempted. This is acceptable because those methods do not persist anything. The exemption is by method name, though, so a component that overrides one of those names would also be exempt (nit).
- `tests/e2e/auth-mfa.spec.ts`: the school code changed to the new 8-digit fixture code. No assertion changed.

The acceptance tests AC1–AC5 assert real outcomes: row counts, statuses, audit rows in both logs, the absence of tenants and codes on refusal, the exact §9.9 artefacts, and that nothing is duplicated after a resume. I found no vacuous assertion apart from the half-tested title noted in C12-6(d).

## Placeholders / TODOs (focus 7)

- There is no TODO, FIXME or NotImplemented in the delivered paths.
- The placeholders that exist (console figures "Available after Prompt 18/30/37", `pending_hook` steps, the log-only notifier) are all labelled with their owning prompt.
- The exception is the UI wording in C12-7, which presents the log-only notifier as delivering.

## Test run

- I ran `docker compose -f compose.yaml -f compose.test.yaml run --rm -T app php artisan test tests/Acceptance/Prompt12 tests/Feature/Identity/AccountActivationTest.php`.
- **Result: 31 passed (230 assertions), 299 s.**
- The suites pass. The findings above are paths that the suites do not exercise (see C12-6).
- **Note:** this review covers the committed diff `main...HEAD` (371624d, d124b05). While the review ran, uncommitted edits appeared in the working tree (ProvisionSchool, OnboardingService, AccountActivations, IdentityAdministration, SupportSessions, tests and others). Those edits were not reviewed. Re-review them against C12-1…C12-7 once they are committed.
