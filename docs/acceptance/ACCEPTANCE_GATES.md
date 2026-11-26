# Acceptance gates

A gate opens only when every listed item has evidence under `docs/evidence/`. Source: architecture v1.4 §27, §33.6, §8.8.5, §10.11.14, §19.3, §26.2.

§27 says "each phase ends with an exit check", but it states one only for Phases 0, 1 and 2. The exit checks below for Phases 3 to 7 are **implementation recommendations (IMPL-REC)** built from each phase's scope in §27; AfroLandTech is asked to confirm them in `docs/decisions/open-questions.md`.

## 1. Phase exit gates

| Gate | Exit check | Source | Prompts | Proven by |
|---|---|---|---|---|
| Phase 0 | A test school can be provisioned into its own database | §27 (stated) | 05 | Prompt 05 AC1 |
| Phase 0 | Cross-tenant access tests fail as expected | §27 (stated) | 05 | Prompt 05 AC2, AC5; isolation suite in CI (03) |
| Phase 0 | A restore test passes | §27 (stated), §19.3 | 11 | Prompt 11 AC2 |
| Phase 1 | A pilot school can be onboarded, located, configured, and can register learners with correct IDs | §27 (stated) | 12, 14, 15, 16, 17 | Prompt 17 exit scenario; 12 AC1–AC2, 14 AC1, 16 AC1–AC3 |
| Phase 2 | A school can run a full academic year from enrollment to promotion | §27 (stated) | 18–22 | Prompt 22 end-to-end scenario |
| Phase 3 | School finance reconciles in both currencies; restricted funds hold; a payroll period locks; subscription snapshot, selection-order allocation and manual verification work; the D-71 line never touches the central ledger | IMPL-REC from §27, §10.6, §11.8, §13 | 23–26 | Acceptance tests of 23–26 |
| Phase 4 | Documents issue and verify centrally and on the school site; a transfer completes between two tenants; portals show own data only; offline flows pass; holds are unavailable in production (D-40) | IMPL-REC from §27, §10.4.10, §10.9, §14, §15.4, §15.8, §15.9 | 27–30 | Acceptance tests of 27–30 |
| Phase 4A | The §10.11.14 acceptance list, except live sessions | IMPL-REC; list stated in §10.11.14 | 31 | Prompt 31 tests and combined load test |
| Phase 4B | Pilot on a separate server measured and approved before production (D-53, D-54) | §27, §10.11.9 | 32 | EV-14 record; production stays off without it |
| Phase 5 | Public pages show approved data only; the report workflow runs through four levels; no output path bypasses suppression; grants expire automatically | IMPL-REC from §27, §8.6, §15, §17 | 33, 34 | Acceptance tests of 33–34 |
| Phase 6 | Each built module passes its own tests; an inactive module adds no menu, job or load | IMPL-REC from §27, §11 | 35, 36 | Acceptance tests of 35–36 |
| Phase 7 | Only triggered or approved items are built (§19.2.5, D-28, §28) | IMPL-REC from §27 | 45 | Trigger records |

## 2. §33.6: must pass before the first school is onboarded

Prompt 41 runs all 12 as one suite (`tests/Acceptance/PrePilot/`). The "first proven" column is where each is first built.

| # | §33.6 item | First proven | Test that proves it | External input |
|---|---|---|---|---|
| 1 | Cross-tenant isolation: requests, queues, files, exports, map endpoints, all denied | 05 (requests, queues, files), 13 (exports), 14 (map) | Isolation suite, one group per surface | — |
| 2 | Authorization per domain; governance roles blocked from every platform route | 07 | Route-matrix test over every registered platform route | — |
| 3 | Inactive and read-only modules block new transactions on the server | 08 | Feature-state tests; every later module adds its own | — |
| 4 | No duplicate school codes, Learner IDs or Student IDs under parallel creation | 10 (codes), 16 (IDs) | Concurrency tests with parallel processes on MySQL | — |
| 5 | Duplicate detection never auto-merges | 16 | Identity tests, including near-identical names and dates of birth | — |
| 6 | Backup and single-school restore within the RTO target (4 h) | 11 | Timed drill; repeated in 39 | EV-20 for the off-server copy |
| 7 | MFA enforcement, enrollment and recovery for every D-61 role; login refused without a verified second factor | 06 | One data set per role category (six) | — |
| 8 | Deletion date = Cancelled + 120 days; warning at day 106; website offline and directory Inactive at Cancelled | 13 (dates), 33 (real public pages) | Date tests with frozen time; same-transaction test | — |
| 9 | Student ID derivation with leading zeros; a 100th district refused | 16, 10 | Golden derivations (06001001, 04002001) and limit test | — |
| 10 | Onboarding works with the tile service stopped | 14 | Test with the tile service stopped | — |
| 11 | Low-bandwidth, low-end Android usability of onboarding, registration and attendance with real school staff | 41 | Recorded sessions; not automatable | EV-22 |
| 12 | Monitoring and alerting active for CPU, RAM, disk, queues, backups and errors | 11 (local), 43 (production) | Alert drill per signal | EV-20 |

**Order problem, for AfroLandTech (open question N24):** items 8 and 11 need public pages (Phase 5) and attendance (Phase 2), yet the Phase 1 exit speaks of onboarding a pilot school. The programme reads "first school onboarded" in §33.6 as the first real school in production (Prompts 41 to 44), and the Phase 1 exit as a test school. That reading is the safe one; it needs confirmation.

## 3. Gates that also block onboarding or deployment

| Gate | Source | Opens when |
|---|---|---|
| First school onboarding | D-36 (§26.0) | A restore test has passed within the RTO |
| Large onboarding batch | §19.2.4, §24, EV-15 | A capacity review is recorded |
| Production deployment | Governance rule 7, EV-21 | An AfroLandTech authorization record exists in `docs/decisions/deployments/` |
| Signing pilot agreements | §9.10.6 row 2 | The school service agreement states the §9.10 lifecycle, export rights and deletion |
| Results finalized into promotion outcomes | §10.4.8 | The school has approved a rule set for that level |
| Any capability with an EV gate | §26.2 | The external input is recorded; see the risk register |

## 4. Evidence rules
- One file per gate item under `docs/evidence/PROMPT_NN/` or `docs/evidence/PRE_PILOT/`.
- A gate item proven only with a fake is marked so; it does not open a production gate.
- A skipped or weakened test closes the gate again.
