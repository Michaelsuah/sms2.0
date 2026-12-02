# Prompt 10 code review: geographic registries, permanent codes, governance assignments

- **Reviewer:** code-reviewer (independent agent), 1 December 2026.
- **Branch:** `prompt/10-geographic-registries`. The working tree was compared with `main`, including untracked files.
- **Requirements:** GEO-01, GEO-02, GEO-03, GEO-06, GOV-01, AUZ-04, LID-03 (prefix helper).
- **Sections:** §8.5, §8.6.4, §8.8.5, §16.4, §33.6, D-39, D-52, D-70.
- **Method:** I read the diff, ADR 0013 and the session decisions. I ran no tests, because a full run was in progress.
- **Resolution:** see `docs/evidence/PROMPT_10/REVIEW_RESOLUTION.md`.

## Verdict: Approve with changes

I found no code defect that blocks the merge.

- **Code allocation** is correct. The counter is read `FOR UPDATE` inside the caller's transaction. A refused allocation rolls back. Counter rows are inserted only when missing. The outer transaction retries up to 3 times.
- **Lock order** cannot deadlock: county X for districts; district S, then county S, then counter X for schools.
- **Permanence** is covered by model guards plus CHECK constraints, and D-52 by `sequence BETWEEN 1 AND 99`.
- **D-39 redistricting** is append-only and resolves by date.
- **GeoScope** reads the assignments on every call with no cache. District and county scope map to `CurrentDistrict::asOf()`, not to the code prefix.
- **Livewire** authorises on mount and on hydrate, and the services authorise again.
- I found no TODOs or placeholders.
- **Edited tests:** none were weakened.
  - Prompt 08 AC1 is extended under the D9-1 rule and stays exact.
  - The matrix and the arch allow-list only add rows, each with a § reason.

The acceptance tests assert every item of the prompt's §12.

## Findings

| ID | Severity | Location | Problem | Fix |
|---|---|---|---|---|
| C10-1 | Should fix | `Assignments/GovernanceAssignments.php` (next-level check) | The next-level-officer rule is checked only on the acting assignment's start date. If the covering officer's own assignment ends, or the school is redistricted, during the acting period, the acting scope continues | Require the covering assignment (and, for a Principal, the school's district assignment) to span the whole acting period. End dependent acting assignments when the covering one is ended, with an audit event. Add tests |
| C10-2 | Should fix | `Actions/RegistryAuthority.php` | A console actor skips the permission and feature checks whenever `runningInConsole()` is true, which includes queue workers, the scheduler and tinker | Allow-list the commands, exclude queue workers, add an arch test |
| C10-3 | Should fix | `tests/Feature/Registry/RegistryScreensTest.php` | No test checks hydrate-time refusal after the permission is revoked, or the read-only feature state | Add both tests |
| C10-4 | Should fix (completion gate) | `docs/evidence/PROMPT_10/` | Evidence is missing, including the concurrency output | Store the evidence, `REPORT.md` and `MANUAL_CHECK.md` |
| C10-5 | Nit | `RegistryService::limitWarnings` | The log warning is written inside the transaction: it repeats on a deadlock retry and is still written on a dry run or rollback | `afterCommit` |
| C10-6 | Nit | `GovernanceAssignments` | No deadlock retries. `reassign()` writes `ended` + `assigned` with no link between the old and new holder. The migration comment lists an unused `reassigned` event | Pass 3 attempts. Write a `reassigned` event, or correct the comment |
| C10-7 | Nit | `RegistryService::reassign` (Q-118) | A future-dated reassignment cannot be cancelled before it takes effect | Document it, or add a cancel action |
| C10-8 | Nit | `Assignments/VacancyDetector.php` | A suspended account still fills a post | Exclude suspended accounts |
| C10-9 | Nit | `RegistryService::setStatus` | Deactivating a district gives no warning while schools or a DEO are still assigned to it | Return a warning |
| C10-10 | Nit | ADR 0013 §2, N10-7 | A raw update can change a code to another valid pair; immutability triggers have no follow-up ID | Add P10-F10 (Prompt 38) |
| C10-11 | Nit | untracked `docs/evidence/PROMPT_16/requirement-verification.md` | A stray file from an earlier branch | Do not commit it with Prompt 10 |
