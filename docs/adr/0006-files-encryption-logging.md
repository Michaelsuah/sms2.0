# ADR 0006 — File storage, sensitive-field encryption, request IDs and log redaction

- Status: Accepted
- Approved by: chief-architect, 26 November 2026 (review: docs/reviews/prompt-04-architecture-review.md)
- **Type:** implementation recommendation. It is not a product decision and changes no confirmed decision (D-01…D-71).
- **Date:** 26 November 2026 (Prompt 04, tasks 3, 9, 10)
- **Architecture:** §10.11.4 (file metadata), §18.3 ("secure file access"), §18.5 (encryption, key management), §24 (logging, privacy: no personal data in URLs), §29.A.6 (file storage abstraction)
- **Requirements:** SEC-01, SEC-10, TEN-05 (storage-path part; isolation tests in Prompt 05)

## File storage

| # | Choice | Reason |
|---|---|---|
| F1 | `App\Support\Files\FileStore` is the only way to store and hand out files. `put()` stores in the **current context**: the resolved school's DB and path when a school is resolved, otherwise the platform; a platform file stored inside a school request must pass `platformFile: true`. A disk that is `public`, has public visibility or a URL is refused. Bytes go to the private disk (`local`, `storage/app/private`); metadata goes to `file_objects` (central DB for platform files, school DB for school files) | No binary columns in MySQL (§10.11.4, CLAUDE.md rule 5) |
| F2 | Path convention `{tenant|central}/{module}/{yyyy}/{mm}/{ulid}.{ext}`. The first segment is the school's tenant key or the literal `central`, which no tenant key may take. Module, extension and ID are validated (no traversal, no personal data in a path) | The path shows whose file it is; Prompt 05 can prove cross-school access fails |
| F3 | Metadata: owner type/ID, permissions key, SHA-256 checksum (hex `CHAR(64)`), size, MIME detected from the bytes, extension, lifecycle state (`active`, `archived`, `deleted`), retention class, creator. The checksum is verified on every read | Prompt 04 field list; `docs/database/data-ownership.md` §6.2 |
| F4 | Downloads only through `FileStore::temporaryUrl()`: a signed route `files.download` (`/files/{scope}/{file}/{user}`) valid 5 minutes by default and never longer than `alt.files.signed_url_max_ttl_seconds` (300). The controller requires the signed-in user to be the user named in the link, the scope to be `central` or the resolved school, and the file to be Active; otherwise 404. Every download is audited as a sensitive read and carries `Content-Security-Policy: sandbox; default-src 'none'`. Laravel's own local-disk route (`serve`) is switched off | §18.3, §18.7 "signed expiring file URLs", Prompt 04 §10. Throttled (60/min) |
| F5 | **Open for Prompt 07:** the download does not yet check the file's permissions key against the user's permissions; today the caller authorizes before issuing the link | Authorization (role + permission + scope + feature) is Prompt 07's model; the gap is recorded, not hidden |
| F7 | **Partial until Prompt 05:** the school-file download path (tenant metadata lookup) cannot be exercised until school databases are migrated; only its refusal paths are tested. Files are read into memory for checksum verification; streaming with an incremental checksum is for Prompt 31 (learning materials, recordings) | Code review N6, security review S-13 |
| F6 | Malware scanning, upload validation and size limits per type come with the scanner adapter (§10.11.12, Prompts 31/40) | Not part of the Phase 0 skeleton |

## Sensitive-field encryption (§18.5, SEC-01)

| # | Choice | Reason |
|---|---|---|
| E1 | Casts `SensitiveEncrypted` (string) and `SensitiveEncryptedArray` (JSON) for MFA/TOTP secrets and recovery codes, identity document numbers and payment details. Columns are `TEXT` | §18.5 "encryption … for sensitive fields (identity documents, payment details, MFA secrets)" |
| E2 | They use their own key, `ALT_FIELD_ENCRYPTION_KEY` (AES-256-GCM), separate from `APP_KEY`, with `ALT_FIELD_ENCRYPTION_PREVIOUS_KEYS` for decryption during a rotation. The encrypter refuses to run without a key or with a key equal to `APP_KEY` | §18.5 key management: keys outside the repository and outside backups, rotated on schedule and on staff departure. A leaked cookie/session key does not expose these fields |
| E3 | Local: `make init` writes a random key into the git-ignored local environment file (and appends one to an existing file that lacks it, never replacing a set key). Tests generate a fresh key per run. **No key is committed** (tested). Staging/production keys are held outside the server's backups (Prompts 11, 38, 43); named key holders are EV-26 | Never invent who holds keys |
| E4 | Enforcement: `tests/Arch/SensitiveFieldsTest.php` fails if a model attribute whose name matches `alt.encryption.sensitive_column_patterns` does not use one of these casts, or if a migration declares such a column as anything but TEXT | The models for MFA (Prompt 06), identity documents (Prompt 16) and payment details (Prompt 26) do not exist yet; the rule binds them when they are added |
| E5 | Re-encryption job on rotation, key custody and rotation schedule: Prompt 38 | Prompt 04 §10 |

## Request IDs and logs

| # | Choice | Reason |
|---|---|---|
| L1 | `AssignRequestId` (first global middleware) creates a ULID per request, ignores any client `X-Request-Id`, shares it with every log line and returns it in `X-Request-Id` | Correlation without trusting client input |
| L2 | New `json` log channel (JSON lines, `storage/logs/laravel.json.log`), the default stack channel (`LOG_STACK=json` in `.env.example`) | §24 "logging sufficient to reconstruct what happened" |
| L3 | Every log channel (including slack and papertrail) has the `RedactPersonalData` tap, which runs before message placeholders are filled. A key is redacted when its snake_case name is in `alt.logging.redact_keys`, contains a stem in `redact_stems` (password, secret, token, phone, email, birth, address, …) or ends with `_name`. Models, collections, JSON-serialisable values and other objects are converted to arrays and redacted, never written out as they are. Proven through the real `json` channel (`tests/Feature/Foundation/LogRedactionWiringTest.php`) | §24 privacy; Prompt 04 task 9; security review S-1, S-2, S-9; code review N7, N9 |
| L4 | **Known gap (Prompt 38):** free text in a log *message* and exception messages are not parsed. A `QueryException` message contains the bound values (for example a duplicate e-mail address), so these can reach the log. Code must pass personal data as context, never in the message; Prompt 38 adds scrubbing of query bindings | Code review N8, security review S-3. Recorded, not hidden |
