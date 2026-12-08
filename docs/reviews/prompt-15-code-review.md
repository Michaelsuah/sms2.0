# Prompt 15 — Independent code review (code-reviewer)

- **Scope:** `git diff main...HEAD` on `prompt/15-academic-structure` (commits 17f8960, 0f4e714, bbd4d85): `app/Modules/AcademicCalendar/**`, `app/Modules/SchoolConfig/**`, the tenant migration `2026_12_08_100001_create_academic_calendar_tables.php`, `routes/academic.php`, `routes/school-config.php`, the FeatureCatalog / provisioning hook / setup checklist changes, and the tests (`tests/Feature/AcademicCalendar`, `tests/Feature/SchoolConfig`, `tests/Acceptance/Prompt15`, both isolation files, `tests/e2e/academic-structure.spec.ts`), plus the changed Prompt 12 acceptance test and `tests/e2e/onboarding.spec.ts`.
- **Requirements:** ACS-01 to ACS-07, PLT-04.
- **Architecture:** §5, §8.3, §9.11–§9.11.7, §10.3, §10.3.2, §10.4.12, §16.2, §18.5, §22/§22.1, §30, §33.2. Decisions D-38, D-60 (row 10), D15-1 (as claimed in ADR 0020). ADR 0020.
- **Reviewer:** code-reviewer agent. Read-only; no code was changed.
- **Tests:** none were run by the reviewer. The shared `sms20-test` stack was in use by another full run, so this is a static review of the code and the tests.
- **Working tree note:** at review time the tree held uncommitted changes outside the reviewed commits: `docs/adr/0020-academic-structure.md` (untracked) and a comment-only renumbering `D15-9` → `D15-3` in the Prompt 12 test and `onboarding.spec.ts`.

## Verdict: REQUEST CHANGES

There is 1 blocking finding (C15-1). The maker-checker correction approves in one transaction and applies the change in another. If the apply step fails after the approval has been committed, the correction is left `Pending` with its approval `Approved` and never consumed. Approve, reject, withdraw and expiry all refuse it from then on. Because only one correction may wait at a time, that structure cannot be corrected again without editing the database.

The rest is careful, well-structured work:

- Nothing in the hierarchy is hardcoded: depth, labels and counts all come from `StructureDefinition`.
- Final examinations are a separate table with a unique node link (§9.11.2).
- A copy into a new year is a fresh structure with new ids (§9.11.3).
- `build()` and `recordReference()` take the same structure row lock (§9.11.4).
- A correction keeps node ids, refuses depth changes and moves, refuses to remove a part that records use, binds the approval to `base_version` plus the exact after-configuration, and the framework refuses the requester as approver (§9.11.5, D-60).
- Every service method re-checks role + permission + staff-of-resolved-school + feature state, and every Livewire component re-authorizes on hydrate.
- The curriculum "future only" rule is defined and tested.
- The provisioning hook honestly creates nothing (Q-027).

## §33.2 foundation check

| Foundation | Result |
|---|---|
| Database-per-school; no school-operational data in the central DB | PASS. All ten tables are tenant migrations. The isolation test asserts they are absent from central. `approval_requests` used by the FK is the tenant table. |
| Codes/IDs permanent strings | PASS. ULIDs; `catalog_key` and `subject_ref` are permanent strings; correction references are `SC-YYYY-NNNN`. |
| Issued documents immutable; audit append-only | PASS with a nit (C15-12): `structure_correction_requests` is mutable, but the append-only audit log holds the before/after. |
| Authorization server-side (role + permission + scope + feature) | PASS. `AcademicAuthority` and `SchoolConfigAuthority` are checked inside every action. Components use `AuthorizesComponent` and `FeatureGatedComponent`. Ids are looked up in the resolved school only. |
| Four domains | PASS. All 8 routes are in `tests/Authorization/matrix.php`. |
| Billing vs school finance | N/A. The operating currency is a school setting only. |
| No binaries in MySQL | PASS. The logo goes to FileStore. |
| Deactivation never deletes | PASS. Levels with history are retired, not deleted. Only Draft structures and years are purged. |
| No invented values / EV gates | PASS. There are no starter templates and no national curriculum; "No national curriculum is built in" is shown. Promotion and graduation references are null until Prompt 22. |

## Findings

### C15-1 — BLOCKING — A failure between approval and apply leaves a correction permanently stuck

- **Where:** `app/Modules/AcademicCalendar/Actions/StructureCorrections.php:94-134` (`approve()`). `ApprovalService::approve` at :111 commits in its own transaction. The apply transaction at :117-133 runs afterwards. `sync()` at :163-175 only expires *Pending* approvals.
- **Scenario:**
  1. A correction removes an unused Period 6. The approver clicks Approve. `plan()` at :108 passes, and `ApprovalService::approve` commits the approval as `Approved`.
  2. Before the apply transaction takes the structure row lock, a teacher records the first attendance against Period 6. `recordReference` holds the same row lock, so the attendance commits first.
  3. Inside the apply transaction, `StructureWriter::correct()` → `plan()` now finds Period 6 in use and throws `AcademicRefused`, and the transaction rolls back. A version change from a concurrent correction (see C15-5), or any DB error inside `correct()`, has the same effect.
  4. The correction row stays `Pending` while its `ApprovalRequest` is `Approved` and unconsumed. From then on:
     - Approving again throws `LogicException('This request is no longer pending')`.
     - `reject()` and `cancel()` throw the same error from the framework.
     - `sync()` never marks it expired, because the approval is not `Pending`.
     - `request()` refuses every new correction: "A correction of this structure is already waiting".
  5. The structure can no longer be corrected through the product.
- **Why it matters:** §9.11.5 and §18.5 make the correction workflow the *only* way to change a locked structure (ACS-05). Governance rule 9 lists academic calculations and structure as critical.
- **Fix (either option):**
  - (a) Run `approvals->approve` and the apply step in **one** tenant transaction (the connection is the same, so they nest). Keep the self-approval refusal audit outside the transaction by checking the requester before opening it, which ApprovalService already does before its own transaction. Then a failed apply also rolls the approval decision back.
  - (b) On apply failure, mark the correction `failed`/`expired` in its own transaction, and let `sync()` treat `Approved` + `executed_at IS NULL` + past the `approval_execute_within_hours` window as expired.
  - With either option, add a test that makes `correct()` throw after approval, for example a reference to a removed node inserted between the approval and the apply. The test asserts that a new correction can be requested afterwards.

### C15-2 — SHOULD-FIX — "A level is in at most one Active year" (D15-1, ADR 0020 §6) can be bypassed after activation

- **Where:**
  - `AcademicStructures.php:36-54` (`create`), `:57-66` (`setLevels`), `:88-117` (`copy`) and `linkLevels` at :146-164.
  - The only check is at activation, `AcademicYears.php:88-98`.
  - The DB unique key `one_structure_per_level_per_year` is per year only.
- **Scenario:** The school allows concurrent Active years. Level SSS is in Active year 2026/2027. Active year "TVET 2026" has an unlocked structure. The admin opens that structure and adds SSS with `setLevels`, or creates a new structure in TVET 2026 with SSS, or copies a structure into it. No check runs, so SSS is now in two Active years. `AcademicCalendar::currentYearFor()` then silently picks the later one, and attendance and grades for SSS can be recorded against either year.
- **Fix:** Put the activation clash check in one helper. Call it from `linkLevels` whenever the structure's year is Active, under the same activation serialisation (see C15-4). Add tests for the clash at activation, which is untested today, and for adding a level after activation.

### C15-3 — SHOULD-FIX — `recordReference` resolves node → structure outside the lock; updates bypass the lock entirely

- **Where:** `app/Modules/AcademicCalendar/Api/StructureLock.php:52-74` and `Api/ReferencesAcademicStructure.php:25-37`.
- **Scenario 1 (race):**
  1. Request A: a teacher saves the first attendance. `recordReference` reads node N → structure S without a lock (:55-57).
  2. Request B: the admin presses Save in the builder. `build()` locks S, and `StructureWriter::replace()` deletes every node, including N, and recreates them with new ids. B commits.
  3. A then takes the lock, sees S unlocked and locks it, then inserts its record pointing at the deleted N. The trait does not require the referencing module to have an FK, and the test stub `p15_reference_stubs` has none. The result is a locked structure whose first record points at nothing. With an FK, the teacher gets a 500 instead.
- **Scenario 2:** the trait hooks only `creating`. A later `update()` that moves an existing attendance or grade row to another node or examination skips the Active-year check and the lock. So does a record created with a null reference and filled in later.
- **Fix:**
  - After `lockForUpdate()`, re-read the node or exam with `where('academic_structure_id', $structureId)` and throw `StructureNotUsable::notFound()` if it is gone.
  - Also hook `updating` when the reference columns are dirty.
  - Document in the trait that referencing tables must carry FKs to `structure_nodes` / `final_examinations`.

### C15-4 — SHOULD-FIX — The one-Active-year rule under concurrency relies on a gap-lock deadlock, which the user sees as a 500

- **Where:** `AcademicYears.php:66-104`. `lockForUpdate()` at :72 selects zero rows when no year is Active.
- **Scenario:** With no Active year, two administrators start two Draft years at the same moment. Under InnoDB REPEATABLE READ both `SELECT … WHERE status='active' FOR UPDATE` statements take compatible gap locks on the `(status, starts_on)` index. Each `UPDATE … status='active'` then needs an insert-intention lock in that gap, so MySQL reports a deadlock and rolls one back.
- **Consequences:** The invariant holds, but only by accident of the index and isolation level. Under READ COMMITTED, or with the index removed, both would succeed. The loser receives a `QueryException`, which `AcademicPage::attempt()` (`Livewire/AcademicPage.php:52-86`) does not catch, so the user sees an error page. No test covers the race.
- **Fix:** Serialise on a row that always exists, for example `SELECT … FOR UPDATE` on the `school_settings` `academic` row, or use a named lock (`GET_LOCK('academic-activation')`). Optionally use `transaction(…, attempts: 3)`. Record the mechanism in ADR 0020 §6 and add a test that pins the expectation. `nextReference()` (`StructureCorrections.php:197`) has the same gap-lock pattern.

### C15-5 — SHOULD-FIX — Correction request, reject and withdraw are split across transactions

- **Where:** `StructureCorrections.php:55-91` (`request`), `:136-148` (`reject`), `:150-160` (`cancel`).
- **Scenarios:**
  - `request()` opens the `ApprovalRequest` (:78) *before* and *outside* the transaction that creates the correction row (:80). If the insert fails (a reference collision under concurrency, a DB error), an orphan pending `locked_structure_change` approval remains for the structure with no correction row.
  - The "already waiting" check (:66) is not under a lock. Two simultaneous requests can both create pending corrections. The second is caught later by the version check, which is safe, but it can trigger C15-1 if the race falls between :105 and :119.
  - `reject()` and `cancel()` commit the framework decision and then save the correction row separately. A failure between the two leaves the same mismatch as C15-1.
- **Fix:** Wrap each method in one tenant transaction that takes `AcademicStructure::lockForUpdate()` first. The tenant `approval_requests` table is on the same connection, so the framework call nests safely.

### C15-6 — SHOULD-FIX — Builder Save is not atomic; `setLevels` has no under-lock re-check

- **Where:**
  - `Livewire/StructurePage.php:205-218`: `setLevels()` and `build()` run as two separate transactions.
  - `Actions/AcademicStructures.php:57-66`: `setLevels` calls `assertEditable` outside the transaction and never takes the row lock, unlike `build` and `delete`.
- **Scenario:** The level change commits, then `build()` fails (date error, or locked meanwhile). The user sees an error, but the level group was already changed and audited. Separately, a first referencing record can lock the structure between `assertEditable` and the level write, so the level group of a locked structure changes.
- **Fix:** Give `AcademicStructures` one method that saves both levels and definition, under a single row lock and transaction, with the `assertEditable` re-check inside.

### C15-7 — SHOULD-FIX (completion, not code) — Referenced decisions and the prompt's documentation are missing from the branch

- **Where:**
  - `docs/decisions/2026-12-08-prompt-15-decisions.md` is cited by the Prompt 12 test (D15-9, being renamed D15-3 in the working tree) and implicitly by ADR 0020 ("AfroLandTech confirmed … as D15-1"). It does not exist.
  - `docs/adr/0020-academic-structure.md` is untracked. Prompt §8 names "ADR 0014", so the renumbering should be noted.
  - `docs/modules/academic-structure.md`, the quick guide "Set up your academic year", the CHANGELOG entry and `docs/evidence/PROMPT_15/` (including the §13 manual observation) are absent.
- **Assessment:** The register honestly says "In progress", so nothing is presented as complete. But a confirmed decision (D15-1) is asserted without its record. Governance rule 2 requires that record before merge.
- **Fix:** Commit the decisions file with AfroLandTech's actual confirmations, or mark them as open questions. Then commit the ADR, module doc, guide, CHANGELOG and evidence before closing the prompt.

### C15-8 — NIT — `attempt()` catches every `LogicException` / `InvalidArgumentException`

- **Where:** `Livewire/AcademicPage.php:74-78`; `SchoolConfig/Livewire/ConfigPage.php:115-117`.
- **Scenario:** Programming errors that subclass these exceptions (`DomainException`, `LengthException`, `OutOfRangeException`, `BadMethodCallException`, Carbon's `InvalidFormatException`) are shown to the user as raw messages and never reach error reporting.
- **Fix:** Catch the framework's specific refusals instead, for example a small `ApprovalRefused` exception type, or map known messages.

### C15-9 — NIT — `CorrectionsPage::render()` writes on every render

- **Where:** `Livewire/CorrectionsPage.php:67-72`. `sync()` is called for up to 50 rows on every render or poll, each doing a refresh and a possible save.
- **Fix:** Expire pending corrections in the scheduler, or sync only `Pending` rows in one query.

### C15-10 — NIT — Curriculum "future only" check is outside the transaction

- **Where:** `Actions/Curricula.php:43, 62, 78`. `requireOpen()` runs before the write transaction.
- **Scenario:** A first attendance record can lock the year's structure between the check and the write. The window is tiny and the effect is small, but the rule is about never relabelling.
- **Fix:** Take a shared lock (`sharedLock()`) on the affected `academic_structures` rows inside the transaction before writing.

### C15-11 — NIT — Arch test (AC4) blind spots

- **Where:** `tests/Acceptance/Prompt15/Ac4AcademicCalendarApiOnlyTest.php:26-47`.
- **Detail:** The test scans only `app/` and `routes/`. It matches fully qualified names and quoted table names. Grouped imports (`use App\Modules\AcademicCalendar\{Models\StructureNode}`) and table names built by concatenation are not caught. Acceptable for now, with negative controls present.
- **Fix:** Consider adding a negative control for grouped imports when Prompts 19/20 land.

### C15-12 — NIT — Minor data-handling points

- `structure_correction_requests` has no append-only or immutability trigger, so `before_config` and `after_config` can be updated by code. The audit log keeps an immutable copy, but a trigger blocking UPDATE of those two columns would match the Prompt 13 pattern.
- The logo is stored as uploaded. EXIF metadata (for example GPS) is kept, and replaced logos are never pruned. Consider re-encoding through GD.
- The accent colour has no contrast check (§30.5), unlike the primary colour.

## Prompt 12 test and onboarding spec change

The change is justified and is not a weakening:

- `Ac2ProvisioningProducesEveryArtefactTest.php` still asserts the *exact* set of non-done steps, now `['sms_allocation' => 'pending_hook']`. It also asserts the hook's recorded detail (`hook`, `checklist_step = pending`, `default_configuration` starting with `empty (Q-027)`). That is stricter than the old `owner_prompt` check.
- The e2e spec asserts both `academic_structure = done` and `sms_allocation = pending_hook`.
- The hook really runs and records honestly that it creates nothing (Q-027).

The only defect is the decision reference (D15-9 / D15-3) to a file that does not exist; see C15-7.

## Tests versus §12

| §12 item | Covered by | Assessment |
|---|---|---|
| Each §9.11.1 example modelled | Ac1 tests 30, 44, 57 | Yes. |
| An exam is not a period | Ac1 test 104 | Yes: no node row, absent from `periods()`. |
| 2027/28 changes don't alter 2026/27 | Ac2 test 30 | Yes: full definition equality and version. |
| Lock on first referencing record (test-only model) | Ac2 tests 50 and 65; StructureLifecycleTest 95 | Yes, sequential only. No concurrency test (C15-3, C15-4). |
| Locked edit rejected; correction before/after; requester ≠ approver | Ac2 tests 77 and 92; CorrectionsTest | Yes. Failure-after-approval path untested (C15-1). |
| Curriculum change future only | Ac3 test 50; CurriculaAndLevelsTest | Yes. |
| Arch test against fixed period identifiers | Ac4 | Yes, with negative controls. |
| Levels mix numeric and descriptive | Ac3 test 40 | Yes. |

No skipped, todo or weakened tests were found. There are no TODO, FIXME or placeholder strings in the delivered paths.
