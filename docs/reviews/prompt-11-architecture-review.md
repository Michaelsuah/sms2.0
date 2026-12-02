# Prompt 11 — architecture review and Phase 0 exit sign-off

- Reviewer: chief-architect agent (independent of the implementing agent).
- Date: 2 December 2026.
- Scope: the uncommitted tree on `prompt/11-backup-monitoring`: ADRs 0014–0016, `docs/decisions/2026-12-02-prompt-11-decisions.md`, the central migrations `2026_12_02_100001` and `2026_12_02_100002`, `tests/Arch/CentralTableAllowListTest.php`, the agent's export gate (`infra/backup/lib/dump.sh`), the provisioning gate (`infra/kvm4/lib/common.sh`, `provision.env.example`), the code and security reviews, `REVIEW_RESOLUTION.md`, the restore drill record, `requirement-verification.md` and `docs/evidence/PHASE_0_EXIT.md`.
- Method: read-only. No containers, `make` targets or tests were run. The authoritative .docx could not be text-extracted in this session (the read-only hook blocks the extraction command), so § wording comes from the v1.4 digest (`planning/architecture-review/ARCHITECTURE_REFERENCE.md`), `docs/acceptance/ACCEPTANCE_GATES.md` and the prompt text.
- Requirements: BAK-01, BAK-02, EXP-01, SEC-01, SEC-02, INF-01, INF-02, INF-03 (part), OPS-06.

## Verdicts

| Item | Verdict |
|---|---|
| Prompt 11 architecture compliance (design, ADRs, data placement, decisions) | **PASS with conditions** (A-1 to A-4 below) |
| Phase 0 exit sign-off (§27, OPS-06, Prompt 11 AC5) | **NOT APPROVED yet.** It is withheld until the evidence it cites exists (condition G-1). This is not a design objection |

## 1. ADRs are implementation recommendations (§32, governance rule 2)

PASS.
- ADR 0014 (backup tooling), 0015 (monitoring) and 0016 (provisioning scripts) each state "Type: implementation recommendation… changes no confirmed decision". Every choice the document leaves open is tagged **[IMPL-REC]**. Items that only restate the document are left untagged: ADR 0014 B7 (D-45 refusal) and B14 (§18.5 keys), and ADR 0015 M4 (the given thresholds) and M9 (recipients are EV-20).
- Confirmed decisions are applied as written:
  - D-05: KVM 4 is the target.
  - D-36: RPO 1 h, RTO 4 h for one school and 8 h for the platform, file RPO 24 h (`config/alt.php` `backup.targets`, commented "targets, not guarantees").
  - D-37: 99.5 %, internal only.
  - D-45 and D-54: see §4 of this review.
- Numbering deviation: the prompt names ADRs 0012 and 0013, but those numbers were already taken by Prompts 09 and 10. The deviation is recorded in ADR 0014 ("Numbering"), ADR 0015 and decision note N11-1. Accepted.
- Nit (no condition): in ADR 0014 the row B16 appears before B15.

## 2. Data placement (§9.2, §9.2.1, §19.1, §19.3)

PASS.
- `export_jobs` fits §9.2.1 CDB "tenant export history" and §19.1 ("export history … kept in the central platform database").
- `backup_runs` and `restore_drills` are Platform Administration records (§8.2 (A) "backups"; §19.3 "results recorded"). Neither holds school operational data. Their columns are:
  - identifiers, timings and sizes;
  - checksums, per-table row counts and table checksums;
  - a sanitized error (S11-7 strips quoted values and URL userinfo).
- `issuance_holds` serves central code counters (§8.5, §10.2.2 "never reused"; Q-023 safe default). It is a central control record. `released_by` is an operator display name, which is acceptable for a console-only action (S11-13).
- All four tables are on the central allow-list with § justification (`tests/Arch/CentralTableAllowListTest.php`). The §33.2 database-per-school foundation is intact.
- No binary data is stored in MySQL. Artefacts live in the encrypted restic repository (§33.2 "no binary files in MySQL").
- The `alt_restore_*` copies are short-lived restore targets, not a second home for school data. They expire after 24 h (S11-3), are dropped on failure, and are never registered as a tenant (S11-4). See condition A-3.

## 3. Backup agent and restore verifier under Q-005 safe default (a) (§9.2.1, §9.3, §19.1)

PASS.
- The agent and the verifier are not a new normal-operation cross-tenant service. The four §9.2.1 readers are unchanged:
  - The agent runs outside the application under its own MySQL account. The web/queue account `alt_app` gets no new right (ADR 0014 B5).
  - Each run handles exactly one database (one school per artefact, §19.1).
  - Every run, export and restore leaves a central record. Restore requests, verification and system exports also write the audit log (`RestoreRequests`, `RestoreVerifier`, `TenantExportPipeline`, `RestoreTenantCommand`).
  - The verifier reaches only `alt_restore_*`, refuses web requests, and is enforced by grants.
- This matches Q-005 (a): "an explicit, permission-gated, audited platform operation on one tenant", and Q-005 already lists backup and export.
- The `--verify-others` checksum pass reads integrity metadata only (`CHECKSUM TABLE`, row counts) and extracts no content. It is acceptable as part of the same audited operation.
- The cross-tenant injection path S11-6 is fixed (identifier quoting).
- Condition A-1 applies: Q-005 is still open, so this classification depends on the safe default.

## 4. D-45, D-54 and nothing invented (§26.2, §33.4)

PASS.
- **D-45** is enforced in two places:
  - The application refuses manual exports (`ManualExportUnavailable`). No route, menu or command exposes one.
  - The agent refuses a `manual` job without an approver different from the requester (`dump.sh` line 116; test "a manual export without a D-45 approval is refused and recorded").
  - The two-person approval, the reason and the D-46 notice are Prompt 13 (P11-F1).
- **D-54**:
  - Provisioning stops if a live media package is installed (`common.sh` line 117).
  - The runbook states that live media never runs on the host.
  - No media component was added. The dpkg-only scope of the check is recorded (S11-20).
- **EV-20 and EV-21**:
  - The production destination, credentials, recipients, mail relay and domains are required inputs and are not invented.
  - The gate refuses a run without a committed, unexpired `AUTHORIZED` record that names the script and the host.
  - The S11-8 hardening is applied.
- **MEASURE-ME**: the buffer pool, `max_connections` and `maxmemory` are `MEASURE-ME` markers that stop a real run. No KVM 4 capacity figure is claimed (§19.2.4).
- **Thresholds** from the document or the prompt are used as given. All the others are tagged "rec" in the rules (ADR 0015 M4). Peak hours are Q-120.

## 5. Phase 0 exit (§27, OPS-06)

**The design and the deferrals are honest.** PHASE_0_EXIT.md correctly does not claim any of the following:
- a VPS: Q-084 (a), D11-1, EV-20/EV-21, Prompt 43;
- the human §13 drill: D11-2, `MANUAL_CHECK.md` is OPEN;
- the restore cadence: Q-088, Prompt 39;
- any capacity figure.

The "PASS (local)" label on the restore gate is accurate. MFA and feature-state are labelled as programme additions, matching `ACCEPTANCE_GATES.md`.

**Sign-off is withheld because the evidence the document relies on is not stored** (governance rule 6, CLAUDE.md non-negotiable 7). At review time `docs/evidence/PROMPT_11/` contains only `MANUAL_CHECK.md`, `REVIEW_RESOLUTION.md` and `requirement-verification.md`. These cited files are missing:
- `docs/evidence/PROMPT_11/REPORT.md`, which PHASE_0_EXIT.md cites for the isolation counts.
- `docs/evidence/PROMPT_11/test-output/`, which is cited for:
  - the isolation JUnit;
  - `backup/results.txt`, the 67-check drill output cited by the drill record;
  - `infra/infra-tests.txt`;
  - `monitoring/`;
  - the Prompt 05, 06 and 08 re-runs "in the Prompt 11 suite".
- The re-review: `REVIEW_RESOLUTION.md` says "Re-review: Pending", and the code review defers to it.

Without these files the gates "cross-tenant access tests fail as expected" and "a restore test passes" are asserted, not evidenced. Approving with a condition that the evidence will appear later would present partial work as complete.

## Conditions

| ID | Condition | Blocks |
|---|---|---|
| G-1 | Store the full Prompt 11 evidence: `REPORT.md`, the `test-output/` tree (Pest including Prompt 05/06/08 acceptance, isolation JUnit, `backup/results.txt`, infra, monitoring alert tests and live drill, scanners), the completed `ACCEPTANCE_CHECKLIST.md`, and the re-review results of the code-reviewer and security-engineer appended to `REVIEW_RESOLUTION.md` with no Blocking item open. Then re-request chief-architect sign-off of PHASE_0_EXIT.md | Phase 0 sign-off; Prompt 11 "Passed" |
| A-1 | The Q-005 (a) classification of the agent and verifier stands only while Q-005 is unanswered. If AfroLandTech chooses (b), they become explicitly named services and the tenancy guard rule is updated | Nothing now |
| A-2 | D11-1 (VPS provisioning and restore drill on KVM 4) and S11-2/S11-8 must close before the first school goes live (§19 "restore test before the first school goes live"; Prompt 43). The local drill satisfies Phase 0 under the acknowledged Q-084 (a) safe default, not the go-live gate | Prompt 43 |
| A-3 | `alt_restore_*` copies must remain non-tenant, expiring and outside the resolver. Add the resolver/registry guard refusing the `alt_restore_` prefix (S11-4 suggestion) no later than Prompt 12 | Prompt 12 |
| A-4 | Tenant-level counters (Student IDs, document numbers) must call `IssuanceGuard`, and tenant dumps must carry a school-level hold (P11-F3, §8.5, §10.2.2) | Prompts 16, 27 |

## Foundations checklist (§33.2)

Every item holds:
- database-per-school
- Learner IDs only central (untouched)
- permanent codes (strengthened by the Q-023 hold)
- append-only records (untouched)
- three grade sheets (untouched)
- server-side authorization (console-only, grants enforced)
- four domains (Platform Administration only)
- D-71 (untouched)
- no live media (D-54 check)
- no binaries in MySQL
- snapshots for governance (untouched)
- deactivation never deletes (untouched)

## Sign-off line

The last line of `docs/evidence/PHASE_0_EXIT.md` is left unchanged ("Sign-off: pending …") until G-1 is met.

## Re-review (2 December 2026)

- **G-1 met for the §27 gates.** These were checked by reading the stored files, not by running anything:
  - `docs/evidence/PROMPT_11/test-output/MANIFEST.md`: SHA-256 for every file; run at commit 705ee24 plus the uncommitted tree.
  - `backup/results.txt`: 68 passed, 0 failed.
  - `restore-pit.json`: verified, 11 s, the expected checksums match, other schools unchanged, smoke login passed.
  - `restore-latest.json`: verified, 27 s, measured data-loss window 19 s.
  - `infra/infra-tests.txt`: 31 passed, 0 failed.
  - `monitoring/alert-drill.txt`: 3 live alerts passed.
  - `pest/isolation-junit.xml`: 97 tests, 0 failures.
  - `pest/junit.xml`: 1,073 tests with 1 failure. The only failure is `Ac5PhaseZeroExitTest`, which waits for this sign-off. The Prompt 05 (26), Prompt 06 (90) and Prompt 08 (40) acceptance tests all pass.
- **Re-reviews are recorded** (`REVIEW_RESOLUTION.md`):
  - Code review: approve with nits, all fixed.
  - Security review: pass. R-1 becomes P11-F10 and must close before Prompt 43.
- **A-3 done.** `TenantDatabaseResolver` refuses `alt_restore_*` databases. The isolation test is "the resolver never resolves a school to an isolated restore copy".
- **A-1, A-2 and A-4** are tracked as P11-F12, P11-F11 and P11-F3.
- **The drill record** cites the final run: 11 s and 27 s against the 4-hour RTO, and 5 s of measured data loss against the 1-hour RPO.

**Phase 0 exit: APPROVED with conditions.**
- **C-1:** `docs/evidence/PROMPT_11/REPORT.md` does not exist yet. PHASE_0_EXIT.md cites it for the isolation counts.
  - The final `make test` (including e2e) and `make scan` must refresh `playwright/`, `security/` and `coverage/`. These files are still dated 01:12–01:19 UTC, or 26 November for `trivy-other-images.txt`.
  - Prompt 11 must not be marked "Passed", and no PR may claim complete evidence, until C-1 is done.
  - These suites are not §27 Phase 0 gates, so C-1 does not block this sign-off.
- **C-2:** the VPS restore drill (D11-1) and P11-F10/P11-F11 must be done before the first school goes live (Prompt 43, §19.3).
- **C-3:** the human check D11-2 stays open and must not be reported as done.
- **C-4:** A-1 (P11-F12) and A-4 (P11-F3) remain tracked.

The sign-off line in `docs/evidence/PHASE_0_EXIT.md` has been replaced.
