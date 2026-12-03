# Prompt 13 security and privacy review (tenant lifecycle, offboarding, deletion approval, tenant database export)

- Reviewer: security-engineer (independent review, governance rule 9)
- Branch: `prompt/13-tenant-lifecycle`, uncommitted working tree on top of `155b23c` (reviewed 2 December 2026, about 22:30–23:15 UTC). The tree changed while I was reviewing it: `ExecuteTenantDeletion` gained a cache lock, an inventory and a stop/resume state, and `DeletionWorkflow` gained `refreshBackup`. I re-read both and this review covers the later version.
- Requirements in scope: OFF-01 to OFF-08, EXP-01 (Prompt 13 part), TEN-06 (exports and deletion)
- Architecture sections: §9.10.1–§9.10.9, §13.5, §15.6, §18.1, §18.5, §19.1, §26.0 (D-20 to D-27, D-45 to D-47), §33.6; ADR 0018; decisions D13-1 to D13-4
- Excluded as instructed: `.claude/skills/run-demo/`, `DemoAccountsCommand` and its test

## Verdict

**Changes required before Prompt 13 is reported complete.** The tenant boundary is sound. So are the resolver purposes, the two-person deletion and reactivation rules, the single-use link mechanics and the agent's key handling.

One **high** finding (S13-1) blocks completion. A single `tenant.export` holder can download the full encrypted database of any school:

- with no second person;
- with no reason;
- with no D-46 school notice;
- including the pre-deletion backup of a school that has already been permanently deleted.

That defeats the purpose of D-45 and D-46. It needs a fix, or an explicit decision by AfroLandTech. Two **medium** findings should be fixed in this prompt. The rest are low or nits.

## What was verified (no finding)

**Tenant isolation**
- New resolver purposes (`ResolutionPurpose.php:46-47`):
  - `Offboarding` covers Active, Cancellation Requested, Suspended and Archived.
  - `Deletion` covers Pending Deletion only.
  - Every purpose refuses a Deleted school. The test is `Ac3AuthorizedDeletionTest.php:135`; `Provisioning` and `Migration` already refused Deleted.
- `SchoolScope` now uses `Offboarding`, so sign-in, password reset and activation work for Suspended and Archived schools only, never for Pending Deletion or Deleted.
- Every other school route keeps the `tenant` gate. The test is `LifecycleExportIsolationTest` ("an archived school reaches only its offboarding page").
- The structured export reads only the resolved school:
  - `currentTenant()` comes from `TenantContext`;
  - the export id is filtered by `tenant_id`;
  - the queued job is a `TenantAwareJob` with purpose `Offboarding`.
  - The A-vs-B tests cover both HTTP and the service.
- Platform screens limit every client-sent id to the page's school: `ExportsPage::job()`, `download()`, `LifecyclePage::decideReactivation()` and `decideAgreement()`. `code` is `#[Locked]`.
- The deletion job opens exactly one school with purpose `Deletion`.
  - It refuses unclassified tables.
  - It validates table names before interpolating them.
  - It refuses a purged file class whose folder contains a retained class (A-5).
  - AC5 checks that schools A and C are byte-for-byte unchanged.
- The agent's download bundle holds one school's dump and that school's own files snapshot (`dump.sh:153`, tenant key as the first path segment). The backup suite checks that `drill-c` is absent.

**Authorization**
- Every Prompt 13 route sits behind domain → auth → (tenant) → session → device → MFA. The download routes also have `authz.permission` and `throttle`.
- Every console screen extends `ConsoleScreen` and calls `authorizeBeforeLookup()`, so the answer is 403 before 404.
- Every service method re-checks permission and feature state on write (`LifecycleAuthority::require` uses `FeatureAction::Write`).
- The matrix entries exist.
- The school `OffboardingPage` requires membership plus one of its view permissions. Each action is re-authorized in the service (`export.data`, `subscription.request_cancellation`).

**Maker-checker**
- Manual export (D-45):
  - `ManualExports::refuseSelfDecision` runs outside the transaction, so the audit entry and alert persist.
  - `ApprovalService` re-checks inside it.
  - `TenantExportPipeline::release` refuses `approved_by == requested_by`.
  - The agent refuses a manual job without a distinct approver (S11-12).
- Deletion (D-21):
  - Two capacities, two different people, never the requester, one decision per person (unique index).
  - `deletion_approvals` and `deletion_audit` are append-only through MySQL triggers.
  - Execution re-validates everything in `validApprovals()`.
- Late reactivation (D13-2): requested by a `tenant.lifecycle` holder, approved by a different Super Administrator, and refused at or after `valid_until`, both in the transaction and by the scheduler.
- Retention agreement (D-25): approved by a different Super Administrator; never applied to a timeline that is already running.

**Single-use links (D13-1)**
- The token has 48 random characters (about 285 bits). Only its hash is stored, and the hash is cleared on use and on expiry.
- The claim is one conditional `UPDATE … WHERE requested_by, status='ready', token_hash, link_expires_at > now` that must affect exactly one row, and it runs before any byte is sent.
- The checksum is re-checked before the file is served. The staged file is deleted after it is sent.
- Every refusal is a plain 404. Refusals and downloads are audited, and the download is recorded as a sensitive read.
- No path traversal: the staged path is built only from `<download id>.tar` and must equal `staged_name` (`ExportDownloads::stagedPath`). The route restricts `{download}` and `{token}` to `[0-9A-Za-z]`.
- `Cache-Control: private, no-store` and `nosniff` are set on both download responses.

**Backup agent crypto and shell**
- Recipient key:
  - must be RSA (it must have a `Modulus`);
  - must be at least `ALT_EXPORT_MIN_RSA_BITS` (3072) bits;
  - is identified by its SHA-256 DER fingerprint, which is recorded on the download.
  - Without the key, staging fails closed (tested).
- The passphrase:
  - is 32 random bytes from `openssl rand -hex 32`;
  - is wrapped with RSA-OAEP, SHA-256 and MGF1-SHA-256;
  - reaches `openssl enc` only through `-pass file:` (never in argv);
  - is created under `umask 077` and removed afterwards.
- The payload is encrypted with AES-256-CBC and PBKDF2-SHA256 at 600 000 iterations with a random salt.
- The dump is verified against the checksum recorded when it was taken.
- SQL built in `downloads.sh`:
  - ids pass `valid_ulid`;
  - snapshot ids and the fingerprint must match `^[0-9a-f]{64}$`;
  - `db_name` passes `valid_db`;
  - error text goes through `sq` and `sanitize`;
  - the size is numeric.
- The bundle is written to a `.part` file, `chmod 640`, then moved into place with `mv`.
- `alt_backup` gains only `UPDATE` on `tenant_export_downloads`.
- The private key is never on a server. The test key pair is removed by `cleanup`.
- `docker/backup/keys/` and `storage/app/platform-exports/` ignore everything except their README and `.gitignore` (checked with `git check-ignore`).
- `platform-exports` is excluded from the file backups (`dump.sh:146`).

**D-46 suppression**
- `LifecycleNotices::record` stores `external_delivery = suppressed` and never hands the notice to the notifier.
- The school page filters out suppressed notices (`OffboardingPage.php:79`).
- Manual-export audit events are written in the platform domain, which goes to the central log, never the school's `audit_events`. As a result, the school's audit view and the structured export's `audit_log` dataset cannot reveal a legal-hold export.

**CSV export**
- `CsvWriter` prefixes cells that begin with `= + - @ \t \r` with `'`. The test is AC4 (`=HYPERLINK`).
- Every dataset uses an explicit column list, so no hashes, tokens or secrets are included.
- The writer is reached only through `ReportOutput::archive` (filters, then FileStore, then a sensitive-read audit).

**Public deactivation (D-22)**
- It happens in the same transaction as the cancellation.
- Publications become `suspended` and their payloads are kept. Restore puts them back unchanged.
- `PublicPresence::state()` gives unknown codes the same answer as cancelled schools.

**Scanners and tests (run during this review)**
- `scripts/scan.sh gitleaks`: positive control detected; git history clean.
- Gitleaks `dir` on every uncommitted Prompt 13 path (`app/Modules/TenantLifecycle`, `app/Modules/TenantExport`, `infra/backup`, `routes`, `config`, `tests/Acceptance/Prompt13`, `tests/backup`, `docker/backup`): no leaks.
- `scripts/scan.sh audit`: composer, no advisories; npm (`--omit=dev`, high), 0 vulnerabilities.
- `php artisan test` (Docker, `compose.test.yaml`) on `tests/Acceptance/Prompt13`, `tests/Isolation/LifecycleExportIsolationTest.php`, `tests/Feature/TenantLifecycle` and `tests/Arch/DataClassificationTest.php`: **55 passed (558 assertions)**.
- Not run by me: Trivy and `tests/backup/run.sh`. The agent behaviour above was checked by reading the suite's assertions.

## Findings

### S13-1 (HIGH, must-fix or AfroLandTech decision): one person can download any export, including a deleted school's pre-deletion backup, without D-45 approval or a D-46 notice

**Location:** `app/Modules/TenantExport/ExportDownloads.php:36-50` (`request`), reached from `app/Modules/TenantExport/Livewire/ExportsPage.php:77-80`. The agent side is `infra/backup/lib/downloads.sh:72-79`.

`request()` checks only three things:
- that the user holds `tenant.export`;
- that the job is `succeeded`;
- that the job has not expired.

It does not check:
- the trigger (`scheduled`, `pre_deletion` or `manual`);
- that a manual job was approved for this person;
- the school's status.

The agent applies the same three checks.

**Consequences:**
1. A `tenant.export` holder can take a full copy of any school's database out of the platform, alone. It is enough to request a download of the latest nightly **scheduled** export or of a **pre-deletion** export. There is no reason category, no second person and no school notice. §19.1 and EXP-01 call this the "most sensitive op". D-45 requires two people and D-46 requires the school to be told within one business day. Both are bypassed in practice, because a scheduled export of every school exists every night.
2. A **manual** export approved for requester A can be downloaded by any other `tenant.export` holder B. The D-45 approval was given to A's request and reason, not to B.
3. After permanent deletion (D13-4), the pre-deletion export has `expires_at = null` and stays `succeeded`. It therefore remains downloadable by one person. That copy holds all the Category 1 data, including minors' personal data, that §9.10.8 and §9.10.9 record as purged and verified. Today the only way to read the restricted archive is the audited provisioning runbook. This path bypasses it.

**Fix (recommended):**
- Allow a download only when all of the following hold:
  - `trigger = manual`, `approved_by IS NOT NULL` and `approved_by <> requested_by`;
  - the downloader is the job's `requested_by`;
  - the school is not `Deleted`.
- Enforce the same rule in `request()`, in `issueLink()`, in the claim `UPDATE` in `consume()` (join `export_jobs`), and in the agent's `stage_download` query (`AND e.trigger='manual' AND e.approved_by IS NOT NULL AND e.approved_by <> e.requested_by AND d.requested_by = e.requested_by`). Defence in depth, as in S11-12.
- If AfroLandTech wants scheduled or pre-deletion exports to be downloadable (for example, a restore outside the platform), route that through a D-45 manual-export approval that references the existing snapshot, with a reason category and the D-46 notice. Never use a direct download.
- Tests:
  - a download of a scheduled or pre-deletion export is refused;
  - a download by a non-requester is refused;
  - a download for a Deleted school is refused;
  - the agent refuses a download row that points at a non-manual job.

**Decision needed:** whether any non-manual export may ever be downloaded, and under which approval. Record a Q- entry, because this touches D-45 and D-46.

### S13-2 (MEDIUM, should-fix): a school can withdraw a cancellation that AfroLandTech started, and can pick any category

**Location:** `app/Modules/TenantLifecycle/Actions/TenantLifecycle.php:106-125` (`withdrawCancellation`), `:338-353` (`authorizeCancellation`) and `:66`. The page is `Livewire/School/OffboardingPage.php` (`requestCancellation` and `withdrawCancellation`).

For a `SchoolUser`, `authorizeCancellation` checks membership and `subscription.request_cancellation`. It does not check **who started the request**. A school user with that permission can therefore withdraw a cancellation that a `tenant.lifecycle` holder recorded, for example "End of the service agreement", or "Non-payment" on a school that is already suspended. They can do so up to the moment it takes effect, and the platform's decision is silently undone. §9.10.1 says "school or AfroLandTech initiates". D13-3 gives schools "request or withdraw for their own school", which is reasonably read as their own request.

Also, the school page lists four categories only for display. The `category` public property is not `#[Locked]` and is not validated against that list. A school can therefore record `non_payment` or any other platform category by editing the Livewire payload.

**Fix:**
- In `withdrawCancellation`, refuse a `SchoolUser` unless `cancellation_requested_by` starts with `school:`. Say in plain language that AfroLandTech must be contacted.
- In `requestCancellation`, refuse a `SchoolUser` category outside `school_request`, `school_closed`, `contract_end` and `other`.
- Add tests for both.
- If AfroLandTech means schools to withdraw any cancellation, record that reading against D13-3.

### S13-3 (LOW, should-fix): the export bundle is not authenticated, and the files part is not verified end to end

**Location:** `infra/backup/lib/downloads.sh:90-121`. The staging ACL is in `infra/kvm4/steps/50-backup.sh` (`u:$APP_USER:rwx` on `platform-exports`).

The bundle is AES-256-CBC, which has no MAC. Its integrity value, the SHA-256 inside `key.bin`, is encrypted to a **public** key, so anyone can produce a valid-looking `key.bin` and `payload.enc`. The web application's account can write both the staging directory and `tenant_export_downloads.staged_sha256`. A compromised web tier could therefore replace a staged bundle with one it built itself, with a matching recorded checksum. The AfroLandTech operator would decrypt it and could later restore a crafted SQL dump.

Separately, `files.tar` is hashed at staging time only. It is not compared with a checksum recorded when the files snapshot was taken (only the database dump is, at `:88`).

**Fix:**
- Sign the envelope with an agent-held key that the web user cannot read, and verify the signature with a public key that AfroLandTech holds offline. Use Ed25519 or RSA-PSS over `sha256(payload.enc) || sha256(payload.tar) || export_job || download id`. Alternatively, put `staged_sha256` in a table or column the application cannot update.
- Record the files snapshot checksum when the export is taken and check it here.
- Add the signature check to `README.txt` and to the runbook.

### S13-4 (LOW): the plaintext dump, the payload and the passphrase are written to persistent disk during staging

**Location:** `infra/backup/lib/downloads.sh:82-106`. `STAGING` is `$STATE/staging`. In production that is `${STORAGE_ROOT}/backup-staging` (`infra/kvm4/files/backup.env`), a persistent disk.

`drop_staging_dir` removes the files on a normal exit. After `SIGKILL`, OOM or a power loss, the plaintext SQL dump of one school (minors' data) and the passphrase file stay on disk. Even after `rm`, the blocks are not overwritten. Prompt 11 dumps follow the same pattern, but this path decrypts data from the repository on purpose.

**Fix:**
- Stream the data instead of writing it: `restic dump … | tee >(sha256sum …) | openssl enc …`. Use a `tar` stream for the payload.
- Or put the per-download staging directory on a `tmpfs` (the test compose already uses tmpfs for `/tmp`).
- On agent start-up, remove stale `download-*` directories.

### S13-5 (LOW): a staged bundle whose checksum fails is never deleted

**Location:** `app/Modules/TenantExport/ExportDownloads.php:90-94` and `:103-120` (`expire`).

When the checksum does not match, the download is marked `failed`, but the file stays in `platform-exports`. `expire()` handles only `ready`, `requested`/`staging` and `downloaded`, so the ciphertext stays indefinitely. That conflicts with §19.1: "expired files are deleted and the deletion is recorded".

**Fix:** call `deleteStaged()` in the failure branch, include `failed` rows with a `staged_name` in `expire()`, and add a test.

### S13-6 (LOW): self-approval of a deletion is checked against the caller's object, not the locked row

**Location:** `app/Modules/TenantLifecycle/Deletion/DeletionWorkflow.php:125`.

`decide()` compares `$request->requested_by` before the transaction, and does not repeat the comparison on `$locked`.

**Scenario:** someone who holds both `tenant.lifecycle` and the Super Administrator role sends `submit` and `decide` in parallel on a `raised` request. `decide` can read `requested_by = null`, then lock the row after `submit` commits, and record that person's approval.

`ExecuteTenantDeletion::validApprovals` rejects it (`$people->contains($request->requested_by)`), so **nothing is deleted**. But the append-only table keeps a self-approval, and the request then fails.

**Fix:**
- Inside the transaction, refuse when `$locked->requested_by === $by->id`. To keep the audit entry and the alert, throw a marker exception, catch it outside the transaction, then audit and alert.
- Test with a stale model.

### S13-7 (LOW): `ACCOUNT LOCK` does not end existing connections, and the lock is not verified

**Location:** `app/Modules/Tenancy/Actions/TenantProvisioner.php:225`.

MySQL `ALTER USER … ACCOUNT LOCK` refuses new logins only. Sessions that are already open keep working, such as a long-running queue worker that has the school's connection cached. The deletion audit does not record that the lock took effect.

**Fix:**
- After the lock, end the account's sessions. Have the provisioner select `ID` from `information_schema.PROCESSLIST WHERE USER = ?` and run `KILL` on each; this needs `CONNECTION_ADMIN` on `alt_provisioner`, otherwise document why it is not needed.
- Read `mysql.user.account_locked`, or try a login that must fail, and record `account_locked = Y` in the deletion verification.

### S13-8 (LOW): a structured export ZIP is not removed when the school is pending deletion

**Location:** `app/Modules/TenantExport/Console/ExpireExportsCommand.php:41`.

The expiry deletes the file only when `Offboarding` allows the school's status. For a Pending Deletion school, the export is marked `expired` but its ZIP stays in the school's storage. It contains staff names, emails and phones, and the audit log. It is removed only if a deletion later completes. If the deletion is rejected, or waits on EV-01, it can stay for a long time while the record says "expired".

**Fix:** use purpose `Deletion` for Pending Deletion schools here, or delete the file through `FileStore` without opening the school database. Record the deletion as §19.1 requires.

### S13-9 (NIT): download token hashing and IP hashing do not follow the project's keyed-hash pattern

**Location:** `ExportDownloads.php:62,79`; `ExportDownloadController.php:27`.

The token is stored as unkeyed `sha256`. That is acceptable at about 285 bits of entropy, but activation and reset links use `Keyed::hash(purpose, …)`. The IP is HMAC-ed with `app.key`, which reuses the encryption key. Use `Keyed::hash('export_download', $token)` and `Keyed::ip()` for consistency and key separation.

### S13-10 (NIT): CSV formula neutralisation is narrower than OWASP's

**Location:** `app/Support/Reporting/Writers/CsvWriter.php:45`.

Only the first character is checked. Cells that start with whitespace or a newline followed by `=`, `+`, `-` or `@` are left as they are, and some spreadsheet importers trim leading whitespace. Also, every negative number gets a `'`, which changes machine-readable values without saying so in the manifest.

**Fix:**
- Match `^[\s]*[=+\-@\t\r\n]`.
- Optionally exempt cells that are strictly numeric (`^-?\d+(\.\d+)?$`).
- State the rule in `manifest.json` so a data importer can reverse it.

### S13-11 (NIT): no throttling of school-side actions on the offboarding page

**Location:** `Livewire/School/OffboardingPage.php` (`requestExport`, `requestCancellation`, `withdrawCancellation`).

Only one structured export can be queued at a time. But each run builds every dataset in memory (P13-F6), and request/withdraw can be repeated without limit, which floods the notices and the history. Add a per-user `RateLimiter`, for example 5 per hour for exports and 10 per hour for cancellation actions.

### S13-12 (INFO): manual export expiry forgets snapshots but does not prune them

**Location:** `infra/backup/lib/downloads.sh:146`, together with `dump.sh:186` (prune runs weekly).

After `expire-exports`, the data can stay in the repository's pack files for up to 7 days. ADR 0018 §9 says it is "removed from the repository". Either run `restic prune` after forgetting manual exports, or state the up-to-7-day lag in the runbook and the ADR.

### S13-13 (INFO, AfroLandTech confirmation): what `Offboarding` access covers

`ResolutionPurpose::Offboarding` (and therefore `SchoolScope`) lets these schools sign in, reset passwords, use activation links, reach the offboarding page and take the full structured export:

- a school suspended for **non-payment** (§13.5);
- an **Archived** school.

This matches §9.10.5 ("available on request") and D-24, and it is reasonable. Please confirm that a non-payment suspension is meant to keep the full structured export (data portability), and not only subscription viewing and payment.

### S13-14 (INFO): missing negative tests

Add tests for the following:
- A suppressed (legal hold or investigation) notice never appears in the HTTP or Livewire render of `school/offboarding`. Today this is checked only at model level.
- A school withdrawing a platform-initiated cancellation is refused (S13-2).
- Downloads of non-manual exports, by non-requesters, or for Deleted schools are refused (S13-1).
- A staged bundle is deleted after a checksum failure (S13-5).

### Privacy note (no finding)

The structured export currently contains:
- staff accounts: name, username, email, phone, status;
- roles and assignments;
- settings and document numbering;
- the set-up checklist;
- the school audit log (actor display, action, subject, reason);
- file metadata.

It contains no students or minors yet. Prompts that add student, welfare, health or discipline tables to `StructuredDatasets` must get a privacy review before they do. `data-privacy` and §18.1 apply: an explicit column list, no health or welfare data unless AfroLandTech confirms it is part of the school's data-portability right, and the download audited as a sensitive read (already the case). `export.data` is MFA and sensitive (`MS`), which is appropriate.

## Closure tracking

| ID | Severity | Owner | Status |
|---|---|---|---|
| S13-1 | High | backend-engineer + AfroLandTech decision | Open |
| S13-2 | Medium | backend-engineer | Open |
| S13-3 | Low | devops / backend | Open |
| S13-4 | Low | devops | Open |
| S13-5 | Low | backend-engineer | Open |
| S13-6 | Low | backend-engineer | Open |
| S13-7 | Low | backend-engineer / devops | Open |
| S13-8 | Low | backend-engineer | Open |
| S13-9 – S13-11 | Nit | backend-engineer | Open |
| S13-12 – S13-14 | Info | devops / AfroLandTech / QA | Open |
