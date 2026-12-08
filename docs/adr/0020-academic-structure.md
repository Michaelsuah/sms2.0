# ADR 0020 — Academic years, configurable versioned and lockable structures, levels and curriculum; school configuration base set

- Status: Proposed (Prompt 15). Reviewed on 8 December 2026 by code-reviewer, security-engineer and chief-architect (`docs/evidence/PROMPT_15/REVIEW_RESOLUTION.md`). Accepted when the PR is merged by AfroLandTech.
- **Type:** implementation recommendation. It changes no confirmed decision (D-01…D-71). Every choice the document does not fix is marked **[IMPL-REC]**.
- **Date:** 8 December 2026 (Prompt 15). Session decisions D15-1 to D15-3 are in `docs/decisions/2026-12-08-prompt-15-decisions.md`.
- **Number:** Prompt 15 names this ADR "0014". ADR 0014 already exists (Prompt 10), so this one is 0020, the next free number. Recorded as N15-1.
- Requirements: ACS-01 to ACS-07, PLT-04 (partial, §10). Sections: §5, §8.3, §9.11 and §9.11.1–§9.11.7, §10.3, §10.3.2, §10.4.12, §18.5, §22, §22.1. Decisions: D-38, D-60 (row 10).

## 1. Context

§9.11 forbids a hard-coded academic hierarchy. Each school decides how its year is divided, and the words it uses for the parts: Semester → Period, Semester → Quarter, Terms only, or its own. Each academic year keeps its own structure (§9.11.3). A structure locks once the year is in use and meaningful records exist (§9.11.4). After that it changes only through a two-person correction (§9.11.5, D-60). Final examinations are separate from periods (§9.11.2). Every other module reaches the structure through one contract, never through fixed identifiers (§9.11.6). §10.3.2 adds academic levels from a platform list, each with its own structure, grading model type, subjects and curriculum versions. Curriculum changes apply only to future years.

## 2. Modules and data placement (school database only)

| Where | What |
|---|---|
| `app/Modules/AcademicCalendar` | Years, structures, levels, curricula, corrections (`Actions`); the definition format and writer (`Structure`); the contract for other modules (`Api`); screens (`Livewire`); provisioning hook (`Provisioning`) |
| `app/Modules/SchoolConfig` | School settings (branding, logo, timezone, terminology, operating currency), staff invitations, roles screen, audit log viewer |
| `academic_levels` | Levels the school offers: platform catalog key, the school's name, grading model (`numeric` / `descriptive`), placeholders for promotion and graduation rule sets (Prompt 22), retired flag |
| `academic_years` | Label, dates, status Draft / Active / Closed, who and when activated and closed |
| `academic_structures`, `academic_structure_levels` | One structure per year and level group; `version`; `copied_from_structure_id`; lock time and trigger. A level is in at most one structure per year (unique key) |
| `structure_levels` | The depth labels of a structure (Semester, Period …) |
| `structure_nodes` | The tree: parent, position, running sequence per depth, label, optional dates |
| `final_examinations` | A separate table, one per node at most (§9.11.2). Never a row of `structure_nodes` |
| `curriculum_versions`, `curriculum_subjects` | A version per level from an effective year; subjects with a code, name and core/optional status |
| `structure_correction_requests` | SC-YYYY-NNNN, D-60 approval request, base version, before and after configuration, requester, decider, reasons, times, applied version |

Every table lives in the school database and is classified in `config/data_classification.php`. Correction requests are Category 2: they are part of the academic record's history. `tests/Isolation/AcademicCalendarIsolationTest.php` checks that none of the tables exists centrally.

**Level catalog [IMPL-REC].** The §10.3.2 list (ECE, KG, Primary, JSS, SSS, Alternative, TVET) is defined in code (`AcademicLevelCatalog`) with permanent keys. "Plus additions" are made by AfroLandTech in a release. A school never adds a catalog entry. It names each level it offers in its own words, and may offer the same entry twice (two TVET programmes, for example). The catalog holds no subject, curriculum, grading scale or rule. Its only content is the grading model pre-selected on the form, which the school can always change (D-38).

## 3. The structure definition

A structure is exchanged as one value, `StructureDefinition`: `levels` (depth labels, largest first) and a `nodes` tree. Each node has `id`, `label`, `starts_on`, `ends_on`, an optional `final_exam` and `children`. Every node at the deepest depth is a **period**. The value is validated as a whole: depth labels 1–40 characters, part names 1–60, examination names 1–80; dates in order and inside the year and the parent, siblings not overlapping, examinations inside their node. **[IMPL-REC] limits:** at most 4 depths, 24 parts under one parent and 300 parts in total. These are protection limits, not product rules; no known Liberian structure comes close. The three §9.11.1 examples are generated from the same format (`StructureExamples`); the builder offers them and tests use them. They are never applied automatically.

Final examinations attach to a node above the period depth (Semester 1, for example). **[IMPL-REC]** An examination on a period is refused by `StructureDefinition` on the server, not only hidden in the builder, so a structure with one depth has no examinations (Q-145). Examinations never appear in `periods()` and never have a node id (AC1 test).

## 4. Versioning, copying and editing

- A structure belongs to one year. Copying it into another year creates new rows: labels and shape are copied, dates are not, and `copied_from_structure_id` records the source. Nothing is shared, so a change to 2027/28 cannot alter 2026/27 (AC2).
- While editable (not locked, year not Closed) a structure is rebuilt from the definition on save (`StructureWriter::replace`). Nothing references it yet, so ids do not matter.
- `version` starts at 1 and goes up by one with each applied correction.

## 5. Locking and the reference registry (§9.11.4)

`StructureLock::recordReference()` is called in the same transaction as the first record that points at a node or a final examination. In practice that is a grade, attendance or examination record; those modules arrive in Prompts 19 and 20, and Prompt 15 proves the path with a test-only model. The lock sets `locked_at` and the trigger once, is audited (`academic.structure_locked`) and is never undone. Every edit path calls `assertEditable()` first. A Closed year is read-only even without records.

**[IMPL-REC] registry.** A module declares each referencing model in `StructureReferences` (record type, model, node column, examination column). The `ReferencesAcademicStructure` trait does the call for an Eloquent model. The registry has two jobs:
1. it refuses a reference from an undeclared record type, so a stray call cannot lock a structure;
2. it lets a correction ask whether any record still uses a node or examination it would remove.

**[IMPL-REC] Active year.** A reference is accepted only when the year is Active. §9.11.4 says "locked once the academic year is active **and** meaningful records exist": records are not made in a year still being prepared. This also refuses a NEW reference in a Closed year; changing a record that keeps its reference (a grade corrected after the year closed, Prompt 20) is not affected. Raised as Q-143.

The check runs under the structure row lock, and the node and examination must both still exist in that structure (the builder rewrites parts under the same lock). A record moved to another part is checked again (`updating`). A record type can be registered only once (another model under the same type is refused), and soft-deleted records still count as using a part.

## 6. Active years (D15-1)

By default a school has one Active year. A school setting (`concurrent_active_years` in the `academic` school setting) allows several, for schools whose levels follow different calendars (TVET, for example). Even then a level is in at most one Active year. Activation locks every year row in primary-key order, so a second activation waits for the first instead of deadlocking. Adding a level to a structure of a year that is already Active is checked under the same lock (review C15-2, C15-4). A year becomes Active only when each of its structures has levels and parts. Closing needs a reason and makes the year read-only. AfroLandTech confirmed this reading of "one Active year per level group unless the school configures otherwise" as D15-1.

## 7. Corrections (§9.11.5, D-60 row 10)

1. **Request.** A holder of `academic.structure_manage` sends the complete new definition with a reason of at least 10 characters. `StructureWriter::plan()` checks it at once. Only one request may wait per structure. The request opens a D-60 approval bound to the payload hash of `[base_version, after]`.
2. **Authorization.** A **different** person holding `academic.structure_correction_approve` (D15-2) approves or rejects, with a reason. The approve and reject buttons ask for the password again when the last confirmation is too old. The framework refuses the requester, audits the attempt and raises a security alert. For the requester the framework is called before any transaction of ours opens, so that refusal audit is kept.
3. **Controlled change.** In **one** transaction: the structure and the correction are locked; the correction must still be Pending and the version must match the base version; the plan is checked again; the D-60 decision is recorded, consumed once, and the rows are updated in place (`StructureWriter::correct`), so every id records use stays valid; `version` goes up by one. If anything fails (a record arrived on a part being removed, a version race, a database error), the decision rolls back with it and the correction stays Pending, so it can be decided again, withdrawn or expire (review C15-1). Request, reject and withdraw are each one transaction too; a request is serialised on the structure row, so only one can wait.

The requested columns of a correction (before and after configuration, reason, requester, times) cannot be changed afterwards, and a correction is never deleted (model guard).
4. **Audit.** The correction row and the school audit log keep the previous configuration, the new configuration, requester, approver, times and both reasons.

**[IMPL-REC] correction scope.** A correction may rename depth labels, parts and examinations, change dates, add a part or an examination, and remove one that no record uses. It may not change the number of depths: that is a different structure, configured for a future year (§9.11.4). It may not move a part to another parent, because records under it would change their semester. Raised as Q-142.

Expired requests (the D-60 expiry) are closed by `sync()` when the page is opened.

## 8. Curriculum versions (§10.3.2) **[IMPL-REC] "future"**

A version applies from its effective year until a later version starts. It can be created, changed or removed only while **every** year it would apply to is open for that level (checked inside the write transaction, with those structures locked). Open means a Draft year, or an Active year whose structure for the level is not locked yet: no grade, attendance or examination record exists, so no result can carry the old curriculum. The stricter reading, Draft years only, is Q-146. A Closed year is never open. Past results are therefore never relabelled. A version lists at most 100 subjects (a protection limit). Subject codes are 1–32 characters (letters and digits, then also `_` or `-`; stored upper-case) and unique within the version. The screen says "No national curriculum is built in." AfroLandTech has no starter templates yet, and the prompt forbids applying one automatically, so none exists (§10.3.2, governance rule 5).

A level's grading model cannot change once the level is in a locked structure or a Closed year. A level that was ever used is retired, never deleted.

## 9. Provisioning (Q-027, P12-F4, D15-3)

`alt.onboarding.academic_structure_hook` is `AcademicStructureHook`. It creates **nothing**: no year, no level, no structure. That is the Q-027 safe default, because §9.11.1 forbids a hard-coded hierarchy. It records on the provisioning run that the default is empty and that the school completes the setup checklist step "Academic year and structure". That step is ticked when a structure with levels and parts is saved. AfroLandTech confirmed the consequent change to the Prompt 12 acceptance test as D15-3.

## 10. School configuration base set (PLT-04, partial)

- **Branding.** Display name (at most 80 characters) and two colours. The primary colour must keep white text readable (WCAG contrast ≥ 4.5:1).
- **Logo.** PNG, JPEG or WebP, ≤ 512 KB, 16–2000 px. The type is checked from the content. Metadata and appended data are removed (JPEG and PNG re-encoded, WebP chunks stripped, with the Prompt 14 `PhotoSanitizer`). The file goes through `FileStore`, never into MySQL. **[IMPL-REC]** No SVG, so that no script can be stored.
- **Timezone** from the PHP list (default Africa/Monrovia, display only). **Operating currency** from the supported list (LRD or USD, Prompt 12 defaults).
- **Terminology** for student, guardian, class and class sponsor: 1–30 characters, no markup.
- Every change is audited with its before and after values.
- **Staff invitations** create an account that must be activated, assign roles through `RoleManager` and send the single-use invitation.
- **Roles screen:** custom roles start empty, and RoleManager's rules apply: no self-assignment, and no segregated or approver permission on a role the actor holds. Assigning a role that holds an approver or segregated permission now raises the security alert `authorization.privileged_role_assigned`. Whether such an approver should be refused when the requester created the account or granted the role is Q-144.
- **Audit log viewer:** filters by area (including AfroLandTech support access), dates and person; it shows values as readable lists, never JSON.

Not in Prompt 15: the SMS templates and notification channel preferences that PLT-04 also lists. Prompt 18 owns them (follow-up P15-F1).

## 11. The cross-module contract (§9.11.6)

Other modules use only `App\Modules\AcademicCalendar\Api`. It offers:
- `AcademicCalendar`: years, the current year for a level, `periods`, `nodesAtDepth`, `periodsWithin`, `children`, `node`, `depthLabels`, `finalExaminationFor`, `finalExaminations`, `gradingModel`, `curriculumSubjects` and `isLocked`;
- the value objects `YearRef`, `NodeRef` and `ExamRef`;
- `StructureLock`, `StructureReferences` and the `ReferencesAcademicStructure` trait.

Modules keep node and examination ids and never assume a label, depth or count. The AC4 static scan fails the build when code outside the module imports anything else from it or names its tables. It also fails on a fixed identifier such as `'semester_1'`, `'period-3'` or `PERIOD_1` anywhere in `app/`, `routes/` or the views. Negative controls prove that each rule catches a violation.

## 12. Authorization

Every service call checks five things: school domain, own school, account not suspended, the permission, and the feature state (`academic_year`, `school_configuration`, `users_roles`; released as pilot in catalog VERSION 6). Livewire pages check again on every action. Ids are `#[Locked]` and looked up only in the resolved school. Routes add the permission middleware, except the corrections page, which requesters and approvers both reach and whose actions check their own permission. The matrix (`tests/Authorization/matrix.php`) covers every new route for every role.

## 13. Consequences

- Prompts 19 and 20 must register their record types in `StructureReferences` and use the trait or `recordReference()` in the transaction that creates the record. Until then no real structure can lock.
- Prompt 17 links subjects to `curriculum_subjects.subject_ref`; Prompt 22 fills the promotion and graduation placeholders.
- Changing the number of depths of a structure in use is impossible by design: the school configures the new shape for the next year.
