# Prompt 05 — acceptance checklist

The evidence run is at commit 90415af. The test output is in `test-output/` (MANIFEST.md lists a SHA-256 for every file).
- Main Pest run (all groups except isolation, parallel): 429 passed, 0 failed, 0 skipped (`test-output/pest/junit.xml`).
- Isolation group: 57 passed, 0 failed, 0 skipped (`test-output/pest/isolation-junit.xml`).
- Playwright and axe: 10 passed (`test-output/playwright/`).
- Coverage gate: passed (`test-output/coverage/summary.txt`). app/Modules is at 71.3% and app/Support at 90.8%, against a 60% minimum.
- Pint and PHPStan: clean (`make test-fast`).

| AC | Criterion | Result | Evidence |
|---|---|---|---|
| AC1 | A test school is provisioned into its own database (§27 Phase 0 exit, part 1) | **PASS** | `tests/Acceptance/Prompt05/Ac1TestSchoolProvisionedTest.php`, 6 tests. They cover: the database, user and schema are created and the school is ready; provisioning twice is idempotent; an injected failure is recoverable, raises an alert and resumes; the queued job; the commands; and no password leaks on failure (S-1). Manual run: `manual-verification-demo4.txt` |
| AC2 | All cross-tenant access tests fail as expected: requests, queues, cache, files (§27 Phase 0 exit, part 2) | **PASS** | Isolation group of 57 tests in `tests/Isolation/` (`isolation-junit.xml`): requests (ID tampering, same ID in both schools, bound models, header/cookie/query injection, sessions, status gates), queues (connection spy, real worker, no-context failure), cache, files (signed links), database accounts, cross-tenant services. Index check: `tests/Acceptance/Prompt05/Ac2CrossTenantAccessDeniedTest.php` |
| AC3 | The per-tenant DB user cannot access other schemas. The central runtime user cannot read tenant schemas | **PASS** | `tests/Acceptance/Prompt05/Ac3DatabaseUserPrivilegesTest.php` (real `SHOW GRANTS` and "denied" queries); `tests/Isolation/DatabaseAccountIsolationTest.php`; `manual-verification-demo4.txt` |
| AC4 | Tenant-aware jobs fail without context | **PASS** | `tests/Acceptance/Prompt05/Ac4TenantAwareJobsFailWithoutContextTest.php`; `tests/Isolation/QueueIsolationTest.php`; `tests/Arch/TenantAwareJobsTest.php` |
| AC5 | Only the four whitelisted cross-tenant services can connect across tenants | **PASS** | `tests/Acceptance/Prompt05/Ac5CrossTenantAllowListTest.php`; `tests/Isolation/CrossTenantServiceIsolationTest.php` (mediated statements only, READ ONLY, reader allow-list, no nesting) |
| AC6 | Security review passed with no blocking findings | **PASS** | `docs/reviews/prompt-05-security-review.md` (re-review at 1083516: Pass with non-blocking findings, 0 open blocking findings); `tests/Acceptance/Prompt05/Ac6SecurityReviewTest.php`. Its non-blocking S-9 was fixed in 90415af (`REVIEW_RESOLUTION.md`) |

Prompt 05 §12 test list:
| Item | Test |
|---|---|
| Isolation suite | `tests/Isolation/` |
| Provisioning idempotent | AC1 test 2 |
| Resumable after an injected failure | AC1 test 3 |
| Moving the DB host in the registry | `tests/Feature/Tenancy/RegistryAndResolverTest.php` "TEN-10" (network alias `mysql-alt` in the test stack) |
| Status gates block access | `tests/Isolation/RequestIsolationTest.php` status-gate tests, RegistryAndResolverTest |
| Credential redaction | RegistryAndResolverTest "TEN-02: credentials …", AC1 "S-1" |

Prompt 05 §13 manual verification: `make artisan cmd="tenants:provision demo4"` created `alt_tenant_demo4` with its own user. It was inspected in MySQL through the provisioning account and the school user (`manual-verification-demo4.txt`).
