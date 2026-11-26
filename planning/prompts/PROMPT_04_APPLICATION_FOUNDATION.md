# PROMPT 04 — Application foundation: modular structure, audit log, storage, idempotency, money, errors, exports

## 1. Purpose
Build the cross-cutting foundations that every module depends on (§29.A.6 foundations that can never be deactivated), before tenancy and authentication sit on top of them.

## 2. Architecture sections to review
§6, §9.2 and §9.2.1 (placement), §10.6.2 (monetary record rules), §15.10 (publication store), §18.1–§18.5 (audit, encryption), §24 (logging, auditability, financial accuracy), §27 Phase 0 (audit logging foundation; storage abstraction; publication store skeleton), §29.A.6, §30.3 (friendly errors with reference numbers).

## 3. Implementation objectives
- A modular-monolith layout.
- Base model classes for the central and tenant connections. The tenant connection gets wired in Prompt 05.
- An append-only audit logger.
- A file storage abstraction with tenant-scoped paths.
- An idempotency key store.
- A Money value object and currency primitives.
- Error handling that shows users a reference number.
- An export/report output service skeleton (PDF and XLSX), where the D-59 suppression hook will be added in Prompt 34.
- A publication store skeleton.

## 4. Detailed tasks
1. **ADR `0003-module-structure`.**
   - `app/Modules/<Module>/{Models,Actions,Http,Livewire,Policies,Jobs,Events,Listeners,Data,Support}`; shared code in `app/Support`.
   - Module service providers registered through config.
   - Central vs tenant model base classes: `App\Support\Database\CentralModel` (connection `central`) and `TenantModel` (connection `tenant`, resolved in Prompt 05).
   - Rename the default connection to `central`. Move the default `users` migration into `database/migrations/central` for now; Prompt 06 redesigns identities across domains.
2. **Audit log.**
   - `audit_events` in the central DB for platform actions, and a tenant `audit_events` table (created in Prompt 05) for school actions.
   - Fields: id (ULID), occurred_at (UTC), actor type and ID, actor display (snapshot), domain, tenant reference, action, subject type and ID, before and after (JSON, with redaction rules), reason, request ID, IP hash, user agent hash, and `sensitive_read` flag.
   - An `AuditLogger` service with `record()` and `recordRead()`.
   - Append-only enforcement:
     - the model throws on update or delete
     - no update or delete routes
     - the DB user lacks UPDATE and DELETE on audit tables where feasible (document this in the ADR)
   - A retention policy placeholder linked to §9.10.4 Category 2.
3. **Storage abstraction.**
   - `App\Support\Files\FileStore` over Laravel disks.
   - Path convention: `{tenant|central}/{module}/{yyyy}/{mm}/{ulid}.{ext}`.
   - Metadata model fields: owner, permissions key, checksum SHA-256, size, MIME, lifecycle state, retention class.
   - Signed temporary URLs only, bound to tenant and user. No public disk for private files.
   - No binary columns anywhere. Add an arch test that fails on a `binary` or `blob` migration column outside an allow-list (the allow-list is empty).
4. **Idempotency store (IR-03).**
   - Table and service keyed by (scope, key) with request hash, response snapshot, status and expiry.
   - Middleware for API routes that require an `Idempotency-Key`.
   - A helper for jobs and webhooks.
5. **Money and currency.**
   - A `Money` value object: decimal string and ISO currency, using bcmath or `brick/money` (choose by ADR).
   - Supported currencies come from configuration (LRD, USD; §10.6.2).
   - Rounding and precision come from configuration.
   - An `ExchangeRate` value object (from, to, rate, effective_at, entered_by, reference).
   - A `MonetaryRecord` trait/cast that stores the original amount and currency, the rate reference and value, and the converted operating amount. A Phase 1 requirement is that currency fields exist on every monetary record (§27 Phase 1).
6. **Errors.**
   - Exception handler: users see a friendly page or Livewire toast with a reference ID; the details go to the log with that ID.
   - JSON APIs return problem+json without internals (§18.5).
   - The reference ID is printed on the 500 page.
7. **Reporting output skeleton.**
   - A `ReportOutput` service with PDF and XLSX writers (libraries chosen by ADR, e.g. Browsershot or dompdf and PhpSpreadsheet or OpenSpout). Headers: user, scope, generated_at, completeness label.
   - A **mandatory pipeline step** interface `OutputFilter`. The suppression filter is plugged in at Prompt 34. All exports must go through this service, and an arch test forbids direct writer use in modules. Every export and download is audited (§17.4, §18.5 "audit of sensitive reads").
8. **Publication store skeleton (§15.10).** A central `publications` table (type, subject, approved payload JSON, approved_by, approved_at, status) and a read-only `PublicationReader`. Public controllers may only use `PublicationReader`, enforced by an arch test.
9. **Request context.** Request ID middleware, a structured JSON log channel, and log redaction for PII keys (phone, dob, names in specified fields).
10. **Sensitive-field encryption (§18.5, SEC-01).** Encrypted casts for MFA secrets, identity documents and payment details, with keys held outside the repository and outside backups. Prompt 38 completes rotation and key management.
11. **Configuration conventions.** `config/alt.php` for platform-standard values that are not prices (e.g. supported currencies, suppression threshold placeholder 5 = "suppress 1–4", segment sizes 160 and 70). Prices and fees are **never** in config files; they are DB configuration entered by AfroLandTech (Prompts 18 and 26).

## 5. Required Claude Code agents
chief-architect (ADR approval), laravel-backend-engineer (lead), database-architect, security-engineer (audit and redaction review), code-reviewer.

## 6. Required skills
laravel-module-development, mysql-schema-migrations, laravel-security, financial-integrity, secure-documents, pest-testing.

## 7. Required external tools
bcmath or brick/money, a PDF library, an XLSX library, Pest arch tests.

## 8. Expected files and deliverables
`app/Support/{Database,Audit,Files,Idempotency,Money,Errors,Reporting,Publication}/**`, central migrations, `config/alt.php`, ADRs 0003–0006, and unit and arch tests.

## 9. Database changes
Central: `audit_events`, `idempotency_keys`, `file_objects` (central files), `publications`. Tenant equivalents for `audit_events`, `idempotency_keys` and `file_objects` are added as tenant migrations, ready for Prompt 05.

## 10. Security requirements
- Audit is append-only, with redaction applied.
- Signed URLs expire within 5 minutes by default and are single-tenant.
- No PII in logs or URLs.
- Error pages show no stack traces when `APP_DEBUG=false` (test this).

## 11. Tenant isolation requirements
FileStore paths and signed URLs carry the tenant identity. Tests in Prompt 05 will prove that cross-tenant URL use fails. In this prompt, add unit tests asserting that the path prefix includes the tenant key.

## 12. Automated tests
- Audit: update and delete are blocked, and redaction works.
- Idempotency: replaying a request returns the same response, and a different payload with the same key gives 409.
- Money arithmetic and rounding are exact. A property test asserts no float usage, and an arch test forbids `float` in Money.
- Error reference ID appears in the response and in the log.
- Arch tests:
  - no blob columns
  - exports only through `ReportOutput`
  - public controllers only use `PublicationReader`
  - modules extend the base models

## 13. Manual verification
Trigger an exception with `APP_DEBUG=false` and check that the friendly page shows a reference ID.

## 14. Acceptance criteria
- AC1: The module structure ADR is approved by chief-architect.
- AC2: The audit logger is append-only, proven by tests.
- AC3: FileStore with signed URLs works and no binary DB columns exist (arch test).
- AC4: The idempotency store works for HTTP and jobs.
- AC5: The Money and rate primitives store original, rate and converted values. No floats.
- AC6: Friendly errors with reference IDs. No internals leak.
- AC7: The ReportOutput and Publication skeletons are enforced by arch tests.
- AC8: Sensitive fields (MFA secrets, identity documents, payment details) use encrypted casts, with keys outside the repository (§18.5).

## 15. Dependencies on previous prompts
00–03 Passed.

## 16. Conditions before proceeding
CI is green on `main`.

## 17. Documentation updates
`docs/modules/foundations.md`, ADRs, and the data ownership doc (new tables), plus CHANGELOG and the register.

## 18. Final report requirements
Protocol section D.
