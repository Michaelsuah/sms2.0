# Prompt 15 security and privacy review (school configuration, academic years, versioned and lockable structure, levels and curriculum)

- Reviewer: security-engineer (independent review, governance rule 9)
- Branch: `prompt/15-academic-structure`, `git diff main...HEAD` (commits `17f8960`, `0f4e714`, `bbd4d85`). Reviewed 8 December 2026.
- Method: **static review only**. As instructed, I did not run Pest, `make test`, `make e2e`, `make scan` or any test-stack command, because another full run was using the shared `sms20-test` stack. No scanner results are claimed in this review. A grep of the diff for credential-shaped literals found nothing.
- Requirements in scope: ACS-01 to ACS-07, PLT-04, AUZ-05, AUZ-06 (D-60 row 10), TEN-03, TEN-06
- Architecture sections: §8.3, §9.11 and §9.11.1–§9.11.7, §10.3, §10.3.2, §15.1, §16.2, §18.2, §18.5, §22, §30.5; D-60, D-61; Q-027, Q-078, Q-102; ADR 0020

## Verdict

**Acceptable for Prompt 15 completion, with two medium findings to fix or decide.** No critical or high finding.

The following are sound:
- the tenant boundary;
- the server-side authorization of every service and Livewire action;
- the D-60 correction mechanics (requester never approves, payload binding, single use, re-check under row lock);
- the logo upload controls;
- the E2E seeder guard.

The two medium findings:
- **S15-1.** A correction can become permanently stuck. If applying an approved correction fails, the structure can never be corrected again without database intervention.
- **S15-2.** One administrator can defeat the D-60 maker-checker. They invite a second account they control and give it the approver role. Fixing this needs an AfroLandTech decision, because it affects every D-60 operation that later prompts wire, not only corrections.

## What was verified (no finding)

**Tenant isolation (TEN-03, TEN-06)**
- Every new table is a tenant migration. `AcademicCalendarIsolationTest` asserts that the central connection does not have them.
- Every model lookup (`findOrFail`/`find` in `YearsPage`, `LevelsPage`, `StructurePage`, `CorrectionsPage`, `UsersPage::staff()`, `RolesPage`) runs on the resolved school's connection. An id from school A is "not found" in school B. This is tested for the structure page (Livewire and HTTP) and for the corrections page with a twin user id.
- `AcademicAuthority::allows` and `SchoolConfigAuthority::allows` require `schoolTenantId() === TenantContext::tenantId()`. An administrator of A is refused while B is resolved, and nothing is written (tested).
- `RoleManager::requireSameDomain` refuses a school account of another school.
- `FileStore::temporaryUrl` asserts the tenant. `DownloadFileController` checks the signed scope against the current tenant and the file's own tenant.
- The `StructureReferences` registry and `StructureLock::recordReference` only read and lock within the resolved school. A reference in A never locks a structure in B (tested).

**Authorization (§16, `.claude/rules/20-authorization.md`)**
- Routes:
  - Both route files use the full school chain: `authz.domain → auth → tenant → identity.session → identity.device → identity.mfa`.
  - Levels, years and structure add `authz.permission:school,academic.structure_manage`.
  - Settings, users, roles and audit add `config.manage`, `users.manage`, `roles.manage` and `audit.view` respectively. These map to the right features in `PermissionCatalog` (`school_configuration`, `users_roles`, `foundation.audit`).
- `school.academic.corrections` has no route permission, by design. `CorrectionsPage::authorizeComponent()` requires `allowsAny` (manage OR approve). It is enforced on mount and on every hydrate (`AuthorizesComponent`), so a plain school user gets 403. Matrix row: `'school' => 403`.
- Every academic page and every config page re-checks permission and feature on every Livewire request (`AuthorizesComponent` + `FeatureGatedComponent`). Every write goes through `attempt()`, which calls `requireWritable()`.
- Every service method calls `AcademicAuthority::require` or `SchoolConfigAuthority::require` with `FeatureAction::Write`, which checks:
  - staff account;
  - School guard;
  - not suspended;
  - resolved school;
  - permission;
  - feature.
- `tests/Authorization/matrix.php` has a row for each of the 8 new routes. The structure route gets a well-formed unknown ULID, so the permitted role gets 404, the others 403 or 302.
- Recent-password confirmation (Q-078, `RequiresRecentConfirmation`) is applied before the work on:
  - correction approve and reject;
  - invite, assign role, remove role, suspend and reinstate;
  - create role, grant and revoke.

  `url.intended` comes from `url()->previous()` (Referer), but `GuardComponent::redirectToIntendedPath` keeps only a path under the guard prefix, so there is no open redirect.

**D-60 structure correction (§9.11.5, §18.5)**
- Request:
  - needs `academic.structure_manage`;
  - needs a reason of at least 10 characters;
  - is refused when the structure is not locked or its year is not closed;
  - is validated by `StructureWriter::plan` at once;
  - is opened in `ApprovalService` bound to `envelopeHash(operation, 'academic_structure', structure id, {base_version, after})`.
- Approve or reject:
  - needs `academic.structure_correction_approve` plus the feature (module), and the approver permission at decision time (framework);
  - needs a decision reason of at least 5 characters.
- Self-approval: `ApprovalService::decide` refuses the requester before any transaction. The refusal audit and the `security.self_approval_attempt` alert therefore persist (tested in `CorrectionsTest` and `Ac2VersioningLockingCorrectionTest`). The screen also hides the buttons for the requester, but that is not the control.
- Approval and application:
  - the payload is recomputed from the stored `after_config` on approve and on consume, so a changed row does not match the hash;
  - application runs under `lockForUpdate` on the structure, re-checks `base_version`, consumes the approval once, re-plans, bumps the version and writes both audit entries.
- The JSON before and after (`before_config`, `after_config`), requester, approver, times and both reasons are kept on the correction row and in the school audit log.
- `plan()` accepts only node and exam ids that belong to **this** structure, at the same parent and depth. A client-sent id from another structure is refused ("not part of this structure"). A removal of a part that records use is refused through `StructureReferences::usedBy`.
- Withdraw is limited to the requester by `ApprovalService::cancel`.
- `StructureReferences` cannot be used from user input to lock or unlock:
  - registration happens only in service-provider code;
  - `recordReference` only ever sets `locked_at`, and only when the year is Active, under a row lock;
  - nothing clears `locked_at`;
  - `assertEditable` reads the stored state and refuses Closed years as well.

**Structure builder input**
- `StructurePage::$structureId` is `#[Locked]`.
- Tree paths pass `dataPath()`, which accepts only `^\d{1,3}(\.\d{1,3}){0,3}$`, otherwise 422.
- `StructureDefinition::fromArray` limits the input:
  - depth 1–4, at most 24 siblings and 300 nodes;
  - labels of 1–40 characters (levels) and 1–60 characters (nodes);
  - dates are checked against the year, the parent and the sibling order.
- `linkLevels` accepts only level ids that exist and are not retired.

**School configuration**
- Branding:
  - colours must match `^#[0-9a-fA-F]{6}$`, checked on the server and again in the preview `style` attribute;
  - the primary colour must have 4.5:1 contrast;
  - the display name is whitespace-collapsed (no header injection) and at most 80 characters.
- Terminology: a fixed key list, 1–30 characters, `<>{}` refused. Output everywhere is `{{ }}` (escaped). The new views contain no `{!! !!}`.
- Timezone: must be in `DateTimeZone::listIdentifiers()`. Currency: must be in the stored supported list.
- Logo:
  - Livewire `mimes:png,jpg,jpeg,webp|max:512`;
  - then `getimagesizefromstring` must agree with the declared extension;
  - at most 512 KB, 16–2000 px, no SVG;
  - stored through `FileStore`, never in MySQL.

  It is served only through a signed, user-bound, tenant-bound link with `Content-Disposition: attachment`, `nosniff` and `CSP: sandbox; default-src 'none'`. That neutralises the polyglot and HTML-sniffing risk on the download path (but see S15-4).
- Staff invitation:
  - the duplicate email and phone messages reveal existence only within the administrator's own school, which they can already list on the same page;
  - the password is `Str::password(40)` that nobody knows, with `activation_required`;
  - the single-use invitation link is issued after commit;
  - roles go through `RoleManager`, so `roles.manage`, the self-assignment ban and auditing all apply.
- Custom roles start empty. `RoleManager::isSelfGrantRestricted` blocks adding a segregated permission or a D-60 approver permission (including `academic.structure_correction_approve`) to a role the actor holds (tested).
- Suspend and reinstate: `IdentityAdministration::mayAdminister` refuses self-suspension and requires `identity.administer` plus an equal or higher admin level. The target is limited to staff of this school.
- Audit log:
  - read-only;
  - the area filter is whitelisted, dates must match the date pattern, and the person filter is `addcslashes`-escaped in `LIKE`;
  - values are shown through `Arr::dot` and escaped, never raw JSON;
  - support access (`support.*`) is its own filter, as AUZ-05 requires;
  - D-46 legal-hold platform events are in the central log, so they cannot appear here (consistent with S13).
- Mass assignment: models use `$guarded = ['id']`, but every write builds an explicit array. No `request()->all()` and no Livewire property bag is passed to `create`/`fill`.

**E2E seeder**
- `E2eIdentitySeeder::run` throws when `! app()->environment('testing')` (line 54). This happens before any write, including the new `pilot()` grant (line 115).
- `pilot()` writes overrides with a random `approved_by`, but it is reachable only in the throw-away test stack (`Makefile` lines 147 and 155).

## Findings

### S15-1 (MEDIUM, should-fix): a correction whose application fails stays "pending" forever and blocks every later correction of that structure

**Location:** `app/Modules/AcademicCalendar/Actions/StructureCorrections.php`:
- `approve()`: the decision is committed at `:111`, then applied in a separate transaction at `:117–133`;
- `reject()` at `:144–146`;
- `cancel()` at `:157`;
- `sync()` at `:163–175`;
- `request()` at `:65–67`.

`approve()` first commits the approval decision through `ApprovalService::approve` in its own transaction. The approval is now `Approved` and unconsumed. The change is then applied in a second transaction. If that second transaction throws, the approval stays `Approved` and the correction stays `Pending`. It can throw because:
- a grade or attendance record referencing a part being removed is inserted between `plan()` at `:108` and `correct()` (`usedBy` → `AcademicRefused`);
- the version re-check fails;
- a deadlock or any database error occurs.

From then on:
- `approve()` and `reject()` fail in the framework ("This request is no longer pending").
- `cancel()` fails ("Only a pending request can be cancelled").
- `sync()` marks the correction expired only when the approval is `Pending`/`Expired`. An `Approved`-but-unexecuted approval is never expired.
- `request()` refuses every new correction of that structure, because "A correction of this structure is already waiting".

The locked structure can then never be corrected through the D-60 path, which is the only path. The only way out is direct database editing, itself an unaudited change to an academic record. There is no bypass of the maker-checker; this is an integrity and availability defect in a critical workflow.

`reject()` has the same problem on a smaller scale: the framework rejection commits before the correction row is updated (`:144–146`, no shared transaction).

**Fix:**
- Have `sync()` close the dead state. When the approval is `Approved`, `executed_at IS NULL` and `decided_at + alt.authorization.approval_execute_within_hours` is past, mark the correction `Expired` (or a new `Failed` status) and audit it.
- Better, also catch a failure of the apply transaction in `approve()`. Mark the correction `failed`, with the error in plain language and an audit entry, so the requester can request it again at once.
- Put `approvals->reject` and the correction update in one tenant transaction. The framework's own transaction becomes a savepoint, and a rejection has no refusal audit that must survive.
- Tests:
  - the apply step fails after the decision (simulate a referencing record created after `plan`), and a new request is then possible;
  - an approved-but-unexecuted approval past the window frees the structure.

### S15-2 (MEDIUM, AfroLandTech decision): one administrator can defeat D-60 by inviting a second account they control and giving it the approver role

**Location:**
- `app/Modules/SchoolConfig/Users/StaffAccounts.php:39–84` (`invite`, roles assigned at `:76`);
- `app/Modules/Authorization/Access/RoleManager.php` (`assignRole` does not consider the role's permissions);
- `app/Modules/SchoolConfig/Livewire/UsersPage.php:65` and `:78` (invite, assign role).

**Scenario:**
1. A School Administrator holds `users.manage` and `roles.manage`. The School Administrator template also holds `academic.structure_manage`.
2. They invite "a new deputy" with an email address they control.
3. They give the new account the Principal role, which holds `academic.structure_correction_approve`, or a custom role with that permission. `RoleManager` blocks the permission only on a role **the actor** holds, and blocks only self-assignment.
4. They activate the account, enrol MFA on a second device, request a correction and approve it from the second account.

Every individual step is legitimate and audited, but D-60 ("the preparer can never be the approver") is defeated by one person in minutes. No alert is raised: `assignRole` raises no security event, and only `grantPermission` alerts, and only for segregated permissions.

Prompt 15 is the first school-side screen that creates staff accounts, so this path is new. The same pattern applies to every later D-60 operation in the school domain: restricted fund transfers, school payments and academic document issuance.

**Fix (recommended, needs AfroLandTech confirmation because it touches D-60):**
- **Detective control (do now):**
  - Raise a `SecurityAlerts` event when a role carrying any D-60 approver permission or segregated permission is assigned to an account. `assignRole` should check `isSelfGrantRestricted` over the role's permissions.
  - Notify the school's other administrators.
  - Show "account created by" and "role given by" next to the approver on the corrections page.
- **Preventive control (in `ApprovalService::decide`, so every D-60 operation gets it):** refuse an approver when the role giving them the approver permission was granted by the requester (`role_user.granted_by = requester_id`), or when the requester created the approver's account within the last N days. Audit and alert it exactly like self-approval.
- **Alternatively:** make giving a D-60 approver role to anyone a maker-checker action itself. This is heavier; record it as Q-.
- Tests: an approver whose approver role was granted by the requester is refused; assigning an approver role raises the alert.

**Decision needed:** whether the preventive rule above is acceptable as the D-60 reading, and the value of N. Record a Q- entry. Never decide this silently.

### S15-3 (LOW, should-fix): a school can lock itself out of role and account administration

**Location:**
- `RoleManager::removeRole` (`:145`): no self check and no last-holder check;
- `RoleManager::revokePermission` (`:109`);
- `UsersPage::removeRole`/`suspend` (`:94`, `:109`);
- `IdentityAdministration::mayAdminister` (peer admins: `>=`).

**Scenarios:**
- The only School Administrator removes their own School Administrator role.
- They revoke `roles.manage` or `identity.administer` from the only role holding it.
- Two peer administrators suspend each other at the same time; both succeed.

The school is then left with nobody who can manage roles or accounts, and recovery needs AfroLandTech support (a platform action on school data). A malicious administrator can also suspend every other administrator. That is audited, but no alert is raised.

**Fix:**
- Refuse an action that would leave the school with no active staff account holding `roles.manage` and `identity.administer`. Check this under a lock on the affected rows.
- Raise a security alert, and notify the other administrators, when an account holding `identity.administer` or `roles.manage` is suspended or loses its role.
- Add tests.

### S15-4 (LOW): the logo is stored exactly as uploaded: metadata kept, never re-encoded, old logos never retired

**Location:**
- `app/Modules/SchoolConfig/Settings/SchoolConfiguration.php:100–113`;
- `app/Modules/SchoolConfig/Livewire/SettingsPage.php:95`.

The details:
- `getimagesizefromstring` reads only the header. The stored bytes can carry the following, and the bytes are stored unchanged:
  - EXIF (including GPS position and camera serial);
  - XMP or comments;
  - an appended payload (a PNG/HTML or PNG/ZIP polyglot).

  The download path is safe today (attachment, `nosniff`, sandbox CSP). But the logo will be embedded in report cards and certificates (Prompt 27) and may appear on public pages. There, a PDF or image library decodes it, and metadata leaks into documents handed to families.
- Every new logo creates a new file, and the previous `logo_file_id` file is never moved through the `FileLifecycle`. Old logos stay indefinitely.
- Each render of the settings page issues a signed link and, on display, records a `file.downloaded` sensitive read. This is audit noise, not a leak.

**Fix:**
- Decode and re-encode the image with GD or Imagick to the same type. That strips metadata and trailing data, and caps the decoded pixels (already ≤ 2000²). Store only the re-encoded bytes.
- Retire the previous logo file through `FileStore` when a new one is saved.
- Optionally, give branding images a non-sensitive read class.
- Add a test: an upload with EXIF or a trailing payload is stored without it.

### S15-5 (LOW): `request()` is not atomic and its duplicate check is not locked

**Location:** `StructureCorrections.php:55–91`.

The details:
- The approval request is opened (`:78`) before the tenant transaction that creates the correction row. If the transaction fails, a `Pending` approval with no correction is left behind until its TTL ends. One way it can fail is a duplicate `reference` from two concurrent requests, because `nextReference()` uses `lockForUpdate` on a `LIKE` range that may not serialise an empty year.
- The "already waiting" check (`:65–67`) is outside any lock. Two concurrent requests can both create pending corrections. The second is then refused at approval (version mismatch), so this is harmless to integrity but confusing.

**Fix:**
- Open the approval and create the correction in one tenant transaction. `approval_requests` is a tenant table, so the framework transaction nests.
- Take `lockForUpdate` on the structure row before the pending check.
- Catch a duplicate-reference error and retry once.

### S15-6 (LOW): no server-side cap on curriculum subjects, and no throttling of invitations

**Location:**
- `app/Modules/AcademicCalendar/Actions/Curricula.php:148` (`subjects()`): the 60-row limit exists only in `LevelsPage::addSubjectRow`;
- `StaffAccounts::invite`.

The details:
- The `subjects` Livewire property can be set directly by the client to thousands of rows. The service validates and inserts them all within the request. Livewire's payload limit is the only bound.
- Invitations have no rate limit. A compromised or malicious administrator account can make the platform send invitation emails to arbitrary addresses, which harms the platform's sender reputation (deliverability for every school).

**Fix:**
- Refuse more than 60 subjects in `Curricula::subjects()` before the loop.
- Add a per-user and per-school `RateLimiter` on `invite`, for example 30 per hour per school. The number is an IMPL-REC; record it in ADR 0020.

### S15-7 (LOW): the `StructureReferences` registry can be weakened by code, and `usedBy` honours global scopes

**Location:** `app/Modules/AcademicCalendar/Api/StructureReferences.php:24–30` and `:48`.

The details:
- `register()` silently replaces an existing record type. A second module registering `attendance_record` with another model would remove the first source from `usedBy()`. A correction could then delete a part that records still use. This is code-only, with no user path, but it is a footgun for Prompts 19 and 20.
- `usedBy()` uses `$model::query()`. If a reference model uses `SoftDeletes` or another global scope, hidden rows are not counted.

**Fix:**
- Throw on a duplicate record type.
- Use `withoutGlobalScopes()` in `usedBy()`.
- Require reference foreign keys with `restrictOnDelete` in the Prompts 19 and 20 migrations, as the database-level backstop.
- Add a unit test for the duplicate case.

### S15-8 (INFO): the component `mount()` lookup runs before the trait authorization

**Location:** `StructurePage::mount` (`:61`).

Livewire calls the component's `mount()` before the trait hook `mountAuthorizesComponent`. The structure is therefore looked up (404) before the permission check (403). Over HTTP the route's `authz.permission` middleware runs first, so there is no impact. Livewire components are mounted only through the route. For consistency with `ConsoleScreen::authorizeBeforeLookup()` (Prompt 13), call `$this->enforceComponentAuthorization()` at the start of `mount()`, or authorize in `boot`.

### S15-9 (INFO, privacy): what the school audit log will show as later modules write to it

**Location:** `AuditLogPage`.

`audit.view` is held by the School Administrator and the Principal. Today the log has no student data. When later prompts audit sensitive reads into the school log (welfare, discipline, clinic, §18.1), check the following before those prompts merge:
- the entries carry subject ids and an action only, never health or welfare details in `before`/`after`/`reason`;
- `audit.view` holders are meant to see who opened which learner's welfare record.

Viewing the audit log is not itself audited. That is acceptable for this content; reconsider it when sensitive-read entries arrive.

### S15-10 (INFO): missing tests

Add tests for the following:
- S15-1: an apply failure after the decision, and an approved-but-unexecuted approval past the window.
- S15-2: the approver-granted-by-requester refusal and the alert, once decided.
- S15-3: last-administrator protection.
- S15-4: a logo with EXIF or a trailing payload is stored clean.
- Isolation (A vs B):
  - the logo signed URL of A is refused while B is resolved;
  - `RolesPage` and `SettingsPage` Livewire actions in B with A's ids or keys;
  - `CorrectionsPage::withdraw`/`reject` from B with A's correction id (only `approve` is covered).

## Closure tracking

| ID | Severity | Owner | Status |
|---|---|---|---|
| S15-1 | Medium | backend-engineer | Open |
| S15-2 | Medium | backend-engineer + AfroLandTech decision (D-60 reading) | Open |
| S15-3 | Low | backend-engineer | Open |
| S15-4 | Low | backend-engineer | Open |
| S15-5 | Low | backend-engineer | Open |
| S15-6 | Low | backend-engineer | Open |
| S15-7 | Low | backend-engineer (before Prompts 19/20) | Open |
| S15-8 | Info | livewire-frontend-engineer | Open |
| S15-9 | Info | data-privacy / later prompts | Open |
| S15-10 | Info | QA | Open |
