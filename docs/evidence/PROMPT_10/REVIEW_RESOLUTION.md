# Prompt 10 — review resolution

Reviews: `docs/reviews/prompt-10-code-review.md` (code-reviewer: Approve with changes) and `docs/reviews/prompt-10-security-review.md` (security-engineer: Approve with changes). Neither had a blocking finding. Tests for the fixes: `tests/Feature/Registry/ReviewFixesTest.php` (14 tests) and `tests/Arch/RegistryConsoleActorTest.php`.

| Finding | Resolution | Evidence |
|---|---|---|
| C10-1 / S10-1 acting scope outlives the covering assignment | Fixed. The covering assignment must span the whole acting period. An acting Principal's school must stay in the DEO's district for the whole period. Ending the covering assignment ends its dependent acting ones. Redistricting a school ends its acting Principal assignments the day before the move | ReviewFixesTest: three tests (whole period; covering ended; redistricting) |
| C10-2 / S10-2 console actor guarded only by `runningInConsole()` | Fixed. Allow-list `registries:import-counties`, which must be the command running in this process (`runningConsoleCommand`), or the testing environment. An arch test keeps console actors in `app/Modules/Registry/Console`. The feature check is not applied to console actors: they are server operators, and the import must work before the catalog is released | ReviewFixesTest "console actor is refused…"; tests/Arch/RegistryConsoleActorTest.php |
| C10-3 / S10-11 hydrate and feature-state refusal tests | Added: permission revoked after mount → next request 403, nothing written; feature back in development → screen and service refuse; suspended governance user → no schools | ReviewFixesTest |
| C10-4 evidence | Stored in this folder | `ACCEPTANCE_CHECKLIST.md`, `REPORT.md` |
| S10-3 history page shows assignment events to registry-only admins | Fixed. Assignment events are shown only with `governance.users_manage` | ReviewFixesTest S10-3 |
| S10-4 an ended assignment can be ended again | Fixed in the service and the model guard. "Cancel before start" (end on the day before the start) is a never-active row | ReviewFixesTest S10-4 and "cancelled before it starts" |
| S10-5 `ScopedSchools` scope/date mismatch | Fixed. The constructor takes the user and the date and builds the scope itself | Ac3/Ac4/isolation tests updated |
| C10-5 log inside the transaction | Fixed (`afterCommit`) | AC2 test (log received 10 times) |
| C10-6 no retries; no link to the successor | Fixed. 3 attempts; a `reassigned` event with the successor id | ReviewFixesTest C10-6; AC4 history list |
| C10-7 future redistricting cannot be cancelled | Documented (ADR 0013 §10, module doc, Q-118) | — |
| C10-8 suspended holder fills a post | Fixed. Vacancy detection counts only active accounts | ReviewFixesTest S10-11/C10-8 |
| C10-9 deactivating a district with schools or officers | Fixed. Warnings are returned and shown | ReviewFixesTest C10-9 |
| C10-10 immutability triggers | Follow-up P10-F10 (Prompt 38) | decisions file |
| C10-11 stray `docs/evidence/PROMPT_16/` | Not committed | git status |
| S10-6 recheck the user on the locked row | Fixed | code (`GovernanceAssignments::assign`) |
| S10-7 child script after boot | Fixed. Environment and database name re-checked after boot | `tests/Fixtures/Registry/create-records.php` |
| S10-8 filters and LIKE | Fixed. Codes must have exact digit counts; LIKE wildcards are escaped | ReviewFixesTest S10-8 |
| S10-9 reason hints | Fixed. "Do not include personal or health details" on every reason field | views |
| S10-10 authorization reference length | Fixed (at least 3 characters). The rest of D-70 stays open (P10-F3) | ReviewFixesTest D-70 |
| Decision: no template holds `registry.manage` | Raised as Q-119; interim: granted individually (§16.1) | open-questions.md |
