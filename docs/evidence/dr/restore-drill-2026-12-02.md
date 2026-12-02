# Single-school restore drill — 2 December 2026 (Prompt 11 task 5, AC2)

- Requirements: BAK-02, BAK-01; §19, §19.3, D-36 (RPO 1 hour, single-school RTO 4 hours).
- Environment: local Docker test stack (Q-084 safe default (a): no VPS in Phase 0). MySQL 8.4.13. Three provisioned schools (drill-a, drill-b, drill-c). Encrypted off-server copy in the `offsite` rest-server container.
- Script: `tests/backup/run.sh` (`make backup-test`). Earlier runs the same day (11:05, 12:32 and 12:55 UTC) gave the same results. The run passed 68 checks with 0 failures (final run, 13:54 UTC, on the final code and images after both review rounds); output is in `docs/evidence/PROMPT_11/test-output/backup/results.txt`.
- This is an automated drill. A person repeating it with the runbook (Prompt 11 §13) is still open: see `docs/evidence/PROMPT_11/MANUAL_CHECK.md`.

## Timeline (UTC)

| Time | Event |
|---|---|
| 13:55:09–13:55:20 | Nightly backup: central database, three schools (one export job and one encrypted artefact each), file storage, retention |
| after 11:07:23 | Write A: marker account `drill.after-backup` in drill-a. It is **not** in the nightly dump; it can only come back from binary logs |
| 13:55:47 | **Point in time T** chosen. The expected per-table checksums of drill-a are taken at T |
| after T | Write B: `drill.after-target` |
| 13:55:52 | Binary logs shipped off-server. This is the newest shipped event |
| after 11:08:08 | Write C: `drill.unshipped` (written after the last shipment) |
| 13:55:57 | **Simulated loss of the server** (F) |

## Results

| Check | Point-in-time restore to T | "Latest" restore |
|---|---|---|
| Target | new `alt_restore_<ULID>` (isolated) | new `alt_restore_<ULID>` (isolated) |
| Source | nightly dump finished 13:55:12, plus 1 binary log file replayed | same |
| Write A (after the dump) | **present** (recovered from binary logs) | present |
| Write B (after T) | **absent**, as it must be | present |
| Write C (after the last shipment) | absent | **absent**: this is the data-loss window |
| Per-table checksums equal those taken at T | **yes**: 19 tables, 353 rows | n/a (no fixed point) |
| Copy unchanged since the agent restored it | yes | yes |
| Smoke login (application hasher, `drill.staff`) | passed | passed |
| School text that looks like a DEFINER clause, restored byte for byte | yes | yes |
| Other schools and the central database unchanged (checksummed before and after) | yes | yes |
| Agent restore time | 5 s | 5 s |
| Request to verified (compared with the RTO) | **12 s** | **24 s** |
| Within the 4-hour RTO (D-36) | **yes** | **yes** |

## Data-loss window (RPO)

- **Measured:** F − newest shipped event = 13:55:57 − 13:55:52 = **5 seconds**. Write C, made in that window, is the only write lost.
- **Recorded by the application:** `rpo_window_seconds` = 21. This is the restore request time minus the newest shipped event. In production the moment of failure is not known, so the request time is a conservative upper bound.
- **Worst case by design:** the 15-minute shipping interval plus the shipping time (seconds here). That is well inside the 1-hour D-36 target. The BinlogShippingStale alert fires if no shipment has succeeded for 30 minutes.
- **Without binary logs**, the loss would have run back to the nightly dump: 13:55:12 here, up to about 24 hours in normal operation. Write A proves the binary logs close that gap.

## Also proven in the same run

- **Failed restore:** a point in time later than the newest shipped event is refused. Its half-loaded copy is dropped, and no `alt_restore_*` database is left behind.
- **Account isolation:** the restore account cannot read or write a live school or the central database. A binary-log row event aimed at a live school is refused for it, while the same event aimed at its own copy is applied (control). The backup account cannot change school data, the registry or the backup history.
- **One school per artefact:** each snapshot holds one file. The drill-a dump contains none of drill-b's data, and has no `CREATE DATABASE` or `USE`.
- **Encryption:** no school text and no SQL is readable in the off-server repository. A wrong key opens nothing.
- **Q-023:** the central dump ends with the issuance-hold insert.

Key rotation drill (SEC-02): `docs/evidence/dr/key-rotation-drill.md`.
