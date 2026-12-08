# Prompt 15 — architecture review (school configuration, academic years, versioned and lockable structure, levels, curriculum)

- Reviewer: chief-architect agent (independent of the implementing agent).
- Date: 8 December 2026.
- Scope:
  - `git diff main...HEAD` on `prompt/15-academic-structure` (commits 17f8960, 0f4e714, bbd4d85)
  - the working tree as found during the review: the untracked draft `docs/adr/0020-academic-structure.md` and uncommitted edits to `tests/Acceptance/Prompt08/Ac1CatalogSeededTest.php`, `tests/Acceptance/Prompt12/Ac2ProvisioningProducesEveryArtefactTest.php` and `tests/e2e/onboarding.spec.ts`
  - the files reviewed in detail:
    - `app/Modules/AcademicCalendar/**`, especially `Api/*`, `Structure/*`, `Actions/AcademicYears.php`, `Actions/AcademicStructures.php`, `Actions/StructureCorrections.php`, `Actions/Curricula.php`, `Catalog/AcademicLevelCatalog.php` and `Provisioning/AcademicStructureHook.php`
    - `app/Modules/SchoolConfig/**`
    - the tenant migration `2026_12_08_100001_create_academic_calendar_tables.php`
    - `config/alt.php`, `config/data_classification.php` and `FeatureCatalog` (VERSION 6)
    - `SetupItems`, `ProvisionSchool` and the `ApprovalOperation::LockedStructureChange` wiring
    - `tests/Acceptance/Prompt15/*` and the isolation tests
- Method: static review only. Pest, `make test`, `make e2e` and the test stack were not run, as instructed.
  - § wording was taken from a plain-text extract of the v1.4 .docx: §9.11–§9.11.7, §10.3 (Table: Academic Year & Session Management), §10.3.2, §10.4.12, §18.5 (Table 89), §22, §22.1, and §32 D-60.
  - The .docx was not modified. The digest `planning/architecture-review/ARCHITECTURE_REFERENCE.md` §5 was also used.
- Requirements: ACS-01, ACS-02, ACS-03, ACS-04 (Prompt 15 part), ACS-05, ACS-06 (Prompt 15 part), ACS-07 (Prompt 15 part) and PLT-04 (Prompt 15 part).

## Verdict

| Item | Verdict |
|---|---|
| Prompt 15 architecture compliance (foundations, data placement, D-38, D-49, D-60, §9.11) | **Approve with conditions.** C-1 to C-6 must be met before Prompt 15 is marked Passed. F-1 to F-6 are tracked forward |
| ADR 0020 (draft) | **Accept as an implementation recommendation** once the corrections in C-3 are made. No confirmed decision is changed |
| Prompt 15 completion | **Not yet.** There is no evidence folder, decisions file, module doc, quick guide, traceability update or manual §13 observation (C-6). The register status "In progress" is correct |

## 1. Foundations (§33.2) and confirmed decisions

PASS. No confirmed decision is changed or reinterpreted.

- **Database-per-school (§9.2.1).**
  - All ten new tables are created only by the tenant migration.
  - `AcademicCalendarIsolationTest` checks that none of them exists centrally.
  - School settings use the existing tenant `school_settings` table, and the audit viewer reads `TenantAuditEvent`.
  - No new cross-tenant read path is added.
- **No binary in MySQL.** The logo goes through `FileStore`, and SVG is refused.
- **Append-only history.**
  - A locked structure is never deleted (`purgeDraft` refuses).
  - A correction keeps the before and after configuration, the requester, the approver, the times and both reasons, in `structure_correction_requests` and in the school audit log (§9.11.5).
  - Years in use or Closed are never deleted.
  - Levels that were ever used are retired, never deleted.
- **Authorization (§16, §18.5).**
  - `AcademicAuthority` checks domain, school, account state, permission and feature state on every action. Livewire actions check again.
  - The approve and reject actions ask for the password again when the last confirmation is too old.
- **D-60 row 10 ("changes to locked academic structures").**
  - Wired through `ApprovalService` with `ApprovalOperation::LockedStructureChange`.
  - The approval is bound to `[base_version, after]`, the requester can never approve, it is consumed once, and the version is re-checked under the row lock.
  - The register's D-60 wiring table row 10 still says "wiring in 15". It must be updated (C-6).
- **D-38 / §10.4.12.**
  - The grading model is set per level, numeric or descriptive, and both can exist in one school (AC3 test).
  - The catalog's pre-selected value (descriptive for ECE and KG) is only a form default. The school always chooses, so no learner is forced into numeric grading. **IMPL-REC**, recorded in ADR 0020 §2.
- **D-49.** `school_configuration`, `users_roles` and `academic_year` stay `base`. Moving them to `pilot` in catalog VERSION 6 follows D9-1 ("the prompt that builds a module moves it to pilot"). The matching update to the Prompt 08 acceptance list adds entries only and weakens nothing.
- **Governance rule 5 (§10.3.2 "no national curriculum is hardcoded until officially verified").**
  - The level catalog holds no subjects, scales or rules.
  - No starter template is invented, and none could be applied automatically.
  - The screen says "No national curriculum is built in."

## 2. §9.11 point by point

| § | Finding |
|---|---|
| 9.11.1 configurable structure | PASS. Depth labels, depth count and instance counts and names are data (`StructureDefinition`). All three §9.11.1 shapes are modelled (`StructureExamples`, AC1 tests) and only offered in the builder, never applied. The limits of 4 depths, 24 siblings and 300 parts are caps, not a fixed hierarchy. They must be labelled **IMPL-REC** (they are, in ADR 0020 §3) and listed in the decisions file (C-3) |
| 9.11.2 exams are not periods | PASS on the model. `final_examinations` is its own table with a node FK, never a `structure_nodes` row, and the API never returns one from `periods()`. **But see C-2:** the "only above the period depth" rule in the ADR is enforced only by the UI |
| 9.11.3 per-year versions | PASS. `copy()` writes new rows without ids or dates and records `copied_from_structure_id`. No row is shared between years |
| 9.11.4 locking | PASS with an interpretation (C-4). The lock is set once, in the transaction of the first registered referencing record. It is audited and never undone. Every edit path calls `assertEditable()`, which re-reads stored state, and `build()` re-checks under the row lock |
| 9.11.5 correction | PASS with an interpretation (C-4). The order Request → Authorization → Controlled change → Audit is followed. Ids stay stable, so records stay valid |
| 9.11.6 cross-module contract | PASS with hardening (F-2). `Api\AcademicCalendar` returns read-only refs. The AC4 scan forbids imports from outside `Api\`, use of the module's table names and fixed period identifiers, and it has negative controls |
| 9.11.7 separation of concepts | PASS for this prompt. Year, structure, period (deepest node) and final examination are separate. Grade submission, rules, results, promotion and report cards are not built yet and nothing collapses them |

## 3. Answers to the specific questions

1. **"Lock requires an Active year": is it a faithful reading of §9.11.4?** For the lock itself, yes. §9.11.4 needs both conditions ("once an academic year becomes active **and** meaningful academic records have been recorded"), and the code requires both.
   - However, `recordReference()` does more than lock. It **refuses to accept any record** against a Draft or Closed year. §9.11 does not say that. It is an **IMPL-REC** and must be raised as an open question (ADR 0020 already names Q-143, which does not exist yet; see C-4).
   - Refusing Closed years has forward consequences:
     - Prompt 20's correction of finalized grades after the year closes (§10.4.6, §10.4.9, append-only grade changes)
     - any import of historical records into a past year
   - Both would be refused if their models use the trait. Record this in Q-143 and in ADR 0020 §13.
   - Treating a Closed year as read-only even with no records (`assertEditable`) is also stricter than §9.11.4. It is acceptable, but must be labelled **IMPL-REC**.
2. **Correction scope:** same depth count, no moving parts, no removal of used parts.
   - This is an interpretation, because §9.11.5 does not limit what a correction may change. It must be labelled **IMPL-REC** and raised as an open question (ADR 0020 §7 names Q-142, which is not yet in `open-questions.md`; see C-4).
   - The rule that adding parts after the lock is allowed is the most sensitive part. §9.11.4 gives "Periods 1–6 to Quarters 1–4" as the forbidden example, and adding a "Period 7" to a locked year changes counts that Prompt 20/21 formulas depend on.
   - Ask AfroLandTech which of these a correction may do: (a) rename, re-date, add and remove unused parts (the current behaviour); (b) rename and re-date only. Keep (a) as the interim default, because a correction is two-person controlled in any case.
   - Note for Prompts 20 and 21: `sequence` is renumbered when a part is added. No module may store `sequence` as an identifier, only node ids.
3. **Level catalog in code (`AcademicLevelCatalog`).** Acceptable as an **IMPL-REC**. §10.3.2 says "platform-managed list", and §22.1 makes the *choice* school-configurable and the list AfroLandTech's.
   - The catalogue row ACS-07 says CDB+SDB. A code constant changed by release is consistent with how `FeatureCatalog` is handled.
   - ADR 0020 §2 records it. No open question is needed, but the traceability row must say "list in code, changed by release".
4. **Curriculum "future only".**
   - The implementation treats a year as open when it is Draft, or Active with an unlocked structure for the level.
   - §10.3.2 says "applies only to future academic years". An Active year is not a future year in the plain reading.
   - The rationale is sound: no record exists, so no past result can be relabelled. But it is an **IMPL-REC** and must be raised as an open question with the strict alternative ("Draft years only") (C-4).
5. **Q-027 provisioning hook.**
   - Q-027's safe default is "an empty draft plus a setup-checklist item; nothing active until the school confirms". The hook creates nothing at all and relies on the checklist step. That is a faithful, more conservative reading: no hierarchy, year or level is invented (§9.11.1).
   - Record in Q-027's row that "empty draft" was implemented as "no records" (C-5).
   - The Prompt 12 acceptance test now expects `done` with `default_configuration` starting "empty (Q-027)" instead of `pending_hook`. That is a correct update for a hook delivered by its owning prompt, and it asserts more than before, not less.
   - Rule 50-testing still requires a recorded decision for an acceptance-test edit. The test and the ADR cite D15-3 in `docs/decisions/2026-12-08-prompt-15-decisions.md`, a file that does not exist (C-1).
6. **Permission name.**
   - The prompt's `academic.structure.approve_correction`, the catalog's `academic.structure_correction_approve` (Prompt 07, D-60 wiring table, `docs/security/permission-catalog.md`) and the security plan's `school.academic.structure_approve_correction` all name the same permission.
   - §9.11.5 and §18.5 name no permission. The catalog name is an implementation identifier, not a product decision.
   - **No open question is needed.** Record the mapping as a Prompt 15 note (the ADR's "D15-2") and keep the catalog name, which is already in force. Optionally align `security-authorization-plan.md` line 219.
7. **One Active year per level group.**
   - The prompt's rule is "one Active year per level group unless the school configures otherwise".
   - The code's default is stricter: one Active year in the whole school. `concurrent_active_years` allows several, and a level is still in at most one Active year. Activation serialises with `lockForUpdate`.
   - This is an **IMPL-REC** default that differs from the prompt text. ADR 0020 §6 says AfroLandTech confirmed it as D15-1. That confirmation must exist in writing (C-1). If it does not, record it as an open question with the safe default.
8. **PLT-04 SMS templates and channel preferences.** **Report PLT-04 as Partial (deferred), not as an open question.** `PROMPT_18` §4 explicitly owns "school-configurable SMS templates, §22" and "channel preference per notification type". ADR 0020 §10 and follow-up P15-F1 say so. The traceability row must stay Partial, with Prompt 18 as the owner and Prompt 47 for the §22/§22.1 ownership-matrix test.
9. **ADR number.** 0014 is taken (backup tooling), so 0020 is correct. ADR 0020 records this as N15-1.
10. **Feature catalog.** VERSION 5 → 6, and three base entries go to pilot. PASS (§1, D-49).

## 4. Conditions (before Prompt 15 is marked Passed)

- **C-1 — the decisions file is missing.**
  - ADR 0020 and two edited tests cite D15-1, D15-2 and D15-3 in `docs/decisions/2026-12-08-prompt-15-decisions.md`, and say AfroLandTech "confirmed" D15-1 and D15-3.
  - The file does not exist, and this review cannot verify any AfroLandTech answer.
  - Write the file. Quote AfroLandTech's answer and its date for every item described as confirmed. Any item without a recorded answer goes to `open-questions.md` with its safe default and is labelled IMPL-REC (governance rules 1 and 2). An agent's statement is not an approval.
  - Also, the committed Prompt 12 test (bbd4d85) still says "D15-9". The uncommitted edit fixes it to D15-3, so commit that edit.
- **C-2 — the final-examination depth rule is enforced only in the UI (§16, rule 20-authorization "never rely on hiding UI").**
  - ADR 0020 §3 says final examinations attach above the period depth and a one-depth structure has none. Only `tree-edit.blade.php` (`@elseif (! $isLast)`) and `StructureExamples` honour this.
  - `StructureDefinition::parseNodes` and `StructureWriter::plan` accept a `final_exam` on a period node, through a crafted Livewire payload or a correction request.
  - It is still a separate entity, so §9.11.2 is not broken. But the documented rule is not enforced on the server.
  - Either refuse a `final_exam` at the deepest depth in `StructureDefinition`, with a test, or correct the ADR.
  - Whichever you choose, "a one-depth (term-only) structure has no final examinations" is an interpretation of §9.11.2 (which speaks of semester examinations) and must be labelled IMPL-REC, with Q-142 or a new question.
- **C-3 — ADR 0020 accuracy.**
  - §3 says "labels 1–80 characters". The code allows depth labels of 1–40, part labels of 1–60 and examination labels of 1–80.
  - §5 and §7 cite Q-143 and Q-142, which do not exist yet.
  - The status must say who accepted the ADR.
  - The `Api\AcademicCalendar` docblock points to `tests/Arch/AcademicCalendarContractTest.php`, which does not exist. The real test is `tests/Acceptance/Prompt15/Ac4AcademicCalendarApiOnlyTest.php`.
- **C-4 — open questions to add to `docs/decisions/open-questions.md`.** Each has the current behaviour as its safe default, labelled IMPL-REC:
  - (a) correction scope (§9.11.5), including adding parts after the lock;
  - (b) refusing records against Draft and Closed years, with the Prompt 20 grade-correction consequence (§9.11.4);
  - (c) "future years" for curriculum versions including an Active year whose structure is unlocked (§10.3.2);
  - (d) no final examination in a one-depth structure (§9.11.2), if kept (C-2);
  - (e) D15-1 if it is not confirmed in writing (C-1).
- **C-5 — the Q-027 row.** Record what the hook does ("no year, level or structure is created; the checklist step stays open until a structure with levels and parts is saved"), and that P12-F4 is closed.
- **C-6 — completion evidence (governance rule 6, protocol section D).** The following do not exist yet:
  - `docs/evidence/PROMPT_15/` (acceptance runs AC1–AC4, isolation, matrix, E2E)
  - `docs/modules/academic-structure.md`
  - the "Set up your academic year" quick guide
  - the CHANGELOG entry
  - traceability rows ACS-01 to ACS-07 and PLT-04 (all still "Not started", except PLT-04 from Prompt 04)
  - the register's D-60 wiring row 10
  - the §13 manual observation of a person configuring "Semester → Period 1–6 + 2 final exams" within 10 minutes. If no person has done it, record it as an open manual check, as in Prompts 10, 12, 13 and 14. It must not be reported as done.
  - Traceability status:
    - ACS-04 and ACS-06 are **Partial**: the lock triggers come in Prompts 19 and 20, and other modules join the contract later.
    - ACS-07 is **Partial**: the subject list comes in Prompt 17, and the components and promotion/graduation rules in Prompts 20 and 22.
    - PLT-04 is **Partial**: Prompts 18 and 47.

## 5. Forward findings (tracked, not blocking)

- **F-1 (Prompts 19 and 20).**
  - The trait locks only in `creating`. A record whose node or examination is changed on update is not checked, so it could move into another structure without locking it.
  - `recordReference()` does not check that the node belongs to the structure of the record's own year and level.
  - Prompts 19 and 20 must either never re-point a record or call `recordReference()` on update. The contract should offer a "node belongs to year and level" check.
- **F-2 (AC4 hardening).** The static scan:
  - misses grouped imports (`use App\Modules\AcademicCalendar\{Models\StructureNode}`)
  - misses table names built dynamically
  - does not scan `config/` or `database/`
  - Today the only uses from outside the module are the service provider and the hook in `config/alt.php`, which is legitimate wiring. Extend the regex and the scanned folders, and allow-list those two classes explicitly.
- **F-3 (Prompt 17).** Subject and class-subject assignment do not lock a structure or a curriculum version. If Prompt 17 binds classes to `curriculum_subjects`, decide whether that use limits curriculum edits under C-4(c).
- **F-4 (Prompts 20 and 21).** Corrections change `sequence` and may add periods (C-4(a)). Formulas and grade sheets must use node ids and the API's order, never `sequence` or a count captured earlier.
- **F-5.** `structure_correction_requests` is Category 2. That is consistent with Q-134 (the school's own correction history stays in its locked database). The other nine tables are Category 1 with `academic_record` and `retention_verified = false`, so they are never purged while EV-01 is open. PASS. Note it in the module doc.
- **F-6.** `docs/security/security-authorization-plan.md` line 219 uses a third name for the correction permission. Align it with the catalog name.

## 6. Sign-off

Architecture compliance: **approve with conditions** (C-1 to C-6). Once the conditions are met, the chief architect re-checks C-1, C-2 and C-4 only. Disputed points go to AfroLandTech.
