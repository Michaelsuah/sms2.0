# Prompt 04 code review: Application foundation

- Reviewer: code-reviewer (independent; did not write this code)
- Diff: `git diff main...prompt/04-application-foundation` (commit 0bc1e92), plus the uncommitted working-tree changes that existed at review time (ADR 0004, CHANGELOG, data-ownership, foundations.md, evidence)
- Spec: `planning/prompts/PROMPT_04_APPLICATION_FOUNDATION.md`; ADRs 0004 to 0007
- Requirements: AUD-01, IR-03, FIN-03 (currency fields), SEC-01, SEC-08, SEC-09, SEC-10, PUB-05, PUB-08, RPT-13, TEN-01 (central part)
- Architecture: §9.2/§9.2.1, §10.6.2, §10.11.4, §15.10, §17.4, §18.1–§18.5, §24, §27 Phase 0, §29.A.6, §30.3, §33.2

## Verdict

**CHANGES REQUIRED.** There are 4 BLOCKING findings and 17 NON-BLOCKING ones.

Most of the foundation is solid:
- Append-only audit works at three layers.
- Signed URLs are bound to the tenant and the user.
- Money uses BcMath with no floats.
- Problem+json never leaks internals.
- Exports fail closed for D-59.

The blocking items are real correctness defects in critical components (errors, idempotency and money), plus an acceptance test that fails on the committed tree.

## Tests run

`docker compose -f compose.yaml -f compose.test.yaml run --rm app php artisan test tests/Acceptance/Prompt04 tests/Arch tests/Unit/Support`

- Result: **172 passed, 1 failed** (`Ac1ModuleStructureTest`: "ADR 0004 ... records chief-architect approval"). The committed ADR 0004 says `Status: Proposed`.
- During the review the working tree changed: ADR 0004 now says Accepted, and `docs/reviews/prompt-04-architecture-review.md` appeared. Neither change is committed.

I also ran read-only probe tests. They were mounted from a scratch directory and no repository file changed. The probes reproduced findings B2, B3, B4 and N2 below.

## BLOCKING

### B1. AC1 fails on the committed branch, and the ADR approval is uncommitted
- Where: `docs/adr/0004-module-structure.md:3` and `tests/Acceptance/Prompt04/Ac1ModuleStructureTest.php:17`.
- Failure: at commit 0bc1e92 the suite is red (1 failed). The fix ("Status: Accepted", "Approved by: chief-architect", and the review file) exists only in the working tree. A merge of the branch as committed would land a failing acceptance test. That breaks governance rule 6.
- Also note: AC1's test only checks that a string appears in a Markdown file, so it attests to itself. That is acceptable as a record check. It is not evidence that chief-architect reviewed anything. The real evidence is the review document.
- Fix: commit the ADR status change and `docs/reviews/prompt-04-architecture-review.md`, then rerun the suite.

### B2. Some server errors show a reference number that is never logged
- Where: `app/Support/Errors/FriendlyErrors.php` (the render callback; `isServerError()` returns true for an `HttpException` with status 500), the `problem()` default branch at line 72, and the reporting rules of Laravel's `Handler::$internalDontReport` (includes `HttpException`).
- What the probe showed:
  - `abort(500)` with `APP_DEBUG=false` gives a 500 page with an `ERR-…` reference and **0 log entries**.
  - `getJson('/api/...')` on `abort(503)` gives problem+json with a `reference` and the text "The problem has been recorded…", again with **0 log entries**.
- Failure scenario: code calls `abort(500)` or `abort_unless(..., 500)`, or maintenance mode returns 503 to an API client. The user quotes the reference to support, and support finds nothing. The page also says "The problem has been recorded", which is false.
- This breaks §30.3 ("show a friendly message and a reference number, and log the detail"), SEC-09 and the Prompt 04 §12 test "Error reference ID appears in the response and in the log".
- The AC6 test only covers an unhandled `RuntimeException`, so it misses this.
- Fix (either option):
  - Show a reference only for exceptions that will actually be reported (check `!$handler->shouldReport($e)`), or
  - Explicitly `report()` or log 5xx `HttpException`s with the reference.
- Add a test for both `abort(500)` (HTML) and `abort(503)` (JSON).

### B3. The idempotency request hash ignores the query string, so a different request is replayed as "the same"
- Where: `app/Support/Idempotency/RequireIdempotencyKey.php:44`. `$request->path()` excludes the query string.
- What the probe showed:
  - `POST /_probe/pay?amount=1` followed by `POST /_probe/pay?amount=999` with the same key and body.
  - The second call returns **201 with `Idempotent-Replayed: true`** and the first response (`amount: "1"`). The handler never runs and no 409 is returned.
- Failure scenario: a client reuses a key by mistake for `POST /api/.../allocate?invoice=A` and then `?invoice=B`. The client is told the B allocation succeeded, but nothing happened.
- This breaks the Prompt 04 §12 requirement "a different payload with the same key gives 409" (IR-03).
- The content type is also not hashed. JSON and form bodies with the same bytes are unlikely to collide, but should be included for completeness.
- Fix: hash `$request->getRequestUri()` (or the path plus the normalised, sorted query string), and preferably the Content-Type. Add a test for a query-string change.

### B4. Money loses or creates minor units when amounts of the same currency have different scales
- Where:
  - `app/Support/Money/Currency.php:42` (`equals()` compares only the code)
  - `app/Support/Money/Money.php:63` (`plus` and `minus` keep the left-hand scale but the full right-hand precision)
  - `app/Support/Money/Money.php:114-122` (`allocate()` assumes the remainder is a whole number of minor units)
- What the probe showed:
  - `Money::of('1.00', Currency::of('USD',2))->plus(Money::of('0.0049', Currency::of('USD',4)))` gives an internal value of 1.0049. `amount()` prints "1.00", but `equals(Money::of('1.00','USD'))` is **false**.
  - `allocate([1,1])` on that value returns **["0.51","0.51"]**, which sums to 1.02. The remainder of 0.0049 is never a multiple of the 0.01 step. The loop overshoots on the first part, and because `$step` is never re-evaluated, it adds to the second part as well.
- Failure scenario: FIN-03 lets a school set its own precision, for example LRD with scale 0. `MoneyCast` and `HasMonetaryRecord::operatingMoney()` always rebuild Money with the platform default scale. When a fee read from the database (scale 2) is combined with an amount built at the school's scale, `allocate()` creates money.
- The class docblock promises "An amount always has the currency's scale". That promise is broken. This breaks §24 financial accuracy and §10.6.2.
- Fix:
  - Make `Currency::equals()` (or `assertSameCurrency`) also compare `scale`, or normalise the right-hand operand explicitly.
  - In `allocate()`, assert that the amount is a whole number of minor units (it always is if the constructor invariant holds).
  - Add property tests that mix scales and that use scale 0.

## NON-BLOCKING

### Idempotency (IR-03)
- **N1. A long request can be taken over while it is still running.** `IdempotencyStore.php:123-135` treats `processing` rows older than 300 s as stale, but nothing refreshes `updated_at` while the work runs. A request that runs longer than 5 minutes (a large import, or a slow provider call) can be deleted and re-acquired by a retry, so the work runs twice. The original `complete()` then saves against a row that no longer exists and updates 0 rows with no error. Recommendation: send a heartbeat, or record ownership (a token column) and check it on complete/release, or choose the timeout per scope.
- **N2. All non-5xx responses are stored, including 429 and 403.** At `RequireIdempotencyKey.php:65-72`, the probe stored a 429 row, so a throttled client that retries with the same key gets 429 for 24 h. The same happens to a 403 even after the permission is granted. Recommendation: do not store 401/403/408/409/423/429, or document that `idempotent` must run after `throttle` and auth.
- **N3. Replays drop headers.** Line 71 replays only `Content-Type`. A 201's `Location` header and any other headers are lost on replay.
- **N4. `RunOnce` marks a job complete even if it never ran.** In `RunOnce.php`, if middleware inside `RunOnce` (for example `RateLimited` or `WithoutOverlapping`) releases the job, or the job calls `$this->release()` or `$this->fail()` without throwing, `RunOnce` still marks the key Completed. The retry is then skipped as a Replay and the work never happens. Recommendation: check `$job->job?->isReleased()`, `isDeletedOrReleased()` or `hasFailed()` before calling complete. Document that `RunOnce` must be the innermost middleware.

### Files (§10.11.4, §18.3, §9.2.1)
- **N5. School files can be stored centrally by default.** `FileStore::put()` (`FileStore.php:38`) defaults `$tenant` to null, which means central, even while a school is resolved. Inside a tenant request, `put($bytes, $file)` silently writes a school file to `central/...` and to the central `file_objects` table. That breaks §9.2.1 placement and rule 10-tenancy. The same applies to `ReportOutput` when `ReportContext::$tenant` is left null. Recommendation: default to `$this->tenant->key()`, and require an explicit `central()` call for platform files.
- **N6. The tenant download path is untested.** The success path for a school file download through `DownloadFileController` is not exercised: the tenant connection has no database until Prompt 05. This is acceptable per spec §11, but the evidence and register must report the tenant download as **partial**, not complete. In addition, `contents()` loads the whole file into memory (`DownloadFileController` and `FileStore::contents`). Recommendation: stream large files, verifying the checksum on the stream.

### Errors and logging (SEC-08, SEC-09, SEC-10, §24)
- **N7. Redaction matches exact key names only.** `Redactor.php:28` misses `access_token`, `refresh_token`, `api_token`, `client_secret`, `new_password`, `guardian_phone`, `parent_email`, `phone_2` and so on. In practice the deny-list is much weaker than its configuration suggests. Recommendation: add suffix/contains rules for secret-like keys (`*_token`, `*_secret`, `*password*`) and for PII stems (`phone`, `email`, `_name`). Prompt 38 reviews this list; flag it to Prompt 38 now.
- **N8. Exception messages are not redacted.** Only context and extra are redacted. A `QueryException` message includes the bindings, for example `Duplicate entry 'ama@example.lr' for key users_email_unique`, so PII reaches `laravel.json.log`. The AC6 test even asserts that the raw message is logged. Prompt 04 §10 says "No PII in logs". Recommendation: record this as a known gap with an owner, or scrub `QueryException` bindings in a `reportable`/`context` hook.
- **N9. No test proves the redaction is wired into the real log channels.** `RedactorTest` tests the processor in isolation. Nothing checks that the `json`/`stack` channels actually have `RedactingProcessor`, so a mistake in a `config/logging.php` `tap` would pass every test. Recommendation: one test that logs `['phone' => 'x']` through `Log::channel('stack')` and asserts the formatted output contains `[REDACTED]`.
- **N10. Some services resolve request-dependent objects once, at construction.** `AuditLogger` is `scoped` and captures `?Request` in its constructor, and `FileStore` and `IdempotencyStore` capture `CurrentTenant` the same way. This is fine under FPM, and queue workers flush scoped instances. But two things break:
  - Any long-lived consumer, such as a scheduled command that loops over schools (Prompt 05+) or a future Octane setup, would hold a stale request or tenant.
  - In tests, several HTTP calls within one test share one `RequestContext`, so they get the same request ID.
  Recommendation: resolve `request()` and the tenant lazily, at call time.

### Exports and publication (RPT-13, §17.4, D-59, §15.10)
- **N11. The D-59 gate depends on the caller.** At `ReportContext.php:24`, `aboveSchoolLevel` defaults to false. A governance or district export built with `tenant: null` that forgets the flag is accepted with no suppression filter. "Refused until Prompt 34" only holds if every caller sets the flag correctly. Recommendation (governance privacy is a critical component): fail closed. Treat `tenant === null` as above school level unless the caller explicitly declares the export platform-internal.
- **N12. The formula guard changes data it should not.** `SpreadsheetFormulaGuard.php:19` runs for PDF as well as XLSX, and it prefixes `+`, `-` and `@`. Liberian phone numbers ("+231 77…"), negative numbers in text cells, and "- none" all appear with a literal leading `'` in both PDFs and XLSX. OpenSpout only creates a formula from a leading `=`, and the `+ - @` concern applies to CSV. Recommendation: apply the guard only to spreadsheet formats, and only for `=`, or for the full OWASP set if CSV output is added.
- **N13. The XLSX "streams rows" claim is overstated.** `XlsxWriter.php:14` and `:46` say rows are streamed, but `ReportTable` holds every row and `file_get_contents()` loads the whole file. The ADR's memory claim (R1) is overstated. Recommendation: correct the wording, or stream to `FileStore`.
- **N14. Nothing stops two published rows for one subject.** `Publisher` has no unique constraint for "one published row per (type, subject)". Two concurrent `publish()` calls deadlock on the InnoDB gap lock, or both insert under READ COMMITTED. Recommendation: add a generated-column unique index or document the expectation. Low risk.

### Arch tests (false negatives and vacuous passes)
- **N15. `PublicControllersTest` passes without checking anything.** No `Public` controller directory exists yet, so it passes vacuously. Its meta-tests do prove that the scanner works. Two gaps remain:
  - It cannot see `app('db')`, `resolve(...)` or the `request()`/`cache()` helpers.
  - It cannot see public routes served by closures or by controllers outside the `Public` directories.
  Recommendation: add a route-level check that every route under the public prefix or middleware group resolves to a controller in an allowed directory.
- **N16. `SensitiveFieldsTest` misses some models.** It only checks attributes listed in `$fillable` or the `casts()` method (`SensitiveFieldsTest.php:53-57`). A model with `$guarded = []` and a `protected $casts` property, or one that sets a sensitive column with `forceFill`, is missed. Recommendation: use `getCasts()`, and cross-check migration column names against model casts.
- **N17. The other arch tests have gaps.** `NoBinaryColumnsTest` scans only `database/migrations` and `app/Support`, not future `app/Modules/*/Database/Migrations`. `ReportOutputOnlyTest` does not cover CSV, `streamDownload` or `fputcsv` exports. `MoneyNoFloatTest` misses the `/` operator on ints, which yields floats. Recommendation: widen these scans before the first module lands.

### Nits
- `Decimal::parse` (`Decimal.php:20`) accepts 30 integer digits, but storage is DECIMAL(19,4), which holds 15. Out-of-range amounts become a MySQL error, and therefore a 500, instead of a validation error.
- The `HasMonetaryRecord` immutability check is bypassed by `Model::query()->update([...])`, which is not covered the way audit is. Document this, or add a builder guard like `AppendOnlyBuilder`.
- Docblocks in `ReportOutput.php` and `Writers/ReportWriter.php` refer to `tests/Arch/ReportOutputTest.php`; the file is `ReportOutputOnlyTest.php`.
- Both branches of the `ReportTable::displayRow()` match do the same thing.
- `storage/framework/testing-p04-*.html`, `.pdf` and `manual-p04-500.html` are untracked artefacts. Make sure they are ignored, or copied to `docs/evidence/PROMPT_04/` and not committed under `storage/`.

## Checklist

| Item | Result |
|---|---|
| Requirement IDs traceable | Yes (commit message, ADRs, docblocks) |
| No TODO, stub or placeholder reported as complete | Mostly. The retention policy and suppression are correctly labelled as placeholders with gates (EV-01, Prompt 34). The tenant download (N6) must be reported as partial |
| Server-side authorization | The download checks the user, scope and lifecycle. The permission-key check is deferred to Prompt 07, as documented |
| Tenant scoping | Fails closed without a resolver; N5 defaults to central |
| Money, IDs and codes | No floats. B4 breaks the scale invariant |
| Tests assert the acceptance criteria | Mostly. AC1 is red on the commit; AC6 misses B2; AC4 misses B3 |
| Migrations safe | Yes. The audit triggers need `log_bin_trust_function_creators`, documented in ADR 0005 A5 for production (Prompt 39) |
| No secrets or debug calls | Yes. The field key comes from env and must differ from APP_KEY |
| Docs updated | In the working tree, not yet committed (B1) |

## §33.2 foundation spot-check (alt-architecture-compliance)

- No binary columns: PASS (static scan and a live-schema test).
- Audit append-only: PASS.
- Server-side authorization: PARTIAL by design (Prompt 07).
- Billing and finance separation: not touched.
- Governance suppression: fail-closed skeleton, PASS with N11.
- No invented prices or rates: PASS (config test, and `ExchangeRate` has no defaults).
