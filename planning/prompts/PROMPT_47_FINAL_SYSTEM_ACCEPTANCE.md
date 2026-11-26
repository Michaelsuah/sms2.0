# PROMPT 47 — Final system acceptance and production readiness

## 1. Purpose
Formally verify that AfroLandTech SMS 2.0 implements the v1.4 architecture: every in-scope requirement and every confirmed decision is implemented, tested and evidenced (or correctly gated by its external validation, with the safe interim behaviour). Confirm production readiness, and produce the acceptance record for AfroLandTech's sign-off.

## 2. Architecture sections to review
All sections, especially §21.1, §22.1, §25.1, §26.0, §26.2, §29 (module inventory, activation classification, responsibility matrix), §32 (decision register), §33 (handoff, foundations, must-pass list, deferred items, V1.4 notes).

## 3. Implementation objectives
An independent, evidence-based acceptance verdict, with no requirement silently omitted and no placeholder presented as complete.

## 4. Detailed tasks
1. **Document integrity.** Verify the architecture document checksum is unchanged since Prompt 01.
2. **Requirements.** Regenerate the catalogue and coverage matrix. For **every** row, the requirements-traceability-analyst confirms:
   - code reference
   - passing test reference
   - evidence path
   - status of Done, Gated-EV (gate verified in production config) or Deferred-by-decision (§28, §33.5 reference)

   Any Partial or Not started row → NO-GO.
3. **Decisions.** For each D-01–D-71 (excluding the unused IDs), verify the implementation and a test (`DECISION_TRACE.md` → evidence). Spot-check the confirmed v1.4 values in code and config:
   - 120-day offboarding with a day-106 warning
   - website offline and directory Inactive at Cancelled status (D-22)
   - 99-district limit
   - the index contains only hashes and minimal metadata
   - Jitsi only on a separate server
   - credits never expire
   - 500-credit emergency allowance per term with recovery
   - USD default with USD/LRD payments
   - Active-on-snapshot-date billing eligibility (D-67)
   - selection-order allocation
   - RPO 1 h, RTO 4 h/8 h targets met in drills
   - 99.5% internal target measured
   - descriptive assessment
   - practical accounting with no GL screens
   - aggregated-only governance with 1–4 suppression and expiring grants
   - mandatory MFA for the D-61 roles
   - the D-71 line
3b. **Module inventory (§29.A).** Every module row exists in the feature catalog with the correct activation class (F, B, C or P), DB placement and security notes. Responsibility matrix §29.C spot-checked against the permission matrix.
4. **Foundations (§33.2).** Each of the 12 foundations verified by an architecture test or review evidence.
5. **Must-pass (§33.6).** Re-run the pre-pilot suite against production-like staging, plus production smoke tests. All green.
6. **Security.** No open Critical or High findings. Medium findings accepted in writing. Isolation coverage 100%.
7. **Operations.** Restore drills within targets in the last 30 days. Monitoring and alert drill done. Runbooks verified. On-call established.
8. **External validations.** Current status of every EV item, and confirmation that each gated capability is in its safe interim behaviour in production configuration. Also the status of every entry in `docs/decisions/open-questions.md` (answered, or carried as a condition in the acceptance record).
9. **Usability.** Pilot exit report findings are addressed or scheduled.
10. **Acceptance record.** `docs/acceptance/FINAL_ACCEPTANCE.md` contains:
    - verdict (ACCEPT, ACCEPT WITH CONDITIONS, or REJECT)
    - per-phase summary
    - requirement counts by status
    - decision verification table
    - open EV items
    - accepted residual risks
    - known limitations
    - sign-off fields for AfroLandTech management (Claude Code never signs on AfroLandTech's behalf)

## 5. Required Claude Code agents
chief-architect (lead verdict), requirements-traceability-analyst, qa-automation-engineer, security-engineer, infrastructure-dr-engineer, code-reviewer (independent spot checks), project-orchestrator.

## 6. Required skills
alt-architecture-compliance, alt-requirements-traceability, pest-testing, laravel-security, backup-disaster-recovery, release-management.

## 7. Required external tools
The full test toolchain, the monitoring stack, backup tooling.

## 8. Expected files and deliverables
`docs/acceptance/FINAL_ACCEPTANCE.md`, the regenerated coverage matrix and traceability matrix, the decision verification table, and the evidence index.

## 9. Database changes
None.

## 10. Security requirements
- Verification uses synthetic data or approved read-only production checks.
- No production changes in this prompt.

## 11. Tenant isolation requirements
The isolation suite is green, coverage is 100%, and the production weekly smoke test history is reviewed.

## 12. Automated tests
The full suite, the pre-pilot suite, arch tests and the document integrity test, all green on the release tag.

## 13. Manual verification
AfroLandTech reviews the acceptance record and signs.

## 14. Acceptance criteria
- AC1: Every in-scope requirement is Done or correctly Gated-EV or Deferred-by-decision, with evidence. Zero Partial.
- AC2: Every confirmed decision is verified.
- AC3: §33.2 foundations and §33.6 must-pass items are verified.
- AC4: The security and operations criteria are met.
- AC5: The acceptance record has been produced for AfroLandTech's signature.

## 15. Dependencies on previous prompts
All prompts 00–46 are Passed (45 may show items deferred by trigger).

## 16. Conditions before proceeding
None. This is the final prompt.

## 17. Documentation updates
Acceptance record, final CHANGELOG, the execution register closed, and a release tag.

## 18. Final report requirements
Protocol section D, plus the verdict and the counts table.
