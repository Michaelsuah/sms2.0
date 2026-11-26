# PROMPT 46 — Documentation and handover

## 1. Purpose
Produce complete, accurate technical, operational and user documentation, so that AfroLandTech staff and future engineers can operate, support, extend and audit AfroLandTech SMS 2.0 without the original implementers.

## 2. Architecture sections to review
§30.3 (in-app help, printable quick guides per role), §33 (handoff notes), §18.5 (incident response), §19 (runbooks), §27 Ongoing (documentation), plus every module section for its user guide.

## 3. Implementation objectives
- Documentation that is current, tested and organised by audience: engineers, operators, support, school users, governance users and the public.
- No documented feature claims a capability that is gated or deferred.

## 4. Detailed tasks
1. **Structure.**
   - `docs/README.md` index
   - `docs/architecture/` (the authoritative document only; read-only and hook-protected, governance rule 1), with the index linking to the digest at `planning/architecture-review/ARCHITECTURE_REFERENCE.md`
   - `docs/adr/` (index)
   - `docs/modules/`, `docs/api/`, `docs/database/` (data ownership, ERD per module generated from migrations)
   - `docs/security/`, `docs/privacy/`
   - `docs/runbooks/` (operations)
   - `docs/user-guides/<role>/`
   - `docs/support/` (support playbooks, FAQ, common errors with reference IDs)
   - `docs/training/`
2. **Engineering handbook.** Setup, the Docker workflow, testing, the Claude Code framework, coding conventions, tenancy rules, adding a module (checklist: feature key, permissions, policies, isolation tests, classification, docs), release process.
3. **Operations.** Every runbook verified by a dry-run walkthrough: provisioning, deployment, rollback, backup, restore (single school and platform), key rotation, incident response, scale playbooks, tile releases, media server, onboarding and offboarding a school, verifying subscription payments, SMS allocation.
4. **User guides (plain language, printable, short).** For each of the 12 dashboard groups, plus registrar, bursar, payroll officer, HR, transport coordinator, librarian, warden, store officer, welfare lead and moderator. Include screenshots from the current UI. Keep them consistent with in-app help pages (contextual help links).
5. **Public help.** Verifying a document, checking a transfer, joining AfroLandTech.
6. **Traceability close-out.** Final `docs/traceability/TRACEABILITY_MATRIX.md`, with every requirement Done, Gated-EV (with gate) or Deferred-by-decision (with reference).
7. **Handover package.**
   - The list of external validations still open (§26.2) with their safe interim states.
   - Open questions.
   - Known limitations.
   - Recommended next steps.
   - Contacts.
8. **Docs QA.** A link checker. Commands in runbooks are copy-paste tested in staging or locally. Screenshots match the current UI.

## 5. Required Claude Code agents
documentation-engineer (lead), chief-architect (review), infrastructure-dr-engineer (runbooks), ux-accessibility-designer (user guide readability), requirements-traceability-analyst.

## 6. Required skills
technical-documentation, alt-requirements-traceability, ux-accessibility.

## 7. Required external tools
A Markdown link checker, a diagram tool (Mermaid), and screenshot capture with Playwright.

## 8. Expected files and deliverables
The full `docs/` tree as above, and the handover package `docs/HANDOVER.md`.

## 9. Database changes
None.

## 10. Security requirements
- No secrets in docs.
- Security-sensitive runbooks are marked internal.
- Public help reveals nothing sensitive.

## 11. Tenant isolation requirements
The engineering handbook's "adding a module" checklist includes the isolation obligations.

## 12. Automated tests
Link checker in CI. A docs build check. Runbook command lint (shellcheck on extracted blocks where feasible).

## 13. Manual verification
An AfroLandTech operator follows the restore and onboarding runbooks unaided. A school user reads a quick guide and completes the task.

## 14. Acceptance criteria
- AC1: Docs exist for every module, runbook and role. Links valid.
- AC2: The traceability matrix is closed, with no unexplained gaps.
- AC3: The handover package is accepted by AfroLandTech.

## 15. Dependencies on previous prompts
44 Passed (45 may continue in parallel).

## 16. Conditions before proceeding
None.

## 17. Documentation updates
This prompt is the documentation update. Also CHANGELOG and the register.

## 18. Final report requirements
Protocol section D, plus documentation coverage counts.
