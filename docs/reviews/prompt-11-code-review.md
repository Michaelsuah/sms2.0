# Prompt 11 — code review

- Reviewer: code-reviewer agent (independent).
- Date: 2 December 2026.
- Scope: the uncommitted tree on `prompt/11-backup-monitoring`. The reviewer only read files and ran a scratch bash experiment.
- **Verdict (first pass): changes required. There are 2 blocking items.** Resolutions are in `docs/evidence/PROMPT_11/REVIEW_RESOLUTION.md`; the re-review is at the end of this file.

## Blocking

| ID | Finding | Requirement |
|---|---|---|
| C11-B1 | **errexit is ignored on every scheduled path.** Steps were called on the left of `\|\|`, including the `( set -e; … )` subshells, so bash ignores `set -e` inside them. Worst case: a failed `restic snapshots` during the nightly `prune` would mark every backup and export `expired` and still exit 0. A failing `checksum_others` would record `others_unchanged=1` without checking anything | BAK-01, BAK-02, §19.1 |
| C11-B2 | **One global lock** covered binlog shipping, the nightly run and restores. A long nightly would delay the 15-minute shipment by up to 60 minutes, and the shipment then gave up | D-36 RPO, §19.3 |

## Should-fix

| ID | Finding |
|---|---|
| C11-S1 | The daemon restarted the binlog streamer while holding the lock descriptor. mysqlbinlog inherited it, so every later locked operation blocked |
| C11-S2 | A restore that failed after loading, or a verification that threw, left a full `alt_restore_*` copy behind |
| C11-S3 | A late agent could overwrite a drill the application had already marked `failed` after a timeout |
| C11-S4 | The hold message named a command that does not exist (`backup:release-issuance-hold`) |
| C11-S5 | The retention test only checked the exit code. It never checked which rows became expired |
| C11-S6 | No test replayed `BINLOG` row events with the restore account (`REPLICATION_APPLIER`) against a live school |
| C11-S7 | nginx was not idempotent: certbot `--nginx` edited the site file, and every re-run reverted it |
| C11-S8 | `exec mysqlbinlog` skipped the EXIT trap, so each restart left an option file with the password behind |

## Nits

- NULL binlog coordinates.
- `--skip-gtids` not set.
- The `find \| while … && rm` pipeline status.
- Stale comments (`RestoreConnectionTest`, "same MySQL version").
- The RPO window was measured from the school's last event rather than the newest shipped event.
- The "never PHP-FPM" claim for the restore password.

## Checklist (§33.2)

- No placeholders were presented as complete.
- No invented capacity figures; thresholds are labelled.
- No binary data in MySQL.
- Account isolation for restores is sound.
- The authorization gate is strong.
- Alert tests have a firing case and a quiet case.
- Retention is tested against an independently computed expectation.
- The incomplete items (evidence, Phase 0 exit document, sign-off, human check) were correctly not claimed.

## Re-review (2 December 2026)

**Verdict: Approve with nits. B1 and B2 are resolved and no item is Blocking.**

- **Checked:**
  - Every operation now runs as its own process, with errexit active at top level and EXIT hooks.
  - `with_lock` runs outside any `||` context.
  - Children inherit the lock and skip re-locking, so there is no self-deadlock.
  - The daemon holds no lock.
  - `mark_expired` refuses an empty listing.
  - Failed restores drop their copy, and the final update is conditional.
- **Should-fix S1–S3 and the nits:** all fixed. See `docs/evidence/PROMPT_11/REVIEW_RESOLUTION.md`.
