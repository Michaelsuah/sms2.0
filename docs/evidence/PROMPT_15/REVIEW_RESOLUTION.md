# Prompt 15 — independent reviews and their resolution

Governance rule 9: Prompt 15 touches authorization (D-60 maker-checker, roles screen), academic calculations' foundation (the structure every grade and attendance record will reference) and uploads (school logo). Three independent reviews ran on 8 December 2026 against commits 17f8960, 0f4e714 and bbd4d85, statically (no reviewer ran tests on the shared stack):

- `docs/reviews/prompt-15-code-review.md`: code-reviewer, **request changes** (1 blocking).
- `docs/reviews/prompt-15-security-review.md`: security-engineer, **no critical or high**; two medium.
- `docs/reviews/prompt-15-architecture-review.md`: chief-architect, **approve with conditions** C-1 to C-6.

Unless another test is named, each regression test is in `tests/Feature/AcademicCalendar/ReviewFindingsTest.php`.

## Code reviewer

| # | Finding | Resolution |
|---|---|---|
| C15-1 (blocking) | The approval was committed in its own transaction before the change was applied. If the change failed, the correction stayed Pending with an unused Approved approval and could never be decided again | **Fixed.** The requester is refused by the framework before any transaction of ours opens, so the refusal audit and alert are kept. For everyone else, the decision, the consumption, the in-place change and the audit records are **one** transaction, with the structure and the correction locked and the plan re-checked. Tests: "C15-1 / S15-1: when applying fails after the approval step …" and "C15-1: the requester is still refused …" |
| C15-2 | With several years in use, a level could be added to a structure of a second Active year | **Fixed.** `linkLevels` refuses a level already in another Active year, under the same ordered year-row lock as activation. Test "C15-2" |
| C15-3 | The reference was looked up before taking the lock, and moving a record to another part was not checked | **Fixed.** Under the structure lock, the node and the examination must still exist in that structure. The trait also checks an `updating` that changes the reference; an update that keeps it is not checked again. Test "C15-3" |
| C15-4 | Two simultaneous activations deadlocked on gap locks (an error page for the loser) | **Fixed.** Every year row is locked in primary-key order; the year being started always exists, so the second activation waits. Not proven by a multi-process test (the Prompt 10 harness needs its own database); reasoning recorded in ADR 0020 §6 |
| C15-5 | Request, reject and withdraw were written in two separate steps; the "already waiting" check was not locked | **Fixed.** Each is one transaction; a request is serialised on the structure row |
| C15-6 | The builder saved levels and parts in two transactions; `setLevels` checked editability without the row lock | **Fixed.** `build(..., $levelIds)` saves both in one transaction; `setLevels` re-checks under the row lock |
| C15-7 | Decisions file, module doc, quick guide, CHANGELOG and evidence missing | **Fixed.** `docs/decisions/2026-12-08-prompt-15-decisions.md`, `docs/modules/academic-structure.md`, `docs/guides/set-up-your-academic-year.md`, CHANGELOG, this folder |
| C15-8 (nit) | `attempt()` turns every LogicException and InvalidArgumentException into a message | **Accepted.** The approval framework and `RoleManager` deliberately throw these for user-facing refusals ("no longer pending", "a reason is required"). Other exceptions still surface as errors |
| C15-9 (nit) | The corrections page writes on render (expiry) | **Accepted.** It only marks an expired request Expired, idempotently, the same rule `sync()` applies before every decision |
| C15-10 (nit) | The curriculum "future only" check ran outside its write transaction | **Fixed.** Checked inside the transaction, with the affected structures locked |
| C15-11 (nit) | The AC4 scan missed grouped imports, `config/` and `database/` | **Fixed.** Grouped imports are refused (negative control added); `config/` and `database/` are scanned, with the four wiring files listed as exemptions. Table names built at run time cannot be found statically (noted in the test) |
| C15-12 (nit) | No immutability for the requested configuration; logo metadata kept; accent colour has no contrast check | Correction requests: **fixed**, requested columns cannot change and a request is never deleted (test "C15-12"). Logo: **fixed** with S15-4. Accent colour: **accepted**, it is never a text background in the current screens; revisit when branding is shown (P15-F6) |

## Security engineer

| # | Severity | Finding | Resolution |
|---|---|---|---|
| S15-1 | Medium | A correction stuck after a failed apply; reject had the same gap | **Fixed** with C15-1 (reject is one transaction too) |
| S15-2 | Medium, decision | One administrator can invite a second account they control and make it an approver | **Interim, fixed:** assigning a role holding an approver or segregated permission raises the security alert `authorization.privileged_role_assigned` and lists those permissions in the audit (test "S15-2"). **Refusal rule:** Q-144 for AfroLandTech |
| S15-3 | Low | A school can lock itself out of administration | **Open:** Q-147 (proposed: refuse removing or suspending the last holder) and follow-up P15-F10 (Prompt 17) |
| S15-4 | Low | Logo stored with metadata and appended data | **Fixed:** re-encoded / stripped with the Prompt 14 `PhotoSanitizer` before storage (test "S15-4"); moving the sanitizer to a shared namespace is P15-F9 |
| S15-5 | Low | Correction request not atomic | **Fixed** with C15-5 |
| S15-6 | Low | No cap on curriculum subjects; invitations not rate-limited | Subjects: **fixed**, at most 100 (test "S15-6"). Invitations: **follow-up** P15-F11 (they already need a recent password confirmation) |
| S15-7 | Low | Registering a record type twice replaced the first; soft-deleted rows ignored | **Fixed** (test "S15-7"); soft-deleted rows count as using a part |
| S15-8–S15-10 | Info | Lookup before permission check on the structure page; future sensitive-read entries in the audit log; test gaps | S15-8 accepted (the page 404s for another school and refuses on mount; no information leaks); S15-9 noted for the reporting prompts; S15-10's missing tests added above |

## Chief architect

| # | Condition | Resolution |
|---|---|---|
| C-1 | Decisions file missing; D15-1 to D15-3 must quote AfroLandTech's answer | Written. The three answers were given in the session through the question dialog on 8 December 2026 (each the recommended option); the stale "D15-9" reference is D15-3 |
| C-2 | "No examination on a period" enforced only in the view | **Fixed** on the server in `StructureDefinition` (test "C-2"), labelled IMPL-REC, Q-145 |
| C-3 | ADR inaccuracies (label lengths, missing Q numbers, docblock pointing to a non-existent test) | Fixed |
| C-4 | Open questions for the interpretations | Q-141 to Q-147 |
| C-5 | Update Q-027 and close P12-F4 | Done |
| C-6 | Evidence, module doc, guide, CHANGELOG, traceability (ACS-04, ACS-06, ACS-07, PLT-04 Partial), register D-60 row 10, manual check | Done; the §13 manual check is **open for a person** (`MANUAL_CHECK.md`) |
| F-1, F-4 | Forward: records keep their reference in their own year and level and store node ids, never sequence numbers | Follow-up P15-F12 (Prompts 19, 20); module doc says so |
| F-2 | AC4 scan coverage | Fixed with C15-11 |
| F-3 | Prompt 17 binding classes to curriculum subjects | Noted under P15-F4 |
| F-5 | Data classification | Correct; stated in ADR 0020 §2 |
| F-6 | The security plan named the permission a third way | Aligned to `academic.structure_correction_approve` (D15-2) |
