# Prompt 13 — acceptance checklist

Test outputs: `docs/evidence/PROMPT_13/test-output/` (manifest with commit and SHA-256). Reviews and their resolution: `docs/evidence/PROMPT_13/REVIEW_RESOLUTION.md`. Decisions: `docs/decisions/2026-12-02-prompt-13-decisions.md`; design: ADR 0018.

| AC | Criterion | Result | Evidence |
|---|---|---|---|
| AC1 | The lifecycle matches §9.10.1 with the D-20 timings as configuration; 134-day logic is absent (a test asserts 120) | PASS | `tests/Acceptance/Prompt13/Ac1LifecycleTimelineTest.php` (configuration 30 + 90, warning 14 → 120, never 134; frozen time on days 29/30, 105/106, 119/120; timeline frozen at cancellation; D-25 agreement; D-23 direct and late reactivation (D13-2); late request expires at the deletion time; D13-3 school requests in its own context); `ReviewFindingsTest` (C13-3: Pending Deletion only after the warning; `--as-of` local only); Playwright `tests/e2e/lifecycle.spec.ts` |
| AC2 | D-22 public deactivation in the same transaction; restore on reactivation | PASS | `tests/Acceptance/Prompt13/Ac2PublicDeactivationTest.php` (status, website holding, directory inactive and publications suspended commit together; a failure rolls all back; dated cancellation via the scheduler; reactivation restores identical payloads; unknown codes answered the same); `ReviewFindingsTest` C13-4 (publishing while suspended stays suspended) |
| AC3 | Two-person deletion with post-deletion verification and Category 2 retention | PASS | `tests/Acceptance/Prompt13/Ac3AuthorizedDeletionTest.php` (request raised, never automatic; D-21 capacities, requester refused and audited; rejection; execution waits for the backup, purges verified Category 1, keeps unverified Category 1 (`retained_unverified`, Q-134) and Category 2, stores the EV-01 evidence package with a matching SHA-256, verifies, writes the immutable audit, locks the school account, every resolver purpose refused; failed backup stops it; unclassified table refused; category rules); `tests/Arch/DataClassificationTest.php`; `ReviewFindingsTest` (C13-1/A-1 interrupted deletion resumes with the pre-purge inventory; C13-2 one run at a time; C13-6 backup refreshed when stale; A-5 overlapping file classes; A-10 academic gate fails closed); `AfroLandTechAnswersTest` (EV-01 package contents and append-only; missing evidence fails with nothing removed; a package that cannot be stored interrupts and the resumed run records the failure) |
| AC4 | Tenant export pipeline with D-45/D-46 rules, encryption, checksums and history; raw export disabled (D-47) | PASS | `tests/Acceptance/Prompt13/Ac4ExportPipelineTest.php` (D-45 second person, self-approval refused; D-46 next business day, suppression for legal hold and investigation; single-use link; expiry and tampering; raw export disabled and audited; structured ZIP with manifest and formula neutralisation; history); `tests/backup/run.sh` section 2b (bundle encrypted to the export public key, decrypted with the test private key, one school only, checksum verified; missing key fails closed; non-manual download refused; manual export expiry); `ReviewFindingsTest` (S13-1, S13-5, S13-14, A-4) |
| AC5 | Isolation proven for export and deletion | PASS | `tests/Acceptance/Prompt13/Ac5ExportDeletionIsolationTest.php` (CHECKSUM TABLE and file hashes of schools A and C unchanged after exporting and deleting B; B's files kept while their retention is unverified; A cannot download B's export; a deletion pointed at another school fails); `tests/Isolation/LifecycleExportIsolationTest.php` (HTTP: export download, notices, archived school reaches only its offboarding page, download link bound to its requester); `AfroLandTechAnswersTest` (a school sees only its own reactivation requests on its offboarding page) |

## §11 tenant isolation requirements

| Requirement | Evidence |
|---|---|
| An export or deletion targets exactly one tenant DB (§9.10.9) | AC5 tests; `ExecuteTenantDeletion` opens only the approved school with purpose Deletion; backup suite (one school's dump and files in the bundle) |
| Other tenants' checksums are unchanged after export, archive and deletion of B | `Ac5ExportDeletionIsolationTest` (CHECKSUM TABLE per table and SHA-256 per file) |

## §10 security requirements

| Requirement | Evidence |
|---|---|
| Maker-checker on deletion and manual export (D-21, D-45) | AC3, AC4; `ReviewFindingsTest` S13-1 |
| Single-use download links | AC4; isolation test (link bound to its requester) |
| Encrypted exports | backup suite 2b |
| Every lifecycle action audited | AC1–AC4 assert the audit entries |
| No automatic deletion | AC3 (scheduler raises a request only) |
| Category 2 protected | AC3; A-10 test |
| Unverified retention never deleted (Q-134) | AC3; `tests/Arch/DataClassificationTest.php` |
| Permanent central evidence package (EV-01) | AC3; `AfroLandTechAnswersTest` |
| School can request reactivation (Q-131, OFF-03) | `AfroLandTechAnswersTest` |

## Gates

See `REPORT.md` for the gate list and results.
