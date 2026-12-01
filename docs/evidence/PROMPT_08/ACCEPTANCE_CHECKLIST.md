# Prompt 08 — acceptance checklist

Each acceptance criterion with its tests and evidence. Test output: `test-output/` (MANIFEST.md lists commit, date and SHA-256). Commands: `make test-fast` (Pint, PHPStan, Pest with coverage gate, isolation group), `make e2e`, `make scan`.

| Criterion | Status | Tests | Evidence |
|---|---|---|---|
| **AC1** The complete catalog is seeded from §29 with dependencies, release status and base set | PASS | `tests/Acceptance/Prompt08/Ac1CatalogSeededTest.php` (9 tests: every §29.A row; named submodules/capabilities; §21/§21.1/§10.11.13 dependencies; base set = §29.B + Enrollment (D8-2); foundations absent; release statuses; every permission's feature key known; idempotent sync); `tests/Unit/FeatureManagement/FeatureCatalogTest.php` (validation, generated document current) | `test-output/pest/junit.xml`; catalog table and summary in `docs/modules/feature-management.md` |
| **AC2** Runtime evaluation enforces all five §8.7.3 conditions server-side | PASS | `tests/Acceptance/Prompt08/Ac2RuntimeEvaluationTest.php` (each condition switched off alone: release incl. production gate, entitlement incl. end date, state, permission, assignment scope; routes; no-school path) | `test-output/pest/junit.xml` |
| **AC3** Deactivation never deletes data; impact preview; notifications queued | PASS | `tests/Acceptance/Prompt08/Ac3DeactivationPreservesDataTest.php` (preview: pending items, dependents, affected users; undecided items block; count before = after; cancelled with reason, not deleted; carried into Read-only; late items block; notice queued and delivered through the channel; audit; reactivation restores full use) | `test-output/pest/junit.xml` |
| **AC4** Inactive modules show no menus and run no jobs | PASS | `tests/Acceptance/Prompt08/Ac4InactiveNoMenusNoJobsTest.php` (menus; regular/retention/export jobs per state; scheduled per-school work skipped) ; `tests/Arch/FeatureAwareJobsTest.php` | `test-output/pest/junit.xml` |
| **AC5** The §33.6 feature-state tests pass | PASS | `tests/Acceptance/Prompt08/Ac5FeatureStateBlocksTransactionsTest.php` on a sample module that exists only in the test suite (`tests/Fixtures/FeatureManagement/SampleModule.php`): Active / Read-only / Inactive / never activated over HTTP, Livewire, and the feature-aware permission middleware | `test-output/pest/junit.xml` |

## Prompt §12 automated tests

| Test asked for | Where |
|---|---|
| Inactive feature blocks writes and reads as configured | AC5, AC2 condition 3 |
| Read-only permits view, export and print only | AC5 Read-only; `FeatureCatalogTest` state table |
| Dependency blocks activation | `ActivationRulesTest` "dependency blocks activation…" |
| Scheduled activation fires at its time (time travel) | `ActivationRulesTest` (activation and deactivation), `ReviewFixesTest` (B1, S1, scheduled fallback) |
| Deactivation keeps all rows; reactivation restores use | AC3 |
| Base set can't be deactivated | `ActivationRulesTest` base set; AC1 |
| Inactive feature jobs don't run | AC4 |
| Cache invalidation | `ActivationRulesTest` cache tests; `ReviewFixesTest` S2, S3; isolation |
| §33.6 feature-state acceptance test with a sample module stub | AC5 |
| Isolation: activating a feature for A doesn't change B | `tests/Isolation/FeatureStateIsolationTest.php` (8 tests) |

## Manual verification (§13)

Not yet done by a person: see `MANUAL_CHECK.md`. The same flow is covered by AC3 and the isolation suite.
