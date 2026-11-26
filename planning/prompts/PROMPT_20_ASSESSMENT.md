# PROMPT 20 — Grade submission, examinations, formulas, Assessment Components and descriptive assessment

## 1. Purpose
Implement the core grading model: one final period grade per subject per period, plus a separate semester final examination grade. Add the grade status workflow and correction rules, school-configurable formulas through a safe expression engine, the optional Assessment Components (D-50), and descriptive assessment for early grades (D-38).

## 2. Architecture sections to review
§10.4 module table, §10.4.1, §10.4.2, §10.4.3, §10.4.6, §10.4.7, §10.4.11, §10.4.12, §9.11.2, §9.11.4, §9.11.7, §10.3.2, §14.3.3 (offline grades remain Draft until accepted), §16.2 (Authorized Correction, manage academic rules), §22 and §22.1, D-38, D-50, §10.6.1 (financial category never an input).

## 3. Implementation objectives
- Exactly two grade record types: period grade entry and semester exam entry.
- Semester and annual results are always calculated, never typed.
- Formulas are school-defined expressions (not presets), approved by the school and locked once results exist.
- Grade statuses: Draft → Submitted → Reviewed → Finalized → Correction Requested → Authorized Correction.
- Optional components calculate the period grade.
- Descriptive levels never use numeric rules.

## 4. Detailed tasks
1. **Period grade entry.**
   - Select Academic Year → Class → Subject → Period. Only the subject teacher (class-subject assignment) or authorized staff can enter.
   - A grid of students with a numeric input (scale configured per level, e.g. 0–100). Save Draft and Submit.
   - Draft is editable only by the entering teacher. Submitted is locked to the teacher.
   - If the school enables review, a reviewer marks Reviewed. Finalize (authorized role) locks the grade.
   - The first grade locks the structure.
2. **Semester final exam scheduling and entry.** Examination Management covers scheduling of the semester final examination (§10.4 module table; depends on Timetable and Class-Subject, §21) and grade entry with the same workflow against the `final_examinations` entity (Prompt 15). It is never modelled as a period.
3. **Status model and corrections.**
   - `grade_records` (period or exam type, value, status, version).
   - Any change after Draft creates an append-only `grade_changes` row: previous and new value, status at change, user, time, reason (mandatory), optional reason category, approval reference where required, and a parent-facing explanation for finalized grades. It also emits a `GradeChanged` event; Prompt 21 implements the alerts and recalculations.
   - Changing a Finalized grade requires a Correction Request and the **Authorized Correction** permission.
4. **Formula engine (IR-02).**
   - Whitelisted grammar: numbers, + − × ÷, parentheses, `min`, `max`, `round(x, n)`, `avg(...)`, and variables `P1..Pn` (periods of the semester in order), `PERIOD_AVG`, `EXAM`, `SEM1`, `SEM2`.
   - Parse to an AST and evaluate with decimal arithmetic. Rounding is configurable.
   - No `eval` and no PHP function calls.
   - Rule sets: `grading_formulas` (semester formula, annual formula; per level, per academic year; version; status Draft → Approved; approved_by/at). Changing one for an in-progress year after results exist goes through the structure-correction-style workflow (§10.4.3). Creating or changing formulas, scales and components requires the "manage academic rules" permission. Every change records the previous and new rule, user, time and reason, and produces a new version (§10.4.8, §16.2).
   - Golden tests: School A `((P1+P2+P3)/3)+(EXAM/2)` exactly as written in §10.4.3. The document gives no numbers for School B's weighting, so any School-B-style weighting is a test-only fixture labelled as such. The illustrative averages in §10.4.4.B are not golden data.
   - Optional AfroLandTech starter templates are copied as drafts and never auto-applied.
5. **Grade scales and remarks.** Grade boundaries and remark bands per level (configurable). No Liberia-wide default is imposed.
6. **Result calculation service.** Calculates semester results, annual results, subject averages and the overall average **only from Finalized grades**. Stores the calculated values with the formula version used. Recalculates on `GradeChanged` for finalized grades. Financial category is never an input (arch test: the Results module can't import Finance).
7. **Assessment Components (D-50, activatable capability).**
   - Per level and subject group: components (classwork, homework, quiz, test, project, CA, midterm…), each with max mark, weight and expected entries per period.
   - Teachers record component marks. The approved component formula (same engine, approval and locking) calculates the period grade, which then follows the normal workflow.
   - Online Learning marks reach components only by explicit import (wired in Prompt 31).
   - Schools without components enter the period grade directly.
8. **Descriptive assessment (D-38).**
   - Per descriptive level: descriptor scale (e.g. Exceeding/Meeting/Developing/Beginning), learning domains or competencies, a descriptor per domain per period, and teacher comments.
   - No numeric calculation. Promotion is by approved decision (Prompt 22). Report-card template support comes in Prompt 21.
   - Numeric and descriptive levels coexist.
9. **Offline compatibility.** Expose a grade sync endpoint for period-grade Drafts (§14.2 lists period/term grade entry as the offline-suitable grade function) with idempotency, used by Prompt 30. Offline grades are Drafts until the server accepts them. If the server value is already finalized or changed, the server wins, and the discard is logged in the grade audit and the teacher is notified (§14.3.4). Implement the rule now.

## 5. Required Claude Code agents
academic-rules-specialist (lead), laravel-backend-engineer, livewire-frontend-engineer, security-engineer (formula engine review), code-reviewer.

## 6. Required skills
academic-calculations, laravel-module-development, laravel-security, pest-testing, api-development.

## 7. Required external tools
An expression parser (in-house, or symfony/expression-language **with a strictly whitelisted provider and no function or object access**, decided by ADR), bcmath or brick/math, Pest (fuzzing via a data provider).

## 8. Expected files and deliverables
`app/Modules/Assessment/**` (grades, exams, workflow), `app/Modules/Grading/**` (formulas, scales, engine), `app/Modules/AssessmentComponents/**`, `app/Modules/DescriptiveAssessment/**`, UIs, ADR 0016 (formula engine), golden fixtures, and docs.

## 9. Database changes
Tenant: `grade_records`, `grade_changes` (append-only), `grade_reviews`, `grading_formulas`, `grade_scales`, `grade_scale_bands`, `calculated_results` (semester, annual, subject average, overall; with formula version), `assessment_components`, `component_marks`, `descriptor_scales`, `learning_domains`, `descriptive_assessments`, `teacher_comments`, `grade_sync_batches`.

## 10. Security requirements
- The formula engine can't execute code (fuzz tests).
- Assignment-scoped entry.
- Authorized Correction is a segregated permission.
- Change history is append-only.
- Finalization only by an authorized role.

## 11. Tenant isolation requirements
Isolation tests for grade routes, the sync endpoint and calculation jobs.

## 12. Automated tests
- Workflow transitions, with forbidden transitions rejected.
- Draft editable only by its owner.
- Corrections require permission and a reason, and create change rows.
- Golden formula tests (School A and B).
- Results only from finalized grades.
- Formula locking.
- Fuzz: 1,000 random strings never execute code and either parse or reject.
- Components compute the period grade.
- Descriptive levels have no numeric path.
- Offline server-wins discard is logged.
- Arch: Results does not depend on Finance.
- Isolation.

## 13. Manual verification
A teacher enters, submits and finalizes Period 1 for Mathematics. The admin configures the School A formula and checks the calculated semester result against a hand calculation.

## 14. Acceptance criteria
- AC1: Two grade record types only; exams are not periods.
- AC2: Status workflow and correction rules exactly per §10.4.6.
- AC3: School-defined formulas through a safe engine, approved and locked, with golden tests passing.
- AC4: Components (D-50) and descriptive assessment (D-38) work within the unchanged core pipeline.
- AC5: Security review of the engine passed. Isolation passes.

## 15. Dependencies on previous prompts
15, 17, 18 Passed.

## 16. Conditions before proceeding
None.

## 17. Documentation updates
Module docs, ADR 0016, a teacher quick guide "Entering grades", an admin guide "Setting up your grading formula", CHANGELOG and the register.

## 18. Final report requirements
Protocol section D, plus golden test tables.
