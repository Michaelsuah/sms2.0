# Prompt 01 — Thorough architecture review and implementation blueprint — Final Report

Status: **Passed with recorded deferrals** (closed 2026-11-26). AfroLandTech acknowledged the open questions, approved and applied the prompt patch, and accepted the AC7 "in CI" deferral to Prompt 03 (Q-087). `make test` was re-run and passed. See `docs/decisions/2026-11-26-prompt-01-closure.md`.

*Original status, 2026-11-25: Blocked. It was waiting for those acknowledgements and for the `make test` re-run.*

Branch/PR/commit: branch `prompt/01-architecture-review`. There is no PR because the repository has no remote; the commit follows this report.

Current state found at start: Prompt 00 had passed. The planning package was intact with a 179-row catalogue; there was no `scripts/` folder and no Prompt 01 artefacts. The document checksum matched the recorded value.

## Requirements addressed
This prompt writes no application code, so there is nothing to mark Done.
- Catalogue: 248 rows verified. 179 rows became 248: 69 added, 157 changed, 22 unchanged, 0 removed. 242 are REQ and 6 IMPL-REC; the IMPL-REC rows are listed separately in the catalogue.
- Every row now states its § source, owner, DB placement, roles, security, tests, completion criteria, phase and prompt.

## What was built
- `scripts/planning/extract_docx.py`: read-only extractor. It checks the checksum before and after, reports counts and fails if any paragraph is missing. Its output goes to `storage/app/private/arch.txt`, which is git-ignored.
- `planning/requirements-analysis/`:
  - `requirements_data.py` verified and corrected.
  - `programme_data.py`: 25 decision-trace entries corrected.
  - `generate.py` now handles `REMOVED` rows, separates IMPL-REC rows and writes the traceability matrix without losing recorded statuses.
  - All outputs regenerated.
- Plans and registers:
  - `docs/database/data-ownership.md`: 94 entity families, the four cross-tenant services, 19 counters, append-only tables, retention.
  - `docs/security/security-authorization-plan.md`: domains, permission catalog skeleton, D-61, D-60 with owning prompts, public endpoints, keys, audit.
  - `docs/integrations/INTEGRATION_REGISTER.md`: 15 integrations, their fakes and EV gates.
  - `docs/acceptance/ACCEPTANCE_GATES.md`: §27 exits and §33.6 mapped to prompts and tests.
  - `docs/traceability/TRACEABILITY_MATRIX.md`: 248 rows; the Prompt 00 statuses are kept.
- Updated:
  - risk register: a source for every EV; EV-23 to EV-26 added
  - roadmap: checked against §27
  - `SOURCE_DOCUMENT_VERIFICATION.md`, `VERIFICATION_RECORD.md`, `CHANGELOG.md`
- `docs/decisions/open-questions.md`: Q-005 to Q-093.
- `docs/decisions/proposals/`: a patch for 34 prompt files plus a README. **Not applied.**
- `tests/Unit/Planning/ArchitectureDocumentIntegrityTest.php`: 6 tests.
- `.gitignore`: ignores the planning checker's scratch secrets file in the docker reference folder.

## Database changes
None.

## Tests
- `make test` passed: Pint 34 files, PHPStan no errors, Pest 49 passed (67 assertions). This includes the 6 new integrity tests. See `make-test.txt`. That log is a transcription, because a machine reboot cleared the original before it was copied.
- A second run after the review fixes could not start because Docker was down after the reboot. Those fixes touch no PHP code and no file the tests read. **Re-run done on 2026-11-26, with the prompt patch applied:** Pint 34 files, PHPStan no errors, Pest 49 passed (67 assertions). See `make-test-2026-11-26.txt`.
- `planning/verify_programme.py`: all checks pass (`verify-programme.txt`). It was run on a copy of the repository, because the script writes and deletes scratch files in the docker reference folder.
- Isolation: not applicable.

## Acceptance criteria
| AC | Result | Evidence |
|---|---|---|
| AC1 | PASS | `checksum.md` |
| AC2 | PASS | `section-count.md`, `section-coverage.md`, coverage appendix with 0 review-only sections |
| AC3 | PASS | `requirement-verification.csv` |
| AC4 | PASS | `DECISION_TRACE.md` (63 of 63) |
| AC5 | PASS | the five plans and registers listed above |
| AC6 | PASS | `open-questions.md`; no decision changed (independent review confirms) |
| AC7 | **PARTIAL** | The test passes in the isolated test stack. There is no CI until Prompt 03 and no git remote, so "in CI" is deferred (Q-087) |

The full table is in `acceptance-checklist.md`.

## Reviews
- **Chief-architect: APPROVE.** 0 blocking, 9 should-fix (all resolved), 5 nits (2 fixed, 3 accepted with reasons). See `docs/reviews/prompt-01-review.md`.
- The catalogue, both plans and the prompt reviews were produced by the requirements-traceability-analyst (×3), database-architect, security-engineer and project-orchestrator (×2) agents. The lead merged their output and spot-checked it against the text.

## External gates honoured
No value was invented. EV-01 to EV-26 are listed with a safe interim behaviour for each. The four new items:
- EV-23: school service agreement
- EV-24: the education authority's record-preservation rules
- EV-25: UI library licence
- EV-26: incident lead and key holders

## Counts
- **Requirements:** 69 added, 157 changed (370 field changes plus 146 placeholders made explicit), 0 removed.
- **Decisions:** 25 trace entries corrected. No decision wording changed.
- **Open questions:** 89 new (Q-005 to Q-093); 23 of them are needed before a Phase 0 prompt (02–11).

## Open questions with the most impact
- **Q-005:** cross-tenant paths outside the four services (support access, grants, export, inspection, merges). This affects Prompt 05.
- **Q-006:** how billing reads enrollment status.
- **Q-008:** two kinds of "Suspended".
- **Q-009:** academic records and EV-01.
- **Q-042 and Q-043:** transfer status and verification inputs.
- **Q-063:** raw or suppressed snapshots.
- **Q-072 to Q-075:** numeric security values, MFA edges, accounts across schools and domains, limits on support access.
- **Q-084:** Phase 0 VPS provisioning versus Prompt 43.

## Proposed prompt amendments
`docs/decisions/proposals/README.md`: 73 amendments across 34 prompts. The main ones:
- Prompt 07: the feature-check stub denies until Prompt 08, instead of allowing.
- Prompt 27: two-person approval for transcripts, diplomas and transfer certificates cannot be switched off.
- Prompt 30: the full never-offline list.
- Prompt 43: the missing EV gates.
- Prompt 46: no writes to `docs/architecture/`.
- Prompt 22: no invented cross-school promotion data.
- Prompt 20: no invented "School B" test data.

## Deviations
- AC7 is partial (see above).
- The `make test` log is a transcription.
- Two scratch files written by my own run of `planning/verify_programme.py` were not deleted, because auto mode refused the deletion. They are not committed: one is ignored by the new `.gitignore` line, the other by the existing `.env` rule.
- The extractor's first run counted 255 sections because its pattern missed the "11.9–11.17" heading. It was fixed and re-run: 256 sections.

## Next prompt readiness
**No.** Prompt 02 needs AfroLandTech to acknowledge the questions (Prompt 01 §16). Answers may come later, as long as none blocks Phase 0. The Phase 0 questions are listed in `open-questions.md`.
