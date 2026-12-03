# Prompt 13 — review resolution

Reviews (independent agents, 2 December 2026):

- `docs/reviews/prompt-13-code-review.md`: request changes (1 blocking, 6 should-fix, 5 nits).
- `docs/reviews/prompt-13-security-review.md`: changes required (1 high, 1 medium, 6 low, 3 nits, 3 info).
- `docs/reviews/prompt-13-architecture-review.md`: pass with conditions (5 medium, 5 low, 2 info; conditions G-1 and C-1 to C-4).

Every blocking, high, medium and should-fix finding is resolved below or recorded as a follow-up with its owning prompt. Questions that need AfroLandTech are Q-130 to Q-134 (`docs/decisions/open-questions.md`); each has a safe default that is applied. The regression tests are in `tests/Feature/TenantLifecycle/ReviewFindingsTest.php` (16 tests) and `tests/backup/run.sh` section 2b.

## Code review

| ID | Severity | Resolution | Test |
|---|---|---|---|
| C13-1 | Blocking | `ExecuteTenantDeletion` stores the inventory (rows and files per object) and `purge_started_at` on the request, and writes `tenant.deletion_purge_started` to the audit log, **before** the first row is removed. A refusal before that point fails the request (nothing was removed). After it, every failure leaves the request `executing` with the error (critical log, `tenant.deletion_interrupted`); the hourly scheduler runs it again. The verification is stored and `account_locked_at` recorded before the final transaction, so a run after the account lock only completes the record. `deletion_audit.rows_before` comes from the inventory. `submit` and `refreshBackup` refuse once a purge started, so the backup reference never changes | `ReviewFindingsTest`: C13-1 / A-1 (interrupt after purge, resume, counts, backup reference unchanged); C13-1 refusal before purge |
| C13-2 | Should-fix | Per-request cache lock (`tenant-deletion:<id>`, 7200 s, longer than the 3600 s job timeout); a second copy returns `busy` at once. The job has `tries = 1`; a redelivered copy never runs blindly | C13-2 test |
| C13-3 | Should-fix | The scheduler raises Pending Deletion only when `final_warning_sent_at` is set (query and locked re-check). If the warning step fails, the school stays Archived and the failure is reported | C13-3 test |
| C13-4 | Should-fix | `Publisher::publish` stores a new version as `suspended` while the subject is suspended and replaces the suspended version of its type (`publication.published_suspended`); restore brings back exactly one version per type | C13-4 test |
| C13-5 | Should-fix | `StructuredExportJob::failed()` marks the row failed; a request marks queued or running rows older than 60 minutes failed before checking for one in progress | C13-5 test |
| C13-6 | Should-fix | **[IMPL-REC]** At execution, a pre-deletion backup older than `alt.lifecycle.pre_deletion_backup_max_age_hours` (24) is requested again through the one export pipeline (`DeletionWorkflow::refreshBackup`, audited) and the deletion waits for it. Recorded in ADR 0018 §8 | C13-6 test |
| C13-7 | Should-fix | The platform messages now say a notice is shown on the school's offboarding page and that SMS and email delivery starts with Prompt 18 | — (copy) |
| C13-8 | Nit | Done with S13-6: the requester check is repeated on the locked row | — |
| C13-9 | Nit | Accepted: the token is in the path of a 15-minute, single-use, user-bound link whose hash alone is stored; it is cleared at the claim. Access-log redaction is part of the production web server configuration (Prompt 43) | — |
| C13-10 | Nit | Follow-up P13-F12: Category 3 pre-deletion backups keep ADR 0014 B11 (never pruned automatically) until EV-01 sets their period | — |
| C13-11 | Nit | Done with C13-1: the lock is recorded (`account_locked_at`) and a resumed run only completes the record | C13-1 test |
| C13-12 | Nit | (a) Accepted: the database row stays Ready while Archived because the school can still export; it becomes Archived at deletion. (b) Accepted: "confirm now" covers today. (c) Follow-up P13-F6. (d) Documented: expired snapshots leave the repository at the weekly prune (ADR 0014) | — |

## Security review

| ID | Severity | Resolution | Test |
|---|---|---|---|
| S13-1 | High | **[IMPL-REC, Q-132]** `ExportDownloads::requireDownloadable`: only an approved MANUAL export (approver ≠ requester), only by its requester, never for a Deleted school. Checked at request, at link issue and before the atomic claim; the backup agent's staging query checks the same and fails closed. Scheduled and pre-deletion backups are never downloadable | `ReviewFindingsTest` S13-1; `tests/backup/run.sh` 2b (pre-deletion download refused and recorded; manual export staged and decrypted) |
| S13-2 | Medium | **[IMPL-REC, Q-131]** A school withdraws only a cancellation it requested (`cancellation_requested_by` starts with `school:`); school categories are limited to `school_request`, `school_closed`, `other` on the server and in the form | S13-2 test |
| S13-3 | Low | Follow-up P13-F11 (sign the bundle with an agent-only key; verify `files.tar` against a recorded checksum) before production use of downloads (Prompt 43). Today the private key is offline, the staging directory is not served, and the web tier can only stage what the agent wrote | — |
| S13-4 | Low | Follow-up P13-F11 (tmpfs or streamed staging). Today the staging directory is mode 0700 and removed by the EXIT hook | — |
| S13-5 | Low | `ExportDownloads::expire()` deletes the staged copy of every failed download at once | S13-5 test |
| S13-6 | Low | The requester check is repeated inside the transaction on the locked row | — |
| S13-7 | Low | Accepted: the resolver refuses every purpose for a Deleted school, so the application opens no connection; the lock is now recorded (`account_locked_at`). Ending open connections is an operator step in `docs/runbooks/offboard-a-school.md` | — |
| S13-8 | Low | `exports:expire` opens a Pending Deletion school with the Deletion purpose to remove the expired ZIP | — |
| S13-9 | Nit | Accepted: the token is 48 random characters (≈285 bits); an unkeyed SHA-256 cannot be reversed or guessed | — |
| S13-10 | Nit | `CsvWriter::cell` also neutralises formula characters after leading spaces; the manifest explains the apostrophe (including negative numbers) | S13-10 test |
| S13-11 | Nit | School offboarding actions are limited to ten a minute per person | — |
| S13-12 | Info | Documented (weekly prune) | — |
| S13-13 | Info | Q-133 (staff only; students and parents never) — see A-3 | A-3 test |
| S13-14 | Info | Tests added for S13-1, S13-2 and S13-5, and an HTTP test that a legal-hold notice never appears on the school's offboarding page | S13-14 test |

## Architecture review

| ID | Severity | Resolution | Test |
|---|---|---|---|
| A-1 | Medium | Same fix as C13-1 (inventory before deletion; audit counts from it; resume) | C13-1 / A-1 test |
| A-2 | Medium | Submit step labelled **[IMPL-REC]** in ADR 0018 §8; Q-130 raised (safe default: keep three people). Backup age rule (C13-6) makes the backup "immediately before" | C13-6 test |
| A-3 | Medium | **[IMPL-REC, Q-133]** `SchoolScope::tenantForCode($code, $guard)`: staff use the Offboarding gate, students and parents the subscription-only gate; identity routes likewise | A-3 test; `RouteProtectionTest` |
| A-4 | Medium | The manual export expiry is optional; without one it follows the backup retention policy (ADR 0014 B11). Citation corrected in `config/alt.php` and ADR 0018 | A-4 test |
| A-5 | Medium | Each file class has a `path`; the deletion refuses when a retained class lies inside a purged folder | A-5 test |
| A-6 | Low | Follow-up P13-F9 (before Prompt 26) | — |
| A-7 | Low | IMPL-REC labels added (D-25 "different" Super Administrator, reason categories, 7-day structured export); per-agreement warning period is follow-up P13-F7 | — |
| A-8 | Low | OFF-03 was set to Partial with P13-F8; after the Q-131 answer (3 Dec 2026) the in-app school reactivation request is built and OFF-03 is Done | `AfroLandTechAnswersTest` |
| A-9 | Low | Follow-up P13-F10 (`OPTIMIZE TABLE`; binlogs as Category 3) | — |
| A-10 | Low | `academicDeletionBlocked()` fails closed: blocked everywhere except `local` and `testing` | A-10 test |
| A-11 | Info | In P13-F9 | — |
| A-12 | Info | Q-134 answered 3 Dec 2026: per-table `retention_verified`, evidence package (`docs/decisions/2026-12-03-prompt-13-answers.md`) | AC3, `AfroLandTechAnswersTest` |

Conditions: G-1 (evidence) — this folder; C-1 — A-1 fixed; C-2 — A-2, A-3, A-4 resolved; C-3 — A-8 resolved; C-4 — A-5 fixed now, A-6/A-10/A-11 tracked or fixed.
