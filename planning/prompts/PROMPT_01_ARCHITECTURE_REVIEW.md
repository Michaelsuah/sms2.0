# PROMPT 01 — Thorough architecture review and implementation blueprint

## 1. Purpose
Have Claude Code itself read and analyse the complete v1.4 architecture document and turn the planning package into a verified implementation blueprint. Claude Code confirms, corrects or extends the requirements catalogue, and produces the reference artefacts every later prompt depends on. **No application code is written in this prompt.**

## 2. Architecture sections to review
All of them, Document Control through §33.7. Pay particular attention to:
- §1.3 and §31.1 (Version 1.4 changes)
- §8–§9 (platform and tenancy)
- §16 (roles and authorization domains)
- §26.0, §26.1 and §26.2 (decisions and external validations)
- §27 (phases), §29 (inventory and responsibility matrix), §32 (decision register), §33 (handoff)

## 3. Implementation objectives
Produce, under `planning/` and `docs/`:
- requirements catalogue
- architecture reference
- implementation roadmap
- traceability matrix
- database ownership and tenancy plan
- security and authorization plan
- integration register
- risk and external dependency register
- implementation acceptance gates

All artefacts are verified against the document.

## 4. Detailed tasks
1. **Locate and verify.**
   - Find the document under `docs/architecture/`, and under `afrolandtech/sms204/` or `frolandtech/sms204/` if the user's workspace has that folder.
   - Verify title, Version 1.4 and the 24 November 2026 date, and compute SHA-256.
   - If several copies exist, compare checksums. If they differ, **stop** and ask which one is authoritative.
   - Never edit the document.
2. **Read it completely.**
   - Extract text with python-docx in read-only mode, keeping paragraph and table order: `python3 -I scripts/planning/extract_docx.py docs/architecture/...docx > storage/app/private/arch.txt`. Write that script. Keep the output git-ignored, because it is derived from the source.
   - Render and look at all 18 figures (`word/media/image*.png`) and note anything not in the text.
   - Confirm all 256 numbered sections are present (`planning/architecture-review/section_list.txt`).
3. **Verify the requirements catalogue.**
   - Go through `planning/requirements-analysis/requirements_data.py` section by section against the text.
   - For every row, check: source §, what must be implemented, owner, dependencies, DB placement, roles and permissions, security implications, tests, completion criteria, phase and prompt.
   - Add missing requirements, correct wrong ones and mark any you consider unsupported by the document. Never delete a row silently; set `kind="REMOVED"` with a reason.
   - Keep `IMPL-REC` rows clearly separated from product requirements.
   - Run `python3 -I planning/requirements-analysis/generate.py` and confirm 0 review-only sections in the coverage appendix that need implementation.
4. **Decision register check.** Every D-xx in §32 appears in `DECISION_TRACE.md` with at least one implementing or verifying prompt. Check that the confirmed v1.4 wording is used everywhere, for example:
   - 120 days, not 134
   - 99 districts
   - the central verification index exists
   - Jitsi runs on a separate server
   - credits never expire
   - the D-71 line
5. **Database ownership and tenancy plan.** Write `docs/database/data-ownership.md`:
   - a table of every entity family → CDB, SDB or FS (§9.2, §9.2.1)
   - the four allowed cross-tenant services and the fields each reads
   - counters and sequences (codes, Learner ID, Student ID, document numbers, memo numbers, employee numbers) with their locking strategy
   - append-only tables
   - retention category per family (§9.10.4)
6. **Security and authorization plan.** Write `docs/security/security-authorization-plan.md`:
   - the four domains and their route-group naming
   - the permission catalog skeleton per domain (derived from §16.1, §16.1.1, §16.2, §29.C)
   - D-61 MFA roles
   - the D-60 maker-checker list with an owning prompt for each item
   - public endpoint protections (§15.4.3, §18.6)
   - encryption and key management (§18.5)
   - the audit-of-sensitive-reads list
7. **Integration register.** Write `docs/integrations/INTEGRATION_REGISTER.md` from §20: each integration, its boundary or adapter, owner, EV gate, the fake implementation used in tests, and the implementing prompt.
8. **Risk and external dependency register.** Verify and extend `planning/risk-register/RISK_AND_EXTERNAL_DEPENDENCY_REGISTER.md`, checking each EV item against §26.2 and §33.4.
9. **Roadmap and acceptance gates.** Verify `planning/implementation-roadmap/IMPLEMENTATION_ROADMAP.md` against §27, then write `docs/acceptance/ACCEPTANCE_GATES.md` with:
   - the phase exit gates from §27
   - the §33.6 must-pass list mapped to the prompts and tests that will prove each item
10. **Traceability matrix skeleton.** Create `docs/traceability/TRACEABILITY_MATRIX.md` with every requirement row set to `Not started`, plus columns for code refs, test refs and evidence.
11. **Questions log.** Record every ambiguity, contradiction or gap found in `docs/decisions/open-questions.md` (question, § refs, options, proposed safe default, owner). Do not resolve any of them by assumption.
12. **Prompt programme check.** Read every prompt file in `planning/prompts/` and confirm each is consistent with the verified catalogue. Propose amendments as a patch for the user's approval. Don't change prompts silently.

## 5. Required Claude Code agents
requirements-traceability-analyst (lead), chief-architect, security-engineer (security plan), database-architect (ownership plan), project-orchestrator.

## 6. Required skills
alt-requirements-traceability, alt-architecture-compliance, data-privacy, mysql-schema-migrations.

## 7. Required external tools
Python 3 with python-docx (run in a throwaway container if it isn't on the host: `docker run --rm -v "$PWD":/w -w /w python:3.12-slim sh -c "pip install python-docx && python3 -I ..."`), and Git.

## 8. Expected files and deliverables
- `scripts/planning/extract_docx.py`
- updated `planning/requirements-analysis/*` (regenerated)
- `docs/database/data-ownership.md`
- `docs/security/security-authorization-plan.md`
- `docs/integrations/INTEGRATION_REGISTER.md`
- `docs/acceptance/ACCEPTANCE_GATES.md`
- `docs/traceability/TRACEABILITY_MATRIX.md`
- `docs/decisions/open-questions.md`
- `docs/evidence/PROMPT_01/` (checksum, section-count proof, review notes)

## 9. Database changes
None.

## 10. Security requirements
The derived text extract stays outside git (`storage/app/private`, git-ignored). The document stays unmodified, verified by the checksum before and after.

## 11. Tenant isolation requirements
The data ownership plan must state the isolation rule for each entity family and each of the four cross-tenant services.

## 12. Automated tests
Add `tests/Unit/Planning/ArchitectureDocumentIntegrityTest.php`. It asserts the document's SHA-256 equals the recorded value, so CI fails if the document changes.

## 13. Manual verification
The user reviews `docs/decisions/open-questions.md` and the proposed prompt amendments, and approves or answers them.

## 14. Acceptance criteria
- AC1: Document located; checksum and version verified and recorded.
- AC2: All 256 numbered sections confirmed read. The coverage appendix maps every section; no implementable section is review-only.
- AC3: Every requirement row verified, each with a § source, owner, DB placement, roles, security, tests, completion and prompt.
- AC4: Every D-xx traced to at least one prompt.
- AC5: Data ownership, security and authorization plan, integration register, acceptance gates and traceability skeleton exist and cite §.
- AC6: Open questions logged. No decision changed or invented.
- AC7: The integrity test passes in CI.

## 15. Dependencies on previous prompts
00 Passed.

## 16. Conditions before proceeding
Prompt 02 may start only after the user has acknowledged the open questions. Answers may come later as long as no question blocks Phase 0.

## 17. Documentation updates
The artefacts listed above, plus the execution register and CHANGELOG.

## 18. Final report requirements
Protocol section D, plus: counts of requirements added, changed and removed; the list of open questions; and any proposed prompt amendments.
