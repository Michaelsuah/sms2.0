# PROMPT 22 — Promotion engine, simulation, vacation school and graduation (Phase 2 exit)

## 1. Purpose
Implement school-configured promotion rules (no Liberia-wide default), approval and locking, simulation, bulk approval with overrides, vacation school as a separate result type, descriptive-level promotion by decision, history and reports, and graduation management. Then prove that a school can run a full academic year from enrollment to promotion (Phase 2 exit).

## 2. Architecture sections to review
§10.4.8 (complete), §10.4.13 (complete), §10.4.10 (graduation part), §10.2.3 (statuses), §9.11.4–§9.11.5 (locking/correction), §10.4.12 (descriptive promotion), §16.2 (manage academic rules), §17 (promotion and vacation school reports), §21 (Promotion Rules and Graduation dependencies), §27 Phase 2 exit.

## 3. Implementation objectives
- Results can't be finalized into outcomes until the level has an **approved** rule set.
- Rules are evaluated in school order; the first match wins, with a default outcome.
- Simulation writes nothing.
- Approval locks the outcomes.
- Vacation school never overwrites the original yearly result.
- Graduation eligibility follows configured requirements.

## 4. Detailed tasks
1. **Rule model.**
   - `promotion_rule_sets` per level/class and academic year: version, status Draft → Under Review → Approved → Locked, approved_by/at.
   - Components: pass marks and thresholds (school-wide, overridable per level, class or subject), core/optional subjects per level/class and year, required subjects, minimum subjects passed, failure thresholds (core, non-core, total), yearly average threshold, outcomes list with labels (Promoted, Conditionally Promoted, Vacation School Required, Repeat Class, Failed/Not Promoted, Graduated, plus school-defined; each renameable or disableable), ordered rules with conditions, and a default outcome.
   - A rule builder UI with plain-language conditions.
   - "Test run against sample results" before approval.
   - Starter templates: optional, copied as drafts, never auto-applied (§10.4.8 confirmed decision). The §10.4.8 illustrative rule set is a test fixture only, never a seeded default.
2. **Gate.** Block finalization of promotion outcomes for a level without an approved rule set. Show this on the setup checklist (Prompt 12 item).
3. **Evaluation engine.** Consumes the calculated subject yearly results and the annual result (Prompt 20). It never changes grade entry or calculations. Financial category is not an input. Output: proposed outcome per student with the matched rule and explanation.
4. **Simulation (§10.4.13).** Runs the approved rules on current results in a read-only transaction and shows proposed outcomes per class with counts per outcome. It writes nothing; prove this with a test comparing row counts and checksums.
5. **Approval workflow.**
   - Configurable steps (e.g. Class Sponsor review → Principal approval), each audited.
   - Bulk approval of the class list.
   - Individual overrides need a mandatory reason, and the calculated outcome is retained alongside the override.
   - Approved outcomes lock and change only through the controlled correction workflow of §9.11.5 (request, authorization, audit of before/after; §10.4.8).
   - Rule changes create a new version going forward and never alter approved outcomes.
6. **Vacation school.**
   - Required → the failed subjects are listed → vacation school grade entry per listed subject (separate result type linked to the yearly result) → re-evaluation using the school's vacation-school pass mark and rule → Promoted after Vacation School, or Repeat Class.
   - The school configures whether report cards and transcripts show the original result, the vacation result, or both.
7. **Descriptive levels.** Promotion by approved teacher/Principal decision through the same approval workflow, with no numeric rules.
8. **Next-year effects.** Approved outcomes drive next-year enrollment proposals (promote to next class level, repeat, etc.). Approved outcomes appear on Final Yearly sheets (Prompt 21 placeholder replaced).
9. **Over-age, re-entry and alternative pathways.** Placement by the school's approved placement decision with a recorded reason. Never blocked by age. Over-age is a reporting attribute only. Alternative education follows its own level rules.
10. **History and reports.** Promotion history per learner within the school. Cross-school repetition history via the Learner ID (§10.4.13) is not built by adding outcome fields to the Learner Identity Registry, whose fields are fixed by §10.2.2.A. Its data source is an open question for AfroLandTech; until it is answered, the report shows this school's history only and says so. Reports: by class, level and outcome; repetition; vacation school.
11. **Graduation (§10.4.10).**
    - Graduating classes come from the `is_graduating` flag.
    - Requirements per graduating class: the Graduated (or equivalent) outcome, no outstanding failed core subjects or completed vacation school if required, optional manual clearance items, and optional minimum attendance.
    - Candidate list (eligible / not eligible with reasons) → review and overrides (reason, audit) → approval → graduate status, date, "Class of YYYY".
    - Graduates drop out of active rosters and billing runs, and stay in the DB with Graduated status.
    - K-II graduates continue enrollment through normal promotion.
    - Diploma generation is wired in Prompt 27.
12. **Phase 2 exit E2E.** A fixture school runs a full year: enrollment → attendance → period grades → exams → results → three sheets → promotion simulation → approval → vacation school → graduation → next-year enrollment. Write `docs/evidence/PHASE_2_EXIT.md`.

## 5. Required Claude Code agents
academic-rules-specialist (lead), laravel-backend-engineer, livewire-frontend-engineer, qa-automation-engineer (exit E2E), chief-architect (sign-off), code-reviewer.

## 6. Required skills
academic-calculations, pest-testing, playwright-browser-testing, blade-livewire-tailwind.

## 7. Required external tools
Pest, Playwright.

## 8. Expected files and deliverables
`app/Modules/Promotion/**`, `app/Modules/VacationSchool/**`, `app/Modules/Graduation/**`, the rule builder UI, reports, docs, and `docs/evidence/PHASE_2_EXIT.md`.

## 9. Database changes
Tenant: `promotion_rule_sets`, `promotion_rule_components`, `promotion_rules`, `promotion_outcome_labels`, `promotion_runs`, `promotion_proposals`, `promotion_decisions` (with calculated outcome and override), `promotion_approval_steps`, `vacation_school_results`, `graduation_requirements`, `graduation_candidates`, `graduation_approvals`, `graduates`, `placement_decisions`.

## 10. Security requirements
- `academic.manage_rules` for rule changes.
- Approvals are role-gated and audited.
- Overrides need a reason.
- Locked outcomes go through maker-checker correction.

## 11. Tenant isolation requirements
Isolation tests for rule, simulation, approval and graduation routes and jobs.

## 12. Automated tests
- The illustrative rule set fixture yields the expected outcomes for crafted students.
- First-match ordering and the default outcome.
- No approved rules → finalization blocked.
- Simulation writes nothing.
- Override retains the calculated outcome.
- Locked outcomes are immutable except through correction.
- Vacation school separate and display options.
- Descriptive promotion by decision.
- Graduation eligibility with reasons.
- K-II continues enrollment.
- Rule change after approval doesn't alter outcomes.
- Phase 2 exit E2E.

## 13. Manual verification
A Principal runs a simulation, overrides one student with a reason, approves the list, and checks the Final Yearly report cards.

## 14. Acceptance criteria
- AC1: School-configured, approved, versioned, locked rules (no national default).
- AC2: Simulation, bulk approval, overrides and approval steps per §10.4.13.
- AC3: Vacation school and graduation per §10.4.8 and §10.4.10.
- AC4: **§27 Phase 2 exit:** a full academic year runs from enrollment to promotion (evidence signed off).

## 15. Dependencies on previous prompts
19, 20, 21 Passed.

## 16. Conditions before proceeding
None.

## 17. Documentation updates
Module docs, Principal quick guides "Promotion" and "Graduation", CHANGELOG, and the register (tag `phase-2`).

## 18. Final report requirements
Protocol section D, plus the Phase 2 gate verdict.
