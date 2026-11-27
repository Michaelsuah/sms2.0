# Prompt 04: Independent security and privacy review (application foundations)

- **Reviewer:** security-engineer (independent review, governance rule 9)
- **Date:** 2026-11-26
- **Scope:** `git diff main...prompt/04-application-foundation` (commit `0bc1e92`), 141 files
- **Spec:** `planning/prompts/PROMPT_04_APPLICATION_FOUNDATION.md` §10:
  - audit is append-only, with redaction
  - signed URLs expire within 5 minutes and are single-tenant
  - no PII in logs or URLs
  - no stack traces when `APP_DEBUG=false`
- **ADRs:** 0005, 0006, 0007
- **Requirements:** AUD-01, IR-03, SEC-01, SEC-08, SEC-09, SEC-10, PUB-05, PUB-08 (arch-rule part), RPT-13
- **Architecture:** §18.1, §18.2, §18.3, §18.4, §18.5 (Table 89), §18.6, §18.7, §24 (Table 98), §24.1 (Table 99), §9.10.4, §15.10, §17.4, §30.3
- **Method:**
  - **Code review.** I read every file under `app/Support/**`, the config, migration, route, view and compose changes, the test files and the ADRs. I did not read `.env`, `docker/secrets/*` or the MySQL root account, and a hook correctly blocked the attempt that would have used the root secret.
  - **Probes.** I ran two throwaway probe scripts in the running dev `app` container, piped in on stdin, so nothing was written to the repository. One tested the Redactor and the log-processor order. The other tested exception rendering.
  - **Tests.** I ran `php artisan test tests/Acceptance/Prompt04 tests/Arch tests/Unit/Support` in the test stack (`compose.yaml` + `compose.test.yaml`). Result: **173 passed (1579 assertions)**.
  - **Scanners.** I ran `scripts/scan.sh gitleaks`: the positive control was detected, 17 commits were scanned and no leaks were found. I ran `composer audit` in the app container: no advisories. Library versions: dompdf v3.1.6, openspout v5.15.4. `package.json` did not change, so I did not re-run npm audit. I did not re-run Trivy.
  - **Not verified.** I could not confirm the app-user grants or the trigger definers on the live MySQL without root. Those statements come from `docker/mysql/02-app-user.sh` and ADR 0005 A4.

## Verdict

**Pass with conditions: 1 blocking finding (S-1). Prompt 04 can be marked Passed once S-1 is fixed and covered by a test.**

The four §10 requirements are met in substance, with one exception: "No PII in logs" has a bypass (S-1). The key-list redactor skips any object that implements `Stringable`. Every Eloquent model does, so a model passed as log context is written to the JSON log in full. My probe confirmed this.

Verified as correct:

- **Append-only audit has three layers.**
  - The model throws on save-after-create, `update`, `delete` and `forceDelete`.
  - `AppendOnlyBuilder` throws on bulk `update`, `upsert`, `increment`/`decrement`, `delete` and `truncate`. Because `performUpdate` goes through `newModelQuery()`, `saveQuietly` and `withoutEvents` still hit the builder throw.
  - MySQL `BEFORE UPDATE` and `BEFORE DELETE` triggers raise `SQLSTATE 45000`, which also blocks `toBase()->update()` and `DB::table()`.
  - No route updates or deletes audit rows (tested).
  - School-domain events fail closed when no school is resolved.
- **Log placeholder order is correct on tapped channels.** The processor order is `ContextLogProcessor > RedactingProcessor > PsrLogMessageProcessor` on `single` and `stderr`, and `ContextLogProcessor > RedactingProcessor` on `json` (probed). So redaction runs before message placeholders are filled. The shared context (`Log::shareContext`) and Laravel `Context` are redacted as well.
- **`X-Request-Id` cannot be set by the client.** It is always a server ULID, a client value is ignored, and this is tested.
- **problem+json has no internals, even with `APP_DEBUG=true`.** There is no class, message, file or trace. Only `Retry-After`, `Allow` and `WWW-Authenticate` headers are passed through. The HTML 500 page with `APP_DEBUG=false` shows only the friendly text and the `ERR-` reference. `HttpResponseException` keeps its own response (probed: 302 passes through).
- **Signed download route:**
  - It has `signed` and `throttle:60,1` middleware.
  - The TTL defaults to 300 s and anything longer is refused.
  - The link is bound to scope, file and user. A wrong user, wrong school, missing user, or an Archived or Deleted file all return 404. A bad or expired signature returns 403 before any lookup, so status codes cannot be used to enumerate files.
  - Downloads are `attachment` with `nosniff` and `private, no-store`, and each one is audited as a sensitive read *before* bytes are returned. The response fails closed if the audit fails.
  - The checksum is verified on every read.
  - Laravel's local-disk `serve` is off (tested).
- **`StoragePath` and `TenantKey` validation:**
  - Module, extension and ULID are regex-anchored, so no traversal and no personal data can get into a path.
  - Tenant keys are path-safe and `central` is reserved.
  - The school scope is re-derived from the stored path and compared with the resolved school.
- **Idempotency:**
  - Uniqueness on `(scope, key)` is enforced by the database.
  - The scope includes the user.
  - Requests are compared with a constant-time comparison of the request hash.
  - 5xx responses are released and not stored.
  - Only `Content-Type` is replayed, never `Set-Cookie`.
  - Response headers and body are stored with an `encrypted` cast.
  - Expired keys are pruned.
- **Sensitive-field encryption:**
  - It uses its own key, `ALT_FIELD_ENCRYPTION_KEY` (AES-256-GCM).
  - It refuses to run without a key or with a key equal to `APP_KEY`.
  - An invalid base64 key fails closed, because the Encrypter rejects the key length.
  - Previous keys are supported for decryption.
  - Tests use a fresh random key, no key is committed (test plus a clean Gitleaks run), and `.env` is git-ignored.
  - `bin/init-local.sh` writes the key under `umask 077`, never prints it, and never replaces a key that is already set.
- **dompdf** runs with remote resources, PHP and JavaScript disabled and a chroot on `resources/views/reports`. The Blade view escapes all content (`{{ }}`).
- **`PublicationReader`** returns only `published` rows as readonly `PublishedItem` values, without the approver. `Publisher` writes the publication and its audit event in the same central transaction.

## Blocking

### S-1: The log and audit redactor passes Stringable and JsonSerializable objects through unredacted, including every Eloquent model (HIGH, BLOCKING)

- **Where:** `app/Support/Logging/Redactor.php:43`
- **Requirements:** Prompt 04 §10 "No PII in logs", SEC-10, §24 (Table 98) "Privacy & Data Minimization", AUD-01 (redacted `before`/`after`)

```php
} elseif (is_object($value) && ! $value instanceof \Stringable) {
```

**Failure scenario.** PHP 8 makes every class with `__toString()` implicitly `Stringable`, and `Illuminate\Database\Eloquent\Model` has one. So `Log::info('Guardian updated', ['guardian' => $guardian])` skips redaction completely. `JsonFormatter` (the default `json` channel) then normalises the model through `jsonSerialize()` and writes every visible attribute: name, phone, email, date of birth, address. The same applies to any other `Stringable`, `JsonSerializable` or `Arrayable` value object (DTOs, Collections), and to a model nested inside an audit `before`/`after` array. The `array` cast JSON-encodes it in full.

**Probe evidence.** I passed a `User` with name, email and phone. The output was `{"name":"Jane Doe","email":"j@x.test","phone":"0770"}`, unchanged.

This is the most common way Laravel code puts data into a log context, so the Prompt 04 control fails open for normal use.

**Fix:**
1. Keep only `Throwable` (and `Stringable` values that are not `Arrayable`, `JsonSerializable` or a Model) as they are.
2. Convert `Arrayable` with `toArray()`, `JsonSerializable` with `jsonSerialize()` (then recurse), and `Model` with `attributesToArray()`, then redact the result.
3. Convert any other object with public properties through `get_object_vars()` as today.
4. Add negative tests in `tests/Unit/Support/RedactorTest.php` for: a Model, a Collection of Models, a `JsonSerializable` DTO, and a Model inside an audit `after` snapshot. Also add an end-to-end test that writes to the `json` channel and asserts that the raw log line does not contain the value.

## Non-blocking

### S-2: Redaction matches exact key names only, so composite and camelCase keys escape (MEDIUM, NON-BLOCKING)

- **Where:** `app/Support/Logging/Redactor.php:51-54`, `config/alt.php:66-74`
- **Requirements:** SEC-10, §24

`normalise()` lower-cases the key and maps `-` and space to `_`. `isset()` then needs an exact hit. My probe found these keys unredacted:

- `guardian_phone`
- `phoneNumber` (normalises to `phonenumber`, which is not `phone_number`)
- `student_name`
- `name`
- `ip_address`

Also missing from the list: `email_address`, `mobile_number`, `user_agent`, `ip`, `guardian_email`, `mother_phone`, `parent_phone`, and most `*_name` and `*_phone` fields that Prompts 06 and 16 will add.

**Fix:**
- Split camelCase before normalising.
- Match on suffix tokens as well as exact keys. For example, redact any key whose last token is `phone`, `msisdn`, `email`, `dob`, `name`, `address`, `password`, `token` or `secret`.
- Keep an explicit allow-list for safe keys such as `module_name` and `file_name` if needed.
- Add data-provider tests for the composite forms.

Do this before Prompt 06 adds identities.

### S-3: Exception messages and the log message itself are not redacted, and `QueryException` carries bound values (MEDIUM, NON-BLOCKING)

- **Where:** `app/Support/Errors/FriendlyErrors.php:34-37` (report context), `app/Support/Logging/RedactingProcessor.php:17-20`
- **Requirements:** SEC-10, §24

`Throwable` is kept as an object (correctly, for the trace), but its message is written verbatim. `Illuminate\Database\QueryException::getMessage()` interpolates bindings. A failed `insert into guardians (name, phone, …) values ('Jane Doe', '0770…', …)` therefore writes the personal values into `laravel.json.log`. ADR 0006 L3 already accepts that free-text messages are not parsed. It does not cover this framework-generated case.

**Fix (by Prompt 38 at the latest, sooner if Prompt 06 or 16 logs DB errors):** in `RedactingProcessor` (or a `reportable()`), replace a `QueryException` in context with a sanitised copy that keeps the SQL with `?` placeholders and the error code but drops the bindings. Make sure `zend.exception_ignore_args=On` is set in `docker/php/php.ini`. It is not set today, and the production image default should be confirmed. Test: a forced unique-key violation on a row with a phone value must not log the value.

### S-4: The audit `before`/`after` redaction list conflicts with the correction-history requirement (MEDIUM, NON-BLOCKING, needs an AfroLandTech or chief-architect decision)

- **Where:** `app/Support/Audit/AuditLogger.php:81-82`
- **Architecture:** §18.5 (Table 89) "Academic record corrections: full correction history with previous and new values, reason, approver"; maker-checker "learner identity merge/correction"; §18.2 "record edits"; §24 Auditability

The audit uses the same key list as the logs. A correction of a learner's `first_name`, `last_name` or `date_of_birth` is therefore stored as `[REDACTED] → [REDACTED]`. That cannot reconstruct "previous and new values" or support a disputed correction. Hiding secrets (password, token, MFA) in the audit is right. Hiding the personal fields of the very record being corrected defeats the purpose of the audit.

**Fix:**
- Give audit snapshots their own list that covers only credentials and secrets.
- Store the personal values that remain either in clear, in the school's access-controlled audit table, or encrypted with `FieldEncrypter`.
- Record the choice in an ADR.

This is a product-level privacy/auditability trade-off, so log it in `docs/decisions/open-questions.md` rather than deciding it silently.

### S-5: IP and user-agent hashes use `APP_KEY`, with no domain separation and no way to survive a key rotation (MEDIUM, NON-BLOCKING)

- **Where:** `app/Support/Audit/AuditLogger.php:119-126`
- **Architecture:** §18.5 "Key management … rotated on a schedule and on staff departure", SEC-10, §24 Auditability

Three problems:

1. `APP_KEY` must be rotated, and §18.5 requires rotation on staff departure. After a rotation, every historical `ip_hash` and `user_agent_hash` stops matching new events. Forensic correlation ("same address as the earlier failed logins") is lost exactly when an incident is being investigated.
2. The same secret signs cookies and sessions. Anyone who holds `APP_KEY`, which is every app host and every operator with `.env`, can brute-force the whole IPv4 space (2³² HMACs) in minutes. So the hash is pseudonymisation only against people who do not have the key.
3. `(string) config('app.key')` hashes the literal `base64:…` string rather than the decoded key. This is harmless, but it shows the key was not meant to be used for this.

**Fix:**
- Add a dedicated `ALT_AUDIT_HASH_KEY`, held like the field key: outside the repo and outside backups, and in the test bootstrap.
- Add a `hash_key_id` column, so rotation keeps old hashes interpretable.
- Optionally truncate IPv6 to /64 before hashing.
- Test: rotating `APP_KEY` does not change `ip_hash`.

### S-6: The database layer of append-only can be removed by the runtime DB user, and the migration `down()` deletes the legally retained audit history (MEDIUM, NON-BLOCKING)

- **Where:**
  - `database/migrations/central/2026_11_26_000001_create_audit_events_table.php:17-20`
  - `database/migrations/tenant/2026_11_26_000001_create_audit_events_table.php:17-20`
  - `app/Support/Audit/AuditEventsTable.php:51-64`
  - `docker/mysql/02-app-user.sh` (`GRANT ALL`)
  - `compose.yaml:67-69`
- **Architecture:** §9.10.4 Category 2, §18.1 "Platform-wide audit", AUD-01 "tamper resistance"

**(a) Privileges.** The app user holds `ALL` on `alt_central` and `alt_tenant_%`, which includes `TRIGGER`, `DROP` and `DELETE`. SQL injection or a compromised app can run `DROP TRIGGER audit_events_no_delete` and then `DELETE` or `TRUNCATE`. PDO MySQL with emulated prepares even allows stacked statements. ADR 0005 A4 records this honestly and defers the fix to Prompts 38/39. I agree with deferring it. It has to be on the Prompt 39 checklist as a gate, not as an aspiration:

- a separate migration (DDL) user
- a runtime user without `TRIGGER`, `DROP`, `ALTER` or `DELETE` on `audit_events`
- grants made table-level, or `audit_events` moved to a schema where the runtime user has `INSERT` and `SELECT` only

**(b) `--log-bin-trust-function-creators=ON`.** This is a server-wide relaxation. With it, any account holding `CREATE ROUTINE` or `TRIGGER` can create stored programs without `SUPER` while binary logging is on. The alternative, running migrations as a `SUPER` account, is worse, so the setting is acceptable here: MySQL 8.4 uses row-based binlogs, and the binlog is used for point-in-time recovery only. Two conditions:

- (i) Prompt 39 confirms `binlog_format=ROW` in production.
- (ii) Check whether the variable is deprecated in the MySQL 8.4 line before relying on it in production. I could not verify this offline.

Once (a) is in place, only the migration user can create triggers, and the risk this setting adds goes away.

**(c) Rollback deletes the history.** `down()` drops the table. In any non-local environment, `php artisan migrate:rollback` or `migrate:refresh` deletes all audit history, and so would a future per-school rollback command from Prompt 05. That is Category 2 data that must not be deleted until EV-01 is answered.

**Fix for (c), now and cheaply:**
- Make `down()` throw unless `app()->environment('local', 'testing')`.
- Add a test that rollback in `production` refuses.

### S-7: The idempotency scope is not unique across user types, and the request hash ignores the query string (MEDIUM, NON-BLOCKING; fix before Prompt 06)

- **Where:** `app/Support/Idempotency/RequireIdempotencyKey.php:42-44`
- **Requirements:** IR-03, §18.4 "tenant-scoped API access"

The scope is `'http:'.$user->getAuthIdentifier().':'.METHOD.' '.route`. Prompt 06 redesigns identities across domains (platform staff, governance officers, school users, guardians), each possibly with its own guard and table. Two principals with the same numeric or string ID would then share a scope in the central table. If one of them sends the same client-chosen key, method, route and body, they receive the other principal's stored response body. That is cross-user data disclosure. Keys are client-chosen and only 8 characters long at minimum, so collisions such as `12345678` are realistic.

Separately, the hash covers `method + path + body` but not the query string. `POST /api/x?school=a` and `?school=b` with the same body replay each other instead of returning 409.

**Fix:**
- Use the scope `http:{guard}:{$user->getMorphClass()}:{id}:{METHOD route}`, plus the tenant key when the central table is used for a tenant-facing route.
- Hash `method + full URI including the sorted query + Content-Type + body`.
- Tests: two users of different classes with the same ID do not replay each other, and different query strings give 409.

### S-8: Replays skip authorization, and stored 4xx results are replayed for 24 hours (LOW, NON-BLOCKING)

- **Where:** `app/Support/Idempotency/RequireIdempotencyKey.php:48-79`
- **Requirements:** IR-03, §18.5 "Permission-scoped access … on every request"

A replay returns the stored body without running the controller, so policy and feature-state checks are skipped. If a user's permission is revoked, they can still read the stored 2xx body for up to `ttl_hours` (24 h) by replaying.

Also, every non-5xx status is stored. A transient `401`, `403`, `409`, `423` or `429` (rate limit) is therefore replayed for 24 hours, and the client can never succeed with that key.

**Fix:**
- Document and enforce in a test that `idempotent` runs after `auth` and the route's `can:` and feature middleware.
- Do not store `401`, `403`, `408`, `409`, `423` or `429`.
- In Prompt 07, consider re-checking the route's permission on replay.

### S-9: The `slack` and `papertrail` channels have no redaction tap, and in a stack their placeholder processor runs before redaction (LOW, NON-BLOCKING)

- **Where:** `config/logging.php:98-117`
- **Requirements:** SEC-10

Both channels lack `RedactPersonalData`. Using `Log::channel('slack')` directly sends unredacted context to a third party. Inside a stack, Laravel merges the sub-channels' processors in order. With `LOG_STACK=slack,json`, slack's `PsrLogMessageProcessor` runs *before* json's `RedactingProcessor`. Placeholders are then filled from unredacted context, and the PII ends up in the message text of every handler, including the local JSON log. This is not reachable with today's `.env.example` (`LOG_STACK=json`), but a single environment change makes it fail open.

**Fix:**
- Add the tap to every channel except `null`.
- Add an arch or config test that asserts each channel in `logging.channels` (except `null` and `emergency`) has the tap.
- Add a test that `LOG_STACK=papertrail,json` still redacts.

### S-10: The formula-injection guard does not cover the header rows, and it changes data visibly in both formats (LOW, NON-BLOCKING)

- **Where:** `app/Support/Reporting/Filters/SpreadsheetFormulaGuard.php:19-21`, `app/Support/Reporting/Writers/XlsxWriter.php:31-36`
- **Requirements:** RPT-13, §18.5 "output encoding"

**Coverage gap.** Only `rows` pass through the guard. The XLSX title, the four header lines and the column headings are written raw. That includes `Generated by`, the user's display name, which the user controls. OpenSpout writes PHP strings as string-typed cells, so Excel does not evaluate `=…` on open. The practical risk today is therefore low. It becomes real if a CSV writer is added, or a user edits and re-saves the sheet.

**Data changes.** The guard prefixes a literal apostrophe, which shows in the cell (it is not Excel's hidden quote prefix). It also runs for PDF. Legitimate values such as `-5`, phone numbers `+231…` and `@handle` are altered in both formats.

**Fix:**
- Apply the guard inside `XlsxWriter` to every string cell, including the title, headers and columns.
- Use OpenSpout's `quotePrefix` cell style instead of a literal apostrophe.
- Skip the guard for PDF.
- Also handle leading whitespace before a trigger character, and full-width `＝` and `＋`.

### S-11: The D-59 fail-closed check depends on a flag the caller sets (LOW, NON-BLOCKING; track to Prompt 34)

- **Where:** `app/Support/Reporting/ReportOutput.php:47-49`, `app/Support/Reporting/ReportContext.php:24`
- **Architecture:** §24.1 "small-count suppression", RPT-13, D-59

`aboveSchoolLevel` defaults to `false`, and an export with `tenant === null` (central) is accepted without suppression unless the caller remembers to set the flag. A governance multi-school export from Prompts 30–34 that forgets the flag would leave the platform unsuppressed.

**Fix:**
- Make the level an explicit required enum (`School`, `District`, `County`, `National`, `Platform`).
- Treat anything other than `School`, or any governance-domain caller, as above school level.
- Add a test that a context without a tenant and without an explicit `Platform` level is refused.

### S-12: A reference number is shown for `abort(500)` and other 5xx HttpExceptions that are never logged (LOW, NON-BLOCKING)

- **Where:** `app/Support/Errors/FriendlyErrors.php:50-54, 72-77`
- **Requirements:** SEC-09, §30.3 "log the detail"

`HttpException` is in Laravel's `internalDontReport`. For `abort(500, …)`, which I probed, the user gets `ERR-…` in the problem+json or the HTML page, but no log entry carries that reference. Support cannot find it.

**Fix:** call `report($e)` for 5xx `HttpExceptionInterface` (for example by `stopIgnoring(HttpException::class)` filtered to status ≥ 500), or do not show a reference when nothing was reported. Test: `abort(500)` produces a log line with the same reference.

### S-13: Download hardening (LOW, NON-BLOCKING)

- **Where:** `app/Support/Files/DownloadFileController.php:40-54`, `app/Support/Files/FileStore.php:129-132`, `config/alt.php:40`
- **Architecture:** §18.3 "Secure file access", §18.7

1. **Memory.** The whole file is loaded into PHP memory (`response($contents)`). With a 50 MB upload limit and `memory_limit=512M`, a few parallel downloads exhaust a worker. That is a denial-of-service risk on the single KVM 4 host (D-05). Use a `StreamedResponse` that hashes while streaming and aborts on a mismatch.
2. **Headers.** Add `Content-Security-Policy: sandbox; default-src 'none'` and `Referrer-Policy: no-referrer`. The MIME type comes from `finfo` and can be `text/html` or `image/svg+xml`. `attachment` plus `nosniff` already covers modern browsers, so this is defence in depth.
3. **Disk.** `alt.files.disk` comes from `ALT_FILES_DISK`. Setting it to `public` would put private files under the `/storage` symlink. `FileStore::disk()` should refuse a disk that has `visibility=public`, a `url`, or `serve=true`. Add a test.
4. **Permissions key at download.** It is not checked yet (ADR 0006 F5, Prompt 07), so a link stays usable for up to 5 minutes after access is revoked. This is accepted while the TTL is 5 minutes. Keep it on Prompt 07's acceptance list.

### S-14: The public-controller arch rule can be bypassed with container string IDs and helpers, and it does not cover Livewire or route closures (LOW, NON-BLOCKING; track to Prompt 33)

- **Where:** `tests/Arch/PublicControllersTest.php:23-55, 76-93`
- **Requirements:** PUB-05, PUB-08, §15.10 "public pages read only from the publication store"

Each of these reaches data without a forbidden qualified name or a `DB::` token:

- `app('db')->table('students')`
- `resolve('cache')`
- `cache()`
- `storage_path()` plus `file_get_contents`
- `\Illuminate\Support\Facades\DB::` (caught), but `use function` and the helpers are not

Public Livewire components (`app/Livewire/Public`, `app/Modules/*/Livewire/Public`) and public closures in `routes/web.php` are not scanned at all.

**Fix (Prompt 33):**
- Forbid the `app(`, `resolve(`, `cache(`, `DB(`, `storage_path(` and `config(` helpers in those directories.
- Add the Livewire public directories.
- Forbid closures on routes named `public.*`.

The reader itself is correct: only published rows, no approver. `Publisher` has no payload allow-list yet; Table 83 classes come in Prompt 33, as recorded in ADR 0007 P4.

### S-15: Information and guidance only (NON-BLOCKING)

- **a. Audit `reason` is free text and not redacted** (`AuditLogger.php:83`). `ReportOutput` writes `title — scope — format` into it (`ReportOutput.php:70`). A report titled with a learner's name puts that name in the audit row. Either document that `reason` must not contain personal data and redact it with a message-level rule, or move the title into a redacted `after` field.
- **b. No context binding in `FieldEncrypter`** (`FieldEncrypter.php:32-40`). A DB-level attacker can move a ciphertext between rows. For example, copying their own MFA secret ciphertext into a victim's row lets them pass MFA as the victim. Prompt 38 should bind `model:column:id` as associated data, or at least include it in the plaintext and check it on decrypt.
- **c. No startup guard against `APP_DEBUG=true` with `APP_ENV=production`.** problem+json is safe either way. HTML would show Laravel's debug page. Add a boot-time refusal, or a `/deploy-readiness` check, in Prompt 43.
- **d. `request()->ip()` and proxies.** No trusted proxies are configured. That is correct for nginx talking FastCGI to the app today. Prompt 39 must set them explicitly if a reverse proxy or CDN is put in front. It must never use `*`, which would let `X-Forwarded-For` spoof the audit `ip_hash`.
- **e. The signed URL contains the user ID and tenant key.** Neither is personal data (SEC-10 satisfied). §18.5 "no internal identifiers in responses" is arguably touched by the user ID. Prompt 06 may want an opaque per-link token in place of the user ID.
- **f. `sensitive_column_patterns`** should gain `tax_id`/`tin`, `mobile_money_number`, `iban` and `account_number` variants when the payment and HR models arrive (Prompts 26 and 29).

## Tracking

| ID | Severity | Blocking | Owner (proposed) | Close by |
|---|---|---|---|---|
| S-1 | HIGH | **Yes** | laravel-backend-engineer | Before Prompt 04 is marked Passed |
| S-2 | MEDIUM | No | laravel-backend-engineer | Before Prompt 06 |
| S-3 | MEDIUM | No | laravel-backend-engineer | Prompt 06, or Prompt 38 at the latest |
| S-4 | MEDIUM | No (decision) | chief-architect, then AfroLandTech via open-questions | Before Prompt 10/16 correction history |
| S-5 | MEDIUM | No | laravel-backend-engineer | Before Prompt 06 (login audit) |
| S-6 | MEDIUM | No | (c) laravel-backend-engineer now; (a)/(b) devops at Prompt 39 | (c) before Prompt 05; (a)/(b) Prompt 39 gate |
| S-7 | MEDIUM | No | laravel-backend-engineer | Before Prompt 06 |
| S-8 | LOW | No | laravel-backend-engineer | Prompt 07 |
| S-9 | LOW | No | laravel-backend-engineer | Before Prompt 05 |
| S-10 | LOW | No | laravel-backend-engineer | Before the first real export |
| S-11 | LOW | No | laravel-backend-engineer | Prompt 34 |
| S-12 | LOW | No | laravel-backend-engineer | Before Prompt 09 |
| S-13 | LOW | No | laravel-backend-engineer | Prompt 31 (upload adapter); item 4 at Prompt 07 |
| S-14 | LOW | No | laravel-backend-engineer | Prompt 33 |
| S-15 | INFO | No | as noted | as noted |

None of these findings needs an invented price, provider term, legal answer or approval. Only S-4 needs an AfroLandTech decision (privacy versus correction history), and it should be written to `docs/decisions/open-questions.md` by the prompt owner.

## Re-verification (076b160)

- **Date:** 2026-11-26
- **Scope:** `git diff 0bc1e92..076b160` (54 files)
- **Method:**
  - **Code review.** I read the diff of every changed file under `app/Support/**`, plus `config/alt.php`, `config/logging.php`, `FoundationServiceProvider`, the error view, the new and changed tests, ADRs 0005 and 0006, and Q-096.
  - **Probe.** I ran a throwaway probe in the dev `app` container at `HEAD = 076b160`, piped in on stdin, so nothing was written to the repository. It covered the log Redactor, the audit Redactor contextual binding, and the tap on every channel.
  - **Tests.** I ran `php artisan test tests/Acceptance/Prompt04 tests/Arch tests/Unit/Support tests/Feature/Foundation` in the test stack: **212 passed (2173 assertions)**. I then took the stack down and confirmed 0 containers were left.
  - I did not read the environment file or any secrets.

### Updated verdict

**Pass. No blocking findings remain.** S-1 is closed, and its regression tests run in the suite. The remaining items are deferred non-blocking findings, each recorded in an ADR with a target prompt.

### Status per finding

| ID | Status | Evidence |
|---|---|---|
| S-1 (HIGH, blocking) | **Closed** | `Redactor::redactValue()` (`app/Support/Logging/Redactor.php`): Arrayable (models, collections) values go through `toArray()` and are redacted. JsonSerializable values go through `jsonSerialize()` and are redacted. Any other object, including a Stringable DTO, keeps only its public properties, redacted. Only Throwable, DateTime and enum values pass through as they are. Probe: a `User` with name, email and phone, a Collection of it, and a Stringable DTO with `guardianPhone` all came out `[REDACTED]`. Tests: `tests/Feature/Foundation/LogRedactionWiringTest.php` (the raw `json` channel line contains no value) and `tests/Unit/Support/RedactorTest.php` |
| S-2 | **Closed** | camelCase is converted to snake_case, and keys are matched by exact name, stem (`phone`, `email`, `birth`, `address`, `token`, …) and suffix (`_name`, `_names`). Probe: `guardian_phone`, `phoneNumber`, `studentName`, `ip_address`, `IPAddress` and `DOB` were all redacted. The error is towards over-redaction (for example `file_name`), which is the safe direction |
| S-3 | **Deferred, accepted** | Recorded as ADR 0006 L4, target Prompt 38. Still open: `QueryException` bindings and message text, and `zend.exception_ignore_args`. Track to closure in Prompt 38 |
| S-4 | **Closed for Prompt 04 (decision pending)** | Audit snapshots use their own Redactor through contextual binding (`config('alt.audit.redact_*')`, secrets and the encrypted §18.5 fields only). Probe: `first_name` and `phone` kept, `password` and `mfa_secret` masked. This is recorded as ADR 0005 A7 and raised as Q-096 for AfroLandTech; the default is reversible until AfroLandTech answers |
| S-5 | **Deferred, partly mitigated** | ADR 0005 A5 now notes that rotating `APP_KEY` changes the IP and user-agent hashes, and that the Prompt 38 rotation runbook must say so. The dedicated hash key and the `hash_key_id` column are not adopted. The finding stays open (MEDIUM) and goes to Prompt 38 |
| S-6a | **Deferred, accepted** | ADR 0005 A4 now names the gap: TRUNCATE, DROP TABLE and DROP TRIGGER. It makes the split into a migration user and a runtime user (without TRIGGER, DROP, ALTER or CREATE ROUTINE) mandatory at Prompts 38/39. That must be a gate in Prompt 39 |
| S-6b | **Deferred, accepted with a residual** | ADR 0005 A5 says production needs the same setting. Still not recorded: the Prompt 39 checks for `binlog_format=ROW` and for whether `log_bin_trust_function_creators` is deprecated in MySQL 8.4. Add both to the Prompt 39 runbook |
| S-6c | **Closed** | `AuditEventsTable::drop()` throws, and both migrations' `down()` call it. Test: "a migration rollback never drops the audit table (Category 2)". `migrate:fresh` in tests still wipes, which is correct |
| S-7 | **Closed** | Scope is `http:{user FQCN}:{id}:{METHOD route}`. The hash covers method, the raw request URI with its query string, Content-Type and body. Test: a different query string with the same key returns 409. See R-1 for one residual |
| S-8 | **Closed** | 401, 403, 408, 409, 419, 423, 429 and all 5xx responses are released, not stored (tested). The docblock now requires the middleware to run after authentication and throttling. Re-checking authorization on replay is left to Prompt 07, as suggested. `complete()` now checks ownership (a takeover after the processing timeout cannot be overwritten), and `RunOnce` frees the key when a job is released, both tested. These are useful integrity fixes |
| S-9 | **Closed** | `slack` and `papertrail` have the tap. Probe: all 8 writing channels have `RedactPersonalData`. A test asserts this for every writing channel |
| S-10 | **Closed** | The guard moved into `XlsxWriter::text()` and covers the title, header labels and values, column headings and data cells. PDF is no longer altered. Limiting it to `=` is correct for this writer: I confirmed in `vendor/openspout/openspout/src/Common/Entity/Cell.php:68` that OpenSpout makes a `FormulaCell` only when the first character is `=`, and other strings are written as text cells. (This corrects my original S-10, which wrongly called OpenSpout strings inert.) A new arch test forbids CSV writing outside the reporting service; a future CSV writer must guard `+ - @`, tab and CR as well |
| S-11 | **Closed** | `ReportLevel` is a required enum with no default. `School` requires a tenant, and `Platform` and `AboveSchool` forbid one. `AboveSchool` is refused without D-59 suppression. Tested |
| S-12 | **Closed** | `stopIgnoring(HttpException)` and `dontReportWhen(status < 500)`. A reference is shown only when `shouldReport()` is true. Tests cover `abort(500)`, API 503, and client errors (which are not logged and get no reference). See R-2 |
| S-13 | **Closed (items 2 and 3); items 1 and 4 deferred as planned** | `Content-Security-Policy: sandbox; default-src 'none'` is on downloads (tested). `FileStore::disk()` refuses `public`, `visibility=public` or a configured `url` (tested). Still open: streaming downloads (Prompt 31), the permissions key checked at download (Prompt 07), and `Referrer-Policy: no-referrer` (optional) |
| S-14 | **Closed for Prompt 04** | The scan now flags `app(`, `resolve(`, `cache(`, `storage_path(`, `auth(`, `App::` and `Auth::`, skipping whitespace. Livewire public components and route closures are still not scanned; keep this on Prompt 33 |
| S-15 | Open (information) | No change expected in Prompt 04 |

### New residual observations (non-blocking)

- **R-1 (LOW).** The idempotency `scope` column is still `VARCHAR(191)` (`app/Support/Idempotency/IdempotencyTable.php:17`). A fully qualified user class name, a 26-character ULID and a long API route can exceed 191 characters. Strict mode would then reject the insert, and the request would fail with a 500. Store a SHA-256 of the scope or widen the column before Prompt 06/14 API routes arrive, and add a test with a long route.
- **R-2 (INFO).** Maintenance-mode 503s are now reported, so every request during maintenance writes an error line. Consider excluding the maintenance-mode exception (`PreventRequestsDuringMaintenance`) from reporting and showing no reference for it.
- **R-3 (INFO).** The Redactor drops the contents of objects without public properties (for example `ArrayObject` becomes `{"object":"ArrayObject"}`), and `Arrayable::toArray()` runs model accessors listed in `$appends`. Both are safe, but they can hide diagnostic detail. Acceptable.

### Still open after re-verification (none blocking)

| ID | Close by |
|---|---|
| S-3, S-5 | Prompt 38 |
| S-6a, S-6b (with the `binlog_format` and deprecation checks) | Prompt 39 gate |
| S-8 (re-authorize on replay), S-13 item 4 | Prompt 07 |
| S-13 item 1 (streaming) | Prompt 31 |
| S-14 (Livewire and closures) | Prompt 33 |
| R-1 | Before Prompt 06 |
| S-15, R-2, R-3 | As noted |
