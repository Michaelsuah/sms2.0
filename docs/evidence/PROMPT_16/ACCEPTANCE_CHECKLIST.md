# Prompt 16 — acceptance checklist

| Item | Where |
|---|---|
| Test outputs | `docs/evidence/PROMPT_16/test-output/` (manifest with commit and SHA-256; `concurrency-registrations.txt` is the §33.6 evidence) |
| Reviews and their resolution | `REVIEW_RESOLUTION.md` |
| Decisions and notes | `docs/decisions/2026-12-08-prompt-16-decisions.md` (N16-1 to N16-16, P16-F1 to P16-F21) |
| Questions | Q-148 to Q-154 |
| Design | ADR 0021 |
| Manual check (§13) | `MANUAL_CHECK.md`: **open**, for a person |

Runs on 9 December 2026, each alone on a quiet stack. `make test-fast` on 9f1ee3d (after D16-1/D16-2). `make e2e` and `make scan` on the code committed as a855893–a2c7bcc; no screen, route or dependency changed after them:

| Run | Result |
|---|---|
| `make test-fast` | exit 0. Pest 1,468 passed (21,592 assertions), 0 failed, 0 skipped. Isolation group 138 passed. Coverage: `app/Modules` 85.5 %, `app/Support` 90.6 % |
| `make e2e` | exit 0. 65 / 65 passed, desktop and 360 px phone, axe included |
| `make scan` | exit 0. Gitleaks: no leaks. Trivy: 0 vulnerabilities and 0 misconfigurations. composer audit: none. npm audit: none |

| AC | Criterion | Result | Evidence |
|---|---|---|---|
| AC1 | Learner IDs are central, sequential, locked, never reused (D-08, D-52) | PASS | `tests/Acceptance/Prompt16/Ac1LearnerIdTest.php`: one network sequence; central record with a school reference only; permanent, never deleted; retry spends no number; a failed school save never re-issues the number; strict format. `Ac2ConcurrencyTest.php`: 100 parallel registrations give ALT-2026-00000001 to 00000100 with no duplicate or gap. `ReviewFindingsTest` F16-2 / S16-5 (a retry with edited details is refused) |
| AC2 | Student IDs derived per D-52 at issue time, concurrency-safe, never reused, width rule respected | PASS | `Ac2StudentIdTest.php`: 06001001 in 2026 gives `06-01-0001-26-0001`; a sequence per admission year; permanent; rollback leaves no gap; server-side only, inside the transaction; width applies to new IDs only, grows only, 4 to 6 with `config.manage`; exhaustion refused, never truncated; the prefix is the code at issue time. `Ac2ConcurrencyTest.php`: per-school IDs 0001…n with no gap or duplicate (34/33/33) |
| AC3 | Duplicate detection never auto-merges; maker-checker merges with unmerge | PASS | `Ac3MatchingMergeTest.php`: possible matches flagged, never merged; similar details never auto-merge; masked candidates; positive verification reuses the ID; reuse refusals; merge/unmerge round trip; the proposer never approves; rejection changes nothing; school requests only. `ReviewFindingsTest`: C16-1 (a failed execution is rolled back and stays decidable), C16-2 (expiry and withdrawal), S16-1 (an identifier alone reveals no learner) |
| AC4 | Students, guardians, custom fields, lifecycle and admissions foundation work | PASS | `Ac4StudentsLifecycleTest.php`: registration, authority, guardians, custom fields (validation, retirement, no schema change), lifecycle (enrolment, impossible transitions, withdrawal read-only, re-entry here and elsewhere, over-age), admissions to registration. `StudentPagesTest`, `StudentRulesTest`, `tests/e2e/registration.spec.ts` (desktop and mobile). `ReviewFindingsTest`: C16-4, C16-5, C16-6, C16-9, F16-9 (feature states), F16-10 |
| AC5 | Isolation and privacy tests pass; security review passed | PASS | `Ac5PrivacySecurityTest.php` and `tests/Isolation/StudentsIsolationTest.php` (11 tests, including identifier probes from another school). Security review: no critical or high findings; the must-fix S16-2 is fixed; S16-1 is fixed on the safe side with Q-150 (`REVIEW_RESOLUTION.md`) |

## §12 automated tests

| §12 item | Test |
|---|---|
| Concurrency: 100 parallel registrations, 3 tenants | `Ac2ConcurrencyTest.php`; evidence `test-output/concurrency-registrations.txt` |
| Format with leading zeros (06001001, 2026) | AC2 "format: school 06001001 …"; `StudentRulesTest` |
| Width change applies to new IDs only | AC2 "width: a wider setting applies to NEW Student IDs only …" |
| Similar name or DOB never auto-merges | AC3 "similar details never auto-merge …" |
| Positive verification reuses the ID | AC3 "positive verification … reuses the same Learner ID" |
| Merge/unmerge round trip | AC3 "merge/unmerge round trip …" |
| Maker-checker enforcement | AC3 "maker-checker: …" (two tests); `ReviewFindingsTest` C16-1 |
| Lifecycle, withdrawal read-only, re-entry | AC4 lifecycle tests; `ReviewFindingsTest` C16-6, C16-9 |
| Custom fields validate | AC4 custom-field tests |
| Isolation tests | `tests/Isolation/StudentsIsolationTest.php` |

## §10 security and §11 isolation

| Requirement | Evidence |
|---|---|
| The registry holds the minimum data | AC5 "minimisation: the central registry has no guardian, contact … column"; ADR 0021 §2 |
| Match responses are masked | AC3 "the candidate list is masked …"; isolation "B's identity check shows A's learner only as a masked candidate" |
| No browsing or searching of other schools' learners | `ReviewFindingsTest` S16-1 / F16-6; isolation "B cannot probe A's learner …" (Learner ID, Student ID, external identifier) |
| Merges are maker-checker with unmerge | AC3; `ReviewFindingsTest` C16-1, C16-2 |
| Photos restricted (minors) | AC5 photos; `ReviewFindingsTest` S16-6 (pixel cap); C16-3 (a Teacher gets no photo link) |
| Every service call audited and rate-limited | AC5 (rate limit and audit of checks); `ReviewFindingsTest` S16-4 (school requests and external identifiers), S16-9 (review-page reads) |
| Service reads only the registry plus the calling tenant | ADR 0021 §2; isolation "the student tables live only in school databases …" |
| B cannot obtain A's student fields via match | isolation "school B sees none of A's students …" and "B's identity check shows A's learner only as a masked candidate" |
| Student records are tenant-only | isolation tests, `CentralTableAllowListTest` |

## Permission matrix

7 new routes in `tests/Authorization/matrix.php`. In Prompt 16 the Teacher cells for the student list and page are 403 (D16-2).

## Changed earlier tests, each for a recorded reason

- **Prompt 08 AC1:** adds the four pilot entries under the standing D9-1 rule (N16-1).
- **Prompt 15 AC4:** unchanged. It caught F16-1, which is fixed.
- **One acceptance test in `tests/Acceptance/Prompt16` was edited after the reviews, with a recorded decision.** After AfroLandTech's D16-2 (Q-151), the AC4 title "a teacher can view but not register or edit" became "a teacher cannot view (until class assignments, D16-2), register or edit", and the test now also asserts that viewing is refused. This is stricter than before. No other acceptance test was changed.

Nothing was skipped or weakened.
