# Prompt 12 security and privacy review (Central Platform administration, onboarding, provisioning)

- Reviewer: security-engineer (independent review, governance rule 9)
- Branch: `prompt/12-platform-onboarding`, diff `main...HEAD` at `d124b05` (112 files)
- Date: 2026-12-02
- Requirements in scope: PLT-01, PLT-02, PLT-03, GEO-04, GEO-05, TEN-09, AUZ-05, plus D6-5 follow-ups P06-F6, P06-F11 and P06-F17
- Architecture sections: §8.2, §8.4, §8.5 (Figure 6), §9.2/§9.3/§9.9, §16.1, §18.1, §18.3, §18.5, §30.3; Prompt 12 §10 and §11

## Verdict

**Pass with changes.** I found no blocking issue. The tenant boundary, server-side authorization, the activation-link design and encryption of contact data are sound. Seven findings should be fixed before Prompt 12 is reported complete, or recorded as accepted risks by AfroLandTech. The rest are nits.

## What was verified (no finding)

**Tenant isolation**
- Provisioning opens only the record's own tenant, through `TenantDatabaseResolver` with purpose `Provisioning`.
- The `create_tenant` step refuses to adopt an existing `alt_tenant_*` schema (`ProvisionSchool.php:219-224`). `schemaExists` runs as `alt_provisioner`. That account holds `ALL ON alt\_tenant\_%`, so every candidate schema is visible in `information_schema` (`docker/mysql/05-provisioner-user.sh:21`).
- The code is allocated and the tenant is created under a `lockForUpdate` on the record, so a retry never allocates twice.
- School-side pages read only the school in `TenantContext`. `mayRequest` requires `schoolTenantId() === context->tenantId()`.
- `ProfileChanges::tellSchool` resolves the request's own tenant. It writes one audit row and reads nothing.
- In the console, `SchoolDetail::changeRequest` limits the client-sent id to the page's tenant.
- Support sessions:
  - one tenant per session, owner-only (`staff_id` filter on mount and on every render);
  - `support.access` and the expiry are re-checked on every read;
  - purpose `Support`, so `SupportAccessPolicy` applies;
  - start, end and expiry are written to both logs.
- `TransferDirectory` returns exactly name, code, county and district from central tables, for active schools only.
- No new cross-tenant read path is added (`.claude/rules/10-tenancy.md`).

**Authorization**
- Every route in `routes/onboarding.php` sits behind the domain → auth → (tenant) → session → device → MFA chain.
- Every console component extends `ConsoleScreen`, which checks access on mount and on hydrate. Components that look up a record call `authorizeBeforeLookup()` first, so the answer is 403 before 404 and records cannot be enumerated.
- Each service method re-checks permission and feature state on write.
- `RegistryActor::provisioning` is accepted only for `registerSchool`. Every other registry method passes no operation and is refused (`RegistryAuthority.php:59-68`).
- The `DomainMenu` change to `a|b` only affects which menu items are visible.
- Matrix entries exist for all new routes.

**Activation links**
- Tokens are 48 alphanumeric characters (about 285 bits), stored as keyed HMAC, with a unique index.
- Single use is enforced by a conditional `UPDATE … WHERE used_at IS NULL` that must affect exactly one row (`AccountActivations.php:146`). Links expire.
- Unknown, used and expired links, and unknown school codes, all get the same message. A suspended or denied school returns `null` (`SchoolScope::run`).
- Rate limits: `throttle:30,1` on the page and 10 per minute per IP on submit.
- Opening the link (GET) does not consume it, so mail link scanners cannot burn it.
- The session marker binds guard, tenant id and user id (`:183-186`). It is checked on mount, `sendSms`, `confirm` and `confirmSms`. Someone with the password but without the link cannot enrol.
- Central links filter on `domain`, so a platform link cannot be used on the governance route.
- An invitation ends every existing session of the account.
- `SignIn` keeps the marker through `regenerate()`. It drops the marker only when the browser was bound to another school, which fails safe.

**Personal data**
- Encrypted at rest (`SensitiveEncrypted`) and `$hidden`:
  - the onboarding record's principal and admin contacts;
  - `PrincipalContact` name, phone and email;
  - `ProfileChangeRequest.proposed`;
  - `SchoolProfileHistory` before and after values.
- Audit entries carry field names only. The notifier logs only the reference and the event.
- The record page, school detail and change-request rendering are gated by `contacts_view`. Viewing contacts is audited as a sensitive read.

**Photos**
- Checks: extension allow-list, `finfo` MIME type that must match the extension, 2 MB limit.
- Stored through `FileStore`, whose MIME type is detected by the server.
- Served only with `contacts_view` and an owner check, and the view is audited.
- Response headers: `nosniff`, `private, no-store`, and `CSP: sandbox`.

**Queries and forms**
- No `request()->all()`. Writes use explicit field lists and `forceFill`.
- `LIKE` terms are escaped in `PlatformSchools`, `OnboardingRecordsTable` and `TransferDirectory`. Filters are format-validated.
- Sort columns come from `match` allow-lists.
- Redirects use named routes only. Livewire handles CSRF.

**Secrets in the console**
- The console shows no database credentials and no tenant ULIDs. `TenantDatabase.password` is never rendered.

**compose.test.yaml**
- Mailpit publishes no ports and runs non-root, `read_only`, with `cap_drop: ALL` and `no-new-privileges`.
- Only the queue worker gets `MAIL_MAILER=smtp`. Pest stays on `array`.

## Findings

### S12-1 (should-fix): provisioning step errors show any `RuntimeException` message verbatim

**Location:** `app/Modules/Onboarding/Provisioning/ProvisionSchool.php:462`. The message is rendered at `resources/views/platform-admin/livewire/onboarding-record.blade.php:87,96`.

`sanitize()` passes the raw message of every `RuntimeException` that is not a `QueryException`. That class covers far more than the module's own refusals. Concrete cases:

- **Internal tenant key.** `TenantProvisioner` wraps every failure in `TenantProvisioningFailed extends RuntimeException`. Its message, "Provisioning of school s06001001 failed at step migrations.", contains the internal tenant key. N12-7 says this key is never shown.
- **Database name.** The step's own `ProvisioningRefused` at `:222` puts the schema name (`alt_tenant_…`) in the console.
- **Internal ids.** `firstOrFail()` at `:185`, `:205`, `:387` and `:411` throws `ModelNotFoundException`, which is also a `RuntimeException`. Its message is "No query results for model [App\Modules\…] 01J…", which leaks class names and internal ULIDs.
- **Driver errors.** `\PDOException` and phpredis `RedisException` both extend `RuntimeException`. When raised outside `runQueryCallback` they reach the console unfiltered, with driver text that can include the host and user.

Prompt 12 task 5, §30.3 and `.claude/rules/40-frontend.md` all forbid showing internals.

**Fix:**
- Show the message as-is only for `ProvisioningRefused`, `OnboardingRefused` and `ValidationException`.
- Turn the class's own `RuntimeException` throws (`:141`, `:145`, `:148`, `:236`, `:429`, `:434`) into `ProvisioningRefused`.
- Map `TenantProvisioningFailed` to "Creating the school database stopped at step {step}. The details are in the server log." (`$e->step` is safe).
- Map everything else to the existing generic message.
- Move the schema name at `:222` into `Log::critical` and keep the console text generic.
- Add a test that fails a step with `ModelNotFoundException` and with `TenantProvisioningFailed`, and asserts that neither `s0…` nor `alt_tenant_` nor `App\` appears in `provisioning_steps.error`.

### S12-2 (should-fix): D12-1 maker-checker can be bypassed by editing someone else's draft

**Location:** `app/Modules/Onboarding/Actions/OnboardingService.php:345` (`assertDecidable`), together with `update()` at `:95` and `attachPhoto()` at `:207`.

The approver is compared only with `created_by` and `submitted_by`. Any other `onboarding.manage` holder can rewrite a draft without being recorded as a preparer.

**Scenario:**
1. Bob holds `onboarding.manage` and `onboarding.approve`.
2. Alice creates a stub draft.
3. Bob edits it and sets `admin_email` to an address he controls.
4. Alice submits as routine. The page does not flag that someone else changed the record.
5. Bob approves. A `tenant.provision` holder sets the school up.
6. Bob receives the first School Administrator invitation for a school whose record he alone prepared and approved.

This defeats the purpose of D12-1 and Q-123 ("the person who prepared the record never decides it").

**Fix:**
- Record every editor. Either add an `edited_by` set (JSON) or a `last_edited_by` column written in `update()` and `attachPhoto()`, or derive editors from the `onboarding.updated` and `onboarding.photo_attached` audit actors.
- Refuse approval by any editor.
- Clear the editors set only on a status change that requires resubmission.
- Add an AC1 test for this case.

### S12-3 (should-fix, AfroLandTech decision): approvers without `contacts_view` approve a first-admin email they cannot see

**Location:** `OnboardingRecordPage.php:123` and `onboarding-record.blade.php:32-48`.

`onboarding.approve` and `onboarding.contacts_view` are separate grants (D12-2). The most security-relevant field is `admin_email`: whoever controls that address becomes School Administrator of the new tenant. An approver without `contacts_view` sees "Contact details are restricted" and approves blind. The checker step therefore does not check the field that matters most, which compounds S12-2.

**Fix options (for AfroLandTech to choose):**
- **Recommended:** show approvers the administrator email in masked form, such as `j***@school.edu.lr`, with the domain in clear. Audit that view as a sensitive read.
- Alternatively, require `contacts_view` together with `onboarding.approve` to approve.

Record the choice as a decision and open a Q- entry, because it touches D12-2.

### S12-4 (should-fix): the activation session marker is not tied to a link, so re-issuing does not revoke a consumed link

**Location:** `app/Modules/Identity/Activation/AccountActivations.php:156` and `:169-186`.

The marker is `HMAC(guard|tenant|user)`. It is the same for every link of the account and stays valid in that browser session until enrolment completes. `issue()` deletes only unused rows.

**Scenario (factor reset):**
1. An attacker knows the victim's password.
2. The attacker intercepts the factor-reset email and opens the link. Their session now carries the marker.
3. The administrator suspects interception and resets or re-issues the link. This is the documented remedy.
4. The attacker's session still passes `allowsEnrolment`, so they can still register their own authenticator.

**Fix:**
- Bind the marker to the consumed activation row: `HMAC(guard|tenant|user|activation_id)`.
- In `allowsEnrolment`, also require that the row is the newest activation row for the user, used, and that no newer row exists.
- Have `issue()` set a `revoked_at` on earlier used-but-unenrolled rows, or rely on the "newest row" check.
- Add a test: consume link 1 in session A, issue link 2, and assert that session A can no longer enrol.

### S12-5 (should-fix): missing negative tests for the activation boundary

**Location:** `tests/Feature/Identity/AccountActivationTest.php`.

The code is correct, but the following properties are not pinned by tests:

- A marker obtained for account A does not allow enrolment of account B in the same school.
- A marker obtained under school A does not apply to a user with the same id pattern under school B.
- Two concurrent `consume()` calls produce exactly one success. This can be simulated by consuming twice with the row already claimed.
- An invitation link cannot be consumed with an empty password.
- A platform link is refused on the governance route.

These guard the D6-5 residual and should be regression-tested (the laravel-security quality bar).

### S12-6 (should-fix): the edit form shows contacts without a sensitive-read audit

**Location:** `app/Modules/Onboarding/Livewire/OnboardingForm.php:319-323`.

For a `contacts_view` holder, mount loads all six decrypted contact fields into public properties. They are then present in the page and in the Livewire snapshot. `OnboardingRecordPage::mount` and `SchoolDetail::mount` audit this read; the edit page does not. Opening `/platform/onboarding/{ref}/edit` reads Principal and administrator contacts without a trace (§18.1, §8.5 "restricted").

**Fix:** call `recordRead('onboarding.contacts_viewed', …)` in the same condition, and add a test.

### S12-7 (should-fix): an undeliverable factor-reset link is not reported to the administrator

**Location:** `app/Modules/Identity/Admin/IdentityAdministration.php:82-86`.

`issue()` returns `false` when the account has no reachable channel. It has already set `activation_required = true`. The return value is ignored, so the administrator is told the reset succeeded. The user is then locked out of enrolment with no link and no message (it fails safe), and nobody knows why. This also hides an audit-relevant condition from the operator, although `identity.activation_undeliverable` is written.

**Fix:** return the result to the caller and show "No email or phone can receive the activation link; add one, then reset again." Add a test.

### S12-8 (nit): the provisioning run re-checks only View access to `platform.tenancy`

**Location:** `ProvisionSchool.php:147`.

`OnboardingAuthority::allows()` defaults to `FeatureAction::View`. A resumed run continues after `platform.tenancy` is set to read-only. Only `allocate_code` is refused, via `RegistryAuthority`. Pass `FeatureAction::Write`.

### S12-9 (nit): two support sessions can start concurrently

**Location:** `SupportSessions.php:44`.

The "one open session per person and school" check is not locked. Two concurrent submits create two sessions, both fully audited. A user who loses `support.access` keeps an open (unusable) session until expiry.

**Fix:** take a `lockForUpdate` on the staff and tenant pair, or add a unique partial-equivalent constraint. Close a user's sessions when `support.access` is revoked.

### S12-10 (nit): unescaped `_` in the audit page action filter

**Location:** `AuditPage.php:361,366`.

`_` is allowed in the action filter and used unescaped in `LIKE`, so it acts as a wildcard. This is a semantics issue only, not injection. Escape it as elsewhere with `likeTerm()`.

### S12-11 (nit): school audit history shown without `audit.view`

**Location:** `SchoolDetail.php:112`.

`onboarding.manage` holders without `audit.view` see the school's platform audit history (action and actor). This widens `audit.view` (§8.2). Either restrict the list to `audit.view`, or record the widening in ADR 0017.

### S12-12 (nit): internal database names on the monitoring page

**Location:** `monitoring.blade.php` (backups list).

The backups list renders `database_name` (`alt_tenant_…`) to `tenant.provision` and `tenant.lifecycle` holders. Show the school code instead.

Separately, and not a security issue: the size query uses the central `alt_app` account, which cannot see tenant schemas, so sizes are always "—".

## Tests run

I ran `docker compose -f compose.yaml -f compose.test.yaml run --rm -T app php artisan test tests/Feature/Identity/AccountActivationTest.php tests/Isolation/OnboardingIsolationTest.php tests/Acceptance/Prompt12/Ac4SupportAccessTest.php`. Result: 7 passed, 11 failed. The failures were `Table 'alt_central_testing.features' doesn't exist`, consistent with a concurrent `make test` resetting the shared test database. This run is **not evidence either way**. The review conclusions rest on reading the code. Re-run these files in isolation after the full suite.

No scanners were run for this review; `make scan` is part of the Prompt 12 gate evidence.

## Closure tracking

| Finding | Severity | Owner | Status |
|---|---|---|---|
| S12-1 | should-fix | backend | open |
| S12-2 | should-fix | backend | open |
| S12-3 | should-fix (decision) | AfroLandTech + backend | open: needs decision / Q- entry |
| S12-4 | should-fix | backend (identity) | open |
| S12-5 | should-fix | qa / backend | open |
| S12-6 | should-fix | backend | open |
| S12-7 | should-fix | backend (identity) | open |
| S12-8 … S12-12 | nit | backend | open |
