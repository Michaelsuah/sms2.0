# Prompt 11 §13 — manual verification by a person

**Status: OPEN** (deferral D11-2). This needs a person. Claude Code cannot do it, and nothing here is reported as done.

> "A human performs the documented single-school restore following the runbook and confirms the timing."

## Steps

Follow `docs/runbooks/restore-single-school.md`, Part A, on the local development stack. If AfroLandTech provides a
staging VPS with an authorization record, do the same steps there.

1. `make up`. On an existing volume, also run `make migrate` and `make backup-accounts`. Wait until `backup` is healthy.
2. Note the time. Then run a backup now: `docker compose -f compose.yaml -f compose.dev.yaml exec backup alt-backup nightly`.
3. Sign in to a demo school and change something you will recognise, such as a user's name. Note the time (T).
4. Wait at least one minute. Then run `docker compose -f compose.yaml -f compose.dev.yaml exec backup alt-backup binlog-ship`.
5. Start a stopwatch and run:
   `make artisan cmd="backup:restore-tenant demo1 --reason='Manual check' --keep"`
6. Stop the stopwatch when the table prints.
7. Check the following:
   - The status is `verified`.
   - `within_rto` and `within_rpo` are `yes`.
   - `others_unchanged` is empty. It is only checked with `--verify-others`.
   - The restored copy (`alt_restore_…`) contains the change from step 3.
   - The live school is unchanged.
8. Drop the copy (runbook Part A step 5).

## Record

| Field | Value |
|---|---|
| Person | |
| Date | |
| Environment (local / staging) | |
| Stopwatch time (step 5 to 6) | |
| `total_seconds` reported | |
| Within the 4-hour RTO? | |
| Change from step 3 present in the copy? | |
| Live school unchanged? | |
| Signature | |
