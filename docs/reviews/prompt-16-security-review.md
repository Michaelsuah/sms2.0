# Prompt 16 security and privacy review (Learner Identity Service, students, guardians, admissions)

- Reviewer: security-engineer (independent review, governance rule 9; `/security-audit` + `/tenant-isolation-test` scope)
- Branch: `prompt/16-learner-identity-students`. All Prompt 16 work is **uncommitted** in the working tree on top of `83b6f67` (`git status` / `git diff HEAD` plus untracked files). Reviewed 8 December 2026.
- Method: **static review only**. As instructed, I did not run Docker, `make`, `php artisan`, Pest or any scanner container, because a full test run was using the shared test stack. Gitleaks, Trivy and composer/npm audit are run separately by the main session; this review claims no scanner result. No `.env` file was read.
- Requirements in scope: LID-01, LID-02, LID-03, LID-04, STU-01, STU-02, STU-03, STU-04, TEN-03, TEN-05, TEN-06, AUZ-06 (D-60 row 3)
- Architecture sections: §9.2.1, §10.2, §10.2.1, §10.2.2 A–G, §10.2.3, §14.4.3, §16.1.1, §18.2, §18.5, §29.A.1, §29.A.3; D-08, D-52, D-60, D-61; ADR 0021; Prompt 16 §10 (security) and §11 (isolation); privacy note `docs/privacy/learner-identity.md`

## Verdict

**Acceptable for Prompt 16 completion once S16-2 is fixed and S16-1 is fixed or formally accepted by AfroLandTech.** There is no critical or high finding.

The tenant boundary, the minimisation of the central registry, the masking of candidates, the D-60 mechanics at the moment of decision, server-side authorization and Blade output are sound. Two medium findings remain:

- **S16-1.** Typing an identifier is enough to make the match call return a masked profile and the current school of **any** learner in the network. Learner IDs are sequential and Student IDs are predictable, so a registrar can enumerate the registry within the rate limit. The answer to "where does this child go to school now?" is a child-safety question, so the fix needs an AfroLandTech decision.
- **S16-2.** A proposed merge, correction or unmerge whose D-60 approval expires, or whose application fails after approval, stays "proposed" forever. It then blocks every later change to both identities. This is the defect fixed for Prompt 15 in S15-1, reintroduced in `IdentityChanges`.

## Threat model (summary)

| Actor | Asset | Entry points | Trust boundary |
|---|---|---|---|
| Registrar of school B, honest or malicious | Identity of school A's learners (central), A's records (A's database) | `RegisterPage::check/register`, `StudentPage::addExternal/requestIdentityChange` → `LearnerIdentityService`, `IdentityChanges` | School B tenant → central registry (cross-tenant path #2) |
| Teacher or other `students.view` holder | Records, guardians and photos of minors in their own school | `StudentsPage`, `StudentPage`, signed photo link | Within the tenant (role and assignment) |
| Platform Learner Identity Reviewer or manager | Registry (full names and dates of birth of minors network-wide), merge history | `IdentityReviewPage` actions | Platform domain; D-60 maker-checker |
| Queue worker | School references | `RelinkLearnerReference` | Central → each school's own database |

## What was verified (no finding)

**Registry minimisation (§9.2.1, §10.2.2 A; Prompt 16 §10)**
- The central tables (`2026_12_08_000001_create_learner_identity_tables.php`) hold:
  - names and variations;
  - date of birth and optional sex;
  - status and merge link;
  - per-school registration (school code, Student ID, dates, verification method and note);
  - external identifiers.

  They hold no guardian, phone, address, photo, health, grade, finance or welfare column. `Ac5PrivacySecurityTest` asserts this by column-name deny-list.
- `identity_match_requests` stores a SHA-256 of the normalized fields, never the fields. The guardian name and phone are sent to the service only inside that hash; the matcher does not use them (Q-149).
- `identity_merge_events` is append-only: database triggers on UPDATE and DELETE.
- `Learner` refuses changes to `learner_id`, `sequence` and `join_year`, and refuses deletes.

**Masking and the cross-tenant path (§10.2.2 C; TEN-03; Prompt 16 §11)**
- `MaskedCandidate` carries only:
  - a `Str::random(40)` reference;
  - initials;
  - birth year;
  - the most recent school name;
  - strength and reason codes;
  - an own-school flag.

  It never carries a Learner ID, Student ID, full name, date of birth or tenant id. `RegisterPage` keeps candidates, the request id and the applicant id in `#[Locked]` properties.
- `reserve()` re-checks on the server:
  - the request belongs to this tenant (`LearnerIdentityService.php:136`);
  - it is not consumed or expired (`:139`);
  - it is bound to the same fields (`hash_equals`, `:142`);
  - the reference is one of this request's candidates (`:295`);
  - the presented Learner ID resolves to that candidate (`:310–315`).
- The service reads central tables plus the calling school only. No tenant connection of another school is opened anywhere in `app/Modules/LearnerIdentity/**`. `registeredHere`, `recordExternalId` and `learnerOfThisSchool` filter registrations by `TenantContext::requireTenantId()`.
- `requestDuplicateReview` gives the same answer whether or not the other Learner ID exists (`IdentityChanges.php:86–91`).
- No screen lets a school browse or search the network. `StudentsPage` queries the tenant `students` table only, and its search is escaped for LIKE.

**Authorization (§16, `.claude/rules/20-authorization.md`)**
- Routes:
  - school routes use `authz.domain → auth → tenant → identity.session → identity.device → identity.mfa` plus the page permission;
  - the platform route uses the platform chain plus `learner_identity.review`;
  - all 7 routes are in `tests/Authorization/matrix.php`, and governance and school accounts get 403 on the platform page.
- Every Livewire page uses `AuthorizesComponent` and `FeatureGatedComponent`, so authorization is re-checked on every request, and every write goes through `attempt()` → `requireWritable()`.
- Every service re-checks:
  - `StudentAuthority::allows`: staff account, School guard, not suspended, `schoolTenantId() === TenantContext::tenantId()`, permission, feature;
  - `IdentityAuthority::allows`: `CentralUser` with domain `platform`, not suspended, permission, `platform.learner_identity` feature.
- Registration also requires the identity feature to be writable. Linking an applicant also requires `admissions.manage`.
- Ids sent by the client (`makePrimary`, `unlinkGuardian`, `move`, `toggleRequired`, `retire`, `restore`) are looked up with `findOrFail` on the resolved tenant connection. Guardian links are re-checked for the student (`Guardians.php:116`, `:132`).

**D-60 maker-checker (§10.2.2 G, §18.5, D-60 row 3)**
- The flow:
  1. Proposing opens a `LearnerIdentityChange` approval bound to `envelopeHash(operation, 'identity_correction', id, payload)`.
  2. `payloadOf()` rebuilds the payload from the stored row for approve and consume.
  3. `ApprovalService::decide` refuses the requester (audit plus `security.self_approval_attempt`) and checks the approver's permission and domain at decision time.
  4. `consume()` is single-use, within the execution window, and checks the payload hash.
- Approval re-confirms the password (`RequiresRecentConfirmation`, Q-078).
- Reviewer-only, school and governance accounts are refused by `IdentityAuthority`. This is tested in `Ac3MatchingMergeTest`.
- `RoleManager::assignRole` now raises `authorization.privileged_role_assigned` for D-60 approver roles, the detective control from S15-2 (Q-144 still open).

**Photos of minors**
- Checks: the extension must be jpg, jpeg or png; the `finfo` MIME type must match the extension; the size is at most 2 MB.
- `PhotoSanitizer` re-encodes the image with GD, which removes EXIF and XMP.
- The file is stored through `FileStore` (`photo_file_id` is not a BLOB, which is tested).
- Links:
  - signed, user-bound and tenant-bound, valid for 300 s;
  - `DownloadFileController` re-checks user, tenant and lifecycle;
  - it audits the read;
  - it sends `Content-Disposition: attachment`, `nosniff` and `CSP sandbox`.

**Other**
- Blade: no `{!! !!}` in `resources/views/students/**` or `resources/views/learner-identity/**`. Toasts use `x-text`. `wire:click` arguments are ULIDs or enum values. Custom-field keys are slugified to `[a-z0-9_]`.
- Mass assignment: models use `$guarded = ['id']`, and every write is an explicit `forceFill` array. No request bag or Livewire property bag is passed to `create` or `fill`. The only `create` (`Guardians.php:72`) uses explicit keys.
- SQL: query builder throughout. The only raw SQL is the static trigger DDL in the migration.
- Logs and notices: `LogIdentityReviewNotifier` logs record ids only. The match audit records counts and reason codes only (tested).
- `RelinkLearnerReference` uses `TenantAware`: `forTenant` and the `WithTenantContext` middleware fail closed. It is dispatched only from `IdentityChanges::approve`, with the tenant taken from the moved registrations. No user input chooses the tenant.
- `E2eIdentitySeeder` still throws outside `testing` before any write. The `compose.test.yaml` `--max-connections=400` change is test-only and does not touch the dev or prod files.

## Findings

### S16-1 (MEDIUM, should-fix + AfroLandTech decision): any learner in the network can be probed by identifier

**Location:**
- `app/Modules/LearnerIdentity/Matching/RegistryMatcher.php:42–45` (presented Learner ID), `:47–55` (previous Student ID, with the school code optional), `:57–61` (external id);
- `app/Modules/LearnerIdentity/Service/LearnerIdentityService.php:76–93` (most recent school, initials, birth year);
- rate limits at `:362–375` and `config/alt.php` (`learner_identity`: 20 per user per minute, 600 per school per hour).

**Scenario:**
1. A registrar of school B enters any name and date of birth plus a presented Learner ID `ALT-2026-00000001`, `…02`, and so on.
2. The matcher adds the identity to the candidates on the identifier alone, with no agreement of name, surname key or date of birth required.
3. Each answer shows the learner's initials, birth year and the **name of the school they attend now**.

Learner IDs are one network-wide sequence (D-08), so the whole registry can be enumerated at up to 600 per school per hour, or about 14,400 per day. Student IDs (`CC-DD-SSSS-YY-NNNN`) are just as predictable, which allows a school-by-school roster sweep through "previous Student ID" with or without the school code. External ids (national or birth-certificate numbers) can be probed the same way.

Nothing alerts on this pattern. The audit records counts per call, and the rate-limit refusal is recorded without an actor (see S16-4).

§10.2.2 C allows masked minimal details to be returned, but §18 (digest: "responses disclose the minimum … monitored for enumeration") and Prompt 16 §10 ("no browsing or searching of other schools' learners") are defeated in effect. The "most recent school" field turns a child's identifier into their current location. That matters in custody and safeguarding disputes.

**Fix:**
- Return a reference-strength candidate only when the identifier is **corroborated** by the entered details: the same date of birth, or the same name key or surname key plus the same birth year. Otherwise return "no likely match". The registrar can still correct a typo, and the registry is no longer an ID → profile oracle.
- Alternatively, show the identifier-only candidate without the school name.
- Add an enumeration detector:
  - count reference-only "no corroboration" lookups per user and per school;
  - over a threshold, raise a `SecurityAlerts` event (for example `learner_identity.probing_suspected`) and step down the limit.
- Record the actor on `learner_identity.match_rate_limited`.
- Tests (isolation group):
  - school B presenting A's Learner ID, A's Student ID or A's external id with non-matching name and date of birth gets no candidate;
  - with matching details, B gets only the masked candidate;
  - a burst of uncorroborated probes raises the alert.

**Decision needed (record a Q- entry):** whether "most recent school name" may be shown for a candidate found only by an identifier, and the corroboration rule. Never decide this silently; it shapes what §10.2.2 C "masked minimal details" means.

### S16-2 (MEDIUM, must-fix): an expired or failed identity change stays "proposed" forever and locks both identities (regression of S15-1)

**Location:** `app/Modules/LearnerIdentity/Changes/IdentityChanges.php`:
- `approve()`: `:196–236` (decision committed at `:201`, application in a separate transaction at `:206–224`);
- `reject()`: `:238–250` (framework rejection committed before the correction update);
- `noOpenChange()`: `:382–390`;
- `approvalOf()`: `:431–438`.

**Scenarios:**
- **(a) Expiry.** A proposal is not approved within `alt.authorization.approval_ttl_hours`. Later:
  - `approve` → `decide` marks the approval Expired and throws "no longer pending";
  - `reject` throws the same;
  - there is no withdraw or sync path for identity changes, so the correction stays `proposed`.
- **(b) Apply failure.** The approval commits, then `merge()`, `unmerge()` or `correct()` throws inside the second transaction. Causes include:
  - "Both identities must still be active";
  - `unmergeable()` changed;
  - the consume window;
  - a deadlock.

  The approval is now Approved but unexecuted, and the correction is still `proposed`.

In both cases `noOpenChange()` refuses every later proposal touching either learner, permanently. In (a) and (b) the review item also stays `merge_proposed`, and the school's request stays `proposed`. Recovery needs direct database editing of the identity registry, which is an unaudited change to D-60-protected data.

Prompt 15 fixed exactly this pattern in `StructureCorrections` (one transaction, plus a sync that expires dead requests). `IdentityChanges` did not adopt it.

**Fix:**
- Run `approvals->approve`, `consume` and the apply step in **one** central transaction. `ApprovalService::transaction` then becomes a savepoint, as in the Prompt 15 fix. Keep only the self-approval refusal audit outside it, as Prompt 15 does.
- Do the same for `reject()`.
- Add `sync()`, or check on read in `render()`/`approvalOf()`: when the approval is Expired, Rejected, Cancelled, or Approved-but-unexecuted past `approval_execute_within_hours`:
  - mark the correction `expired` (or `failed`);
  - reopen the review item;
  - return a school request to `requested`;
  - audit the change.
- Let the proposer withdraw (`ApprovalService::cancel`).
- Tests:
  - a proposal past its TTL frees both identities;
  - an apply step that throws after approval leaves nothing half-done, and a new proposal is possible.

### S16-3 (LOW, should-fix): reuse of an existing identity rests only on the registrar's word and raises nothing for review; pending registrations give a school rights over the learner

**Location:**
- `LearnerIdentityService.php:146–150` and `:293–322` (reuse path);
- `:170–175` (pending registration);
- `IdentityChanges.php:457–465` (`learnerOfThisSchool` accepts **any** status, including `pending`);
- `LearnerIdentityService.php:256` (`recordExternalId`, same);
- compare `registeredHere()` at `:290`, which excludes pending.

**Scenario:**
1. With `transfer_reference` or `verifiable_document`, a registrar ticks "confirmed" and types any note of 3 or more characters. School B now holds a registration on a learner of school A. Combined with S16-1 (a presented Learner ID always yields a candidate), this needs no prior knowledge of the child.
2. No review item, alert or second check follows. B's registration then becomes the "most recent school" that every other school sees for that learner.
3. B can file correction requests and record external identifiers against that identity. Recording an external id is "first come, first served": the rightful school later gets "already recorded for another learner".
4. The same rights remain for a `pending` registration that never completed. That is inconsistent with `registeredHere()`, and with ADR 0021 §7, which says pending registrations are never treated as "registered here".

§10.2.2 C requires positive verification. The control exists, but nothing detects its misuse.

**Fix:**
- When a reuse is confirmed for a candidate whose strength is `possible`, or whose method is not `learner_id_presented`, create a low-priority `identity_review_queue` item (reason `reuse_confirmed`) or a sampled review.
- Count reuses per school, for monitoring.
- Make `learnerOfThisSchool` and `recordExternalId` require an `active` or `departed` registration, like `registeredHere`.
- Tests: a reuse with a document raises a review item; a pending-only registration cannot request corrections or record external ids.

### S16-4 (LOW, should-fix): not every service call is rate-limited and audited (Prompt 16 §10), and two of them leak a yes/no answer

**Location:**
- `LearnerIdentityService::recordExternalId` `:248–274` (refusal at `:265–267`: no throttle, and the refusal is not audited);
- `IdentityChanges::requestCorrection` / `requestDuplicateReview` `:71–92`, with `correctedValues` returning "Change at least one value" at `:505–507`;
- `throttle()` `:368–375` (refusal audit without actor or tenant; `tooManyAttempts` then `hit` is not atomic).

**Scenarios:**
- `recordExternalId` is not throttled. It answers "already recorded for another learner" for any (authority, number) pair, through any student of the calling school. That is an unthrottled existence oracle for national and birth-certificate numbers, which bypasses the match limit.
- `requestCorrection` answers "Change at least one value" when the guess equals the central value. A school with a registration on the learner can confirm the central legal name or date of birth. This is a weak oracle, because a wrong guess files a visible request.
- Neither call is rate-limited.

**Fix:**
- Put `recordExternalId`, `requestCorrection` and `requestDuplicateReview` behind the same per-user and per-school limiter, with separate keys.
- Audit refusals with a reason code and **no** number.
- For `recordExternalId`, accept the request and raise a review item instead of telling the school that another learner holds the number.
- Record the actor and tenant on the rate-limit audit.
- Use `RateLimiter::attempt` (atomic increment) instead of check-then-hit.

### S16-5 (LOW, should-fix): the idempotent retry in `reserve()` skips the fields binding

**Location:** `LearnerIdentityService.php:128–134` (an existing registration is returned before the checks at `:136–144`); `Registration.php:177–192`.

**Scenario:**
1. The central reservation succeeds, then the school transaction fails, for example on a deadlock or exhausted Student ID width.
2. The same `requestId` is replayed. `RegisterPage::$form` is not locked, so a crafted Livewire update can change the name or date of birth while keeping the locked `requestId`.
3. `reserve()` returns the existing reservation without comparing `fields_hash`.
4. The school student is saved with different details under the reserved (possibly reused) Learner ID.

ADR 0021 §6 states the opposite: "registering a different person with a candidate reference from this match is refused".

**Fix:**
- On the idempotent path, also require `hash_equals($request->fields_hash, $fields->hash())` and the same tenant. Otherwise refuse with "The details changed after the identity check".
- Test: a retry with a changed name after a forced school failure is refused.

### S16-6 (LOW, should-fix): photo upload, decompression bomb and an uncaught refusal

**Location:**
- `app/Modules/Students/Actions/Students.php:283–298`;
- `app/Modules/Mapping/Actions/PhotoSanitizer.php:30–35`;
- `app/Modules/Students/Livewire/SchoolStudentPage.php:301–323`.

**Scenarios:**
- A 2 MB PNG can declare 20,000 × 20,000 pixels. `imagecreatefromstring` then tries to allocate gigabytes, and the worker hits a fatal memory error. The logo path from Prompt 15 caps dimensions; this path does not.
- A file whose magic bytes pass `finfo` but which GD cannot decode makes `PhotoSanitizer` throw `LocationRefused`. That is a `RuntimeException`, which `attempt()` does not catch, so the user gets a 500 page instead of "Choose a JPG or PNG photo".
- No Prompt 16 test proves that EXIF/GPS is removed from a stored student photo (only `PhotoSanitizer`'s Prompt 14 tests).

**Fix:**
- Call `getimagesizefromstring()` before decoding. Refuse anything that is not 16–4000 px per side, or above about 16 MP.
- Map `LocationRefused` to `StudentRefused::fields(['photo' => …])` in `setPhoto`.
- Add a test that a JPEG with GPS EXIF is stored without it, and that a pixel-bomb PNG is refused politely.

### S16-7 (LOW, should-fix): re-link jobs can run out of order and leave a school pointing at the wrong Learner ID

**Location:**
- `app/Modules/LearnerIdentity/Jobs/RelinkLearnerReference.php:159–178` (skips only when the student already equals the target, `:164`);
- `IdentityChanges.php:228–233`, `:342–350` (only registrations with a Student ID are re-linked).

**Scenarios:**
- A merge's job fails (for example, the school is briefly unavailable) and is retried (`$tries = 5`) after the unmerge's job has run. The school then ends up on the survivor's Learner ID although the identities are separate again.
- A registration still `pending` at merge time is moved centrally but is not re-linked. When it is activated, the school stores the merged (non-current) ID.

The central record stays correct and `current()` follows merges, so this is an integrity issue in the school's stored reference, not a leak.

**Fix:**
- In `handle()`, resolve the target at run time from central: the registration's current learner for this tenant and Student ID. Alternatively, carry the event's `occurred_at` and skip when a later event for the same learners exists.
- At `activate()`, store the current survivor ID.
- Test: an unmerge job followed by a late merge job leaves the school on the unmerged ID.

### S16-8 (LOW, AfroLandTech decision): `students.view` is school-wide, so every teacher sees every learner's guardians, contact details and photo

**Location:**
- `routes/students.php:221–224`;
- `tests/Authorization/matrix.php` (`school:teacher` 200 on `students.index` and `students.show`);
- `resources/views/students/show.blade.php` (guardians, phones, address, photo).

`.claude/rules/20-authorization.md` requires assignment scope as part of every check. A teacher sees the guardian phone numbers, addresses and photos of minors in classes they do not teach. Class placement and teaching assignments arrive in Prompt 17, so the scope cannot be applied yet.

**Fix:**
- Record a follow-up for Prompt 17: limit `students.view` for teaching roles to learners in their assigned classes or sponsorships, and hide guardian contact fields unless a separate permission is held (for example `guardians.view`).
- Record a Q- entry asking AfroLandTech which roles see guardian contacts.

### S16-9 (LOW, should-fix): the reviewers' reads of minors' full identities are not audited

**Location:** `app/Modules/LearnerIdentity/Livewire/IdentityReviewPage.php:122–142`; `resources/views/learner-identity/partials/learner.blade.php`.

The platform review page shows, for up to 100 learners, the full legal name, variations, date of birth, sex and every school registration with its Student ID. Rendering it writes no read audit. Under §18.5 and the data-privacy checklist ("audit sensitive reads"), access by platform staff to network-wide identity data of minors should be traceable.

**Fix:** Record one `learner_identity.review_viewed` `recordRead` per render, with the learner ids shown (ids only). Test that the audit exists.

### S16-10 (INFO): personal data in central audit and corrections; retention of central records is undefined

- `learner_identity.change_executed` (`IdentityChanges.php:219`) writes the `before`/`after` legal names and dates of birth into the platform audit log, and `identity_corrections.before/after` keep them too. This is by design (ADR 0021 §8; §18.5 "before and after values"). The audit log's retention classification should therefore treat these entries as Category 1 personal data.
- The central registry tables and `identity_match_requests` are not in `config/data_classification.php`, which by design covers tenant tables only. `identity_match_requests` records which learners each school user's checks surfaced and has no purge. Track it with EV-01 and the open retention point in the privacy note.

### S16-11 (INFO): weak spots in the isolation tests (they pass, but prove less than they say)

In `tests/Isolation/StudentsIsolationTest.php`:
- `:118` asserts only the exception class (`LearnerIdentityRefused`). A refusal for the wrong reason, such as the fields-hash mismatch or "expired", would also pass. Assert the "not found" message.
- `:144–152`: the school B assertion is vacuous. The job runs in A, and B's Student ID text never exists in A; the comment admits this. Seed the same Student ID text in both schools, by inserting the row directly, so the test can fail.
- There are no isolation tests for the identifier probes in S16-1 (presented Learner ID, previous Student ID, external id from B), the `recordExternalId` oracle (S16-4), or the stale-pending rights (S16-3). Add them with the fixes.
- `Registration.php:182–189`: the "applicant not yet registered" check is not under a row lock. Two registrars can register the same accepted applicant at the same time. This is minor, but lock the applicant row inside the school transaction.

## Closure tracking

| ID | Severity | Owner | Needs decision | Status |
|---|---|---|---|---|
| S16-1 | Medium | backend + AfroLandTech | Yes (Q-: corroboration rule; school name for identifier-only matches) | Open |
| S16-2 | Medium | backend | No | Open |
| S16-3 | Low | backend | No | Open |
| S16-4 | Low | backend | No | Open |
| S16-5 | Low | backend | No | Open |
| S16-6 | Low | backend | No | Open |
| S16-7 | Low | backend | No | Open |
| S16-8 | Low | Prompt 17 + AfroLandTech | Yes (Q-: who sees guardian contacts) | Open (follow-up) |
| S16-9 | Low | backend | No | Open |
| S16-10 | Info | privacy / EV-01 | Retention (EV-01) | Noted |
| S16-11 | Info | QA | No | Open |
