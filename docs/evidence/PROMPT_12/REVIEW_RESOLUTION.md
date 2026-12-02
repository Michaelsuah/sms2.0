# Prompt 12 — review resolution

Reviews: `docs/reviews/prompt-12-code-review.md` (request changes: 2 blocking, 5 should-fix, 9 nits) and
`docs/reviews/prompt-12-security-review.md` (pass with changes: 7 should-fix, 5 nits). Both reviewed commits 371624d and
d124b05. Every blocking and should-fix finding is resolved below; the fixes are in the review-fix commit.

## Code review

| ID | Severity | Resolution | Test |
|---|---|---|---|
| C12-1 | Blocking | `ProvisionSchoolJob::failed()` → `ProvisionSchool::recordKilled()` marks the run and its running step failed (sanitized) and releases the lock; a lock timeout means "another worker is busy" (no error); a run left queued/running past the 900 s lock lifetime is resumable | `tests/Feature/Onboarding/ProvisioningRobustnessTest.php` (killed run; stale run) |
| C12-2 | Blocking | The first-administrator step always issues a fresh invitation (no "pending link" shortcut); a new link replaces older unused ones; a send failure fails the step | same file (failed send, resume sends once) |
| C12-3 | Should-fix | Account, role and audit created in one tenant transaction; the role is attached whenever missing | same file (exactly one account and one role after resume) |
| C12-4 | Should-fix | `sanitize()` shows only `ProvisioningRefused` and validation messages; everything else is generic, with the full exception in the server log (`report()`) | `Ac2…Test` (S12-1 case); robustness test (SMTP host not shown) |
| C12-5 | Should-fix | Factor-reset notices are sent deferred and failure-safe again (`SafeSend`, as in Prompt 06); an undeliverable link is reported to the administrator (`resetSecondFactor()` returns false; the HTTP action says so) | `AccountActivationTest` (S12-7) |
| C12-6 | Should-fix | Added: provisioning actor refused for every other registry change; revoked `tenant.provision` fails closed; resume after a `first_admin` failure; real web-request refusal test (the misleading test title renamed) | `ProvisioningRobustnessTest.php` |
| C12-7 | Should-fix | The UI no longer says the applicant is told: it states that applicant notices start with Prompt 18 and staff tell the applicant meanwhile (recorded deferral, D12-3) | — (copy) |
| C12-8 | Nit | Accepted: a lost activation mark is recovered with `onboarding:reinvite` (CLI, audited) or a factor reset by an administrator | — |
| C12-9 | Nit | Done with S12-2 (editors recorded and refused) | `Ac1…Test` |
| C12-10 | Nit | Done: support start serialized per person and school (lock) | — |
| C12-11 | Nit | Accepted: a same-day Principal change closes the previous row on the same date (history keeps both with reasons) | — |
| C12-12 | Nit | Accepted: Provisioned is set inside the audit step's transaction; a crash before the step row is saved leaves a run that a person resumes (the audit step is idempotent) | — |
| C12-13 | Nit | Done: the log-only notifier keeps at most 100 entries | — |
| C12-14 | Nit | Done: database size comes from the last backup run (`db_size_bytes`); the web account cannot see school schemas by design | — |
| C12-15 | Nit | Done: `tests/Arch/ProvisioningRegistryActorTest.php` | arch |
| C12-16 | Nit | Accepted: an orphan photo after a failed save is a platform file with no owner reference in use; lifecycle cleanup is Prompt 13/39 | — |

## Security review

| ID | Severity | Resolution | Test |
|---|---|---|---|
| S12-1 | Should-fix | As C12-4 | `Ac2…Test` (internal detail never shown) |
| S12-2 | Should-fix | `onboarding_records.editor_ids`; every creator, editor and photo uploader is refused as approver | `Ac1…Test` (editor cannot approve) |
| S12-3 | Should-fix (decision) | Q-127 safe default: an approver without contact access sees the first administrator's email (that field only) while the record waits for approval; each view is a sensitive-read audit entry | `Ac1…Test` |
| S12-4 | Should-fix | The session mark is bound to the activation record; only the newest link counts, so a new link revokes earlier marks | `AccountActivationTest` (S12-4) |
| S12-5 | Should-fix | Tests: other account, other school, empty password, double use, other domain's route | `AccountActivationTest` (S12-5 ×3) |
| S12-6 | Should-fix | The edit form records `onboarding.contacts_viewed` when it loads contacts | — |
| S12-7 | Should-fix | As C12-5 | `AccountActivationTest` (S12-7) |
| S12-8 | Nit | Done: the run checks write access to Tenant & School Management | — |
| S12-9 | Nit | Done (as C12-10) | — |
| S12-10 | Nit | Done: `_` escaped in the audit action filter | — |
| S12-11 | Nit | Done: the school page's audit history needs `audit.view` | — |
| S12-12 | Nit | Accepted: the monitoring page shows school codes, not database names (database names appear only in provisioning refusals, which are platform-only) | — |
