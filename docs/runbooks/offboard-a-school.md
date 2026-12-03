# Runbook: Offboard a school (cancellation, reactivation, deletion, exports)

Prompt 13 (§9.10, §19.1; D-20 to D-25, D-45 to D-47; ADR 0018). Platform screens: Platform console → the school → **Lifecycle, cancellation and deletion** and **Database exports**; menu **Deletion requests**. The queue worker and the scheduler (`lifecycle:tick` hourly, `exports:expire` every 15 minutes) must be running.

Who: `tenant.lifecycle` (cancel, reactivate, submit deletion), a **different** Platform Super Administrator (agreements, late reactivation, one deletion approval), a holder of `tenant.approve_deletion` (the other deletion approval), `tenant.export` / `tenant.export_approve` (manual exports, two different people).

## 1. Cancel

1. Record the request: category, reason, and optionally the date it takes effect (or the school's own request appears on the page: schools with `subscription.request_cancellation` can request and withdraw). The school keeps normal access and is notified with the export offer.
2. On the date (scheduler) or with **Confirm cancellation now**: access is suspended, the website shows the holding page and the directory says "Not currently active on the AfroLandTech platform" — all in one step. The page shows the grace end (day 30), final warning (day 106) and scheduled deletion (day 120). These dates never move.
3. Tell the school to download its structured export (their page: *Your school on AfroLandTech*). Give them the parent notice template shown there.

## 2. Reactivate

- Before the final warning: **Reactivate** with the reason (payment received, contract renewed). Access, website and listing come back; the deletion date is cleared.
- The school can ask from its own page (*Your school on AfroLandTech* → "Ask AfroLandTech to reactivate your school"). The request appears on the lifecycle page under **Reactivation requested by the school**: reactivate as below (the request is completed) or **Decline** with a reason. A pending request expires when the school reaches Pending Deletion.
- After the final warning starts: **Request reactivation** with the settlement reference (receipt, agreement). A different Platform Super Administrator approves it on the same page before the scheduled deletion time. After that time it is no longer possible.

## 3. A different retention period (D-25)

Only with a signed written agreement: record its reference, date and periods; a different Platform Super Administrator approves. It applies to a cancellation that starts after the approval; a running timeline is never changed.

## 4. Permanent deletion (never automatic)

1. On day 120 the school is **Pending Deletion** and a request appears under **Deletion requests** (only after the final warning was sent; if the warning failed, the school stays Archived until the next hourly run sends it).
2. A `tenant.lifecycle` holder reviews the history, exports and classification summary and **submits** it with a reason. This starts the pre-deletion backup (database and files).
3. Two other people approve: one Platform Super Administrator and one holder of `tenant.approve_deletion`. Any rejection stops it; **Raise a new request** to start again.
4. The deletion runs on the queue once the backup has succeeded. A backup older than 24 hours when the deletion is about to run is taken again first (`alt.lifecycle.pre_deletion_backup_max_age_hours`). If the backup failed, the request fails before anything is removed: submit a new one.
   **Interrupted deletion.** Once removal has started, the request is never marked failed: it stays **executing** with the error, the counts taken before removal are kept on the request, and the hourly `lifecycle:tick` runs it again. Fix the cause shown in the logs (`tenant.deletion_interrupted`), then wait for the next run or use the operator fallback below. Never submit a new request for that school.
   **Open connections.** Locking the school's MySQL account refuses new logins only. If the account had open sessions (it should not: the application refuses a Deleted school), end them as root: `SELECT id FROM information_schema.PROCESSLIST WHERE USER = '<school user>'` then `KILL <id>`. If the request fails with "unclassified tables", a developer must classify the tables in `config/data_classification.php` (and run `php artisan lifecycle:sync-classifications`) before a new request.
5. Check the result: request **completed** and **verified**; verified Category 1 objects "purged", unverified ones "retained_unverified" (Q-134), Category 2 "retained"; school **Deleted**, archive "retained_archive"; the **Deletion evidence package (EV-01)** card shows its recorded time and SHA-256. If the request fails with "required evidence is missing", nothing was removed: supply what is named (for example a new submission after a failed backup).
6. While EV-01/EV-24 are open (see the banner), academic records and Category 2 are kept. The archive is the school's database; nobody can sign in to it. Reading it needs the provisioning account and an audited operator procedure.

Operator fallback (server shell, audited): `php artisan lifecycle:execute-deletion <request id>` (prints the result; nothing runs without both approvals and the backup).

## 5. Manual database export (D-45, D-46, D13-1)

1. Requester: category, reason (at least ten characters), optionally a shorter expiry (1–14 days; empty = the backup retention policy, removed by an operator), files or not. The export waits for approval.
2. A different person with `tenant.export_approve` approves or rejects. On approval the agent runs it and the school is told within one business day — unless the category is *legal hold* or *security investigation* (the notice is suppressed).
3. To download: only the **requester** of an **approved manual** export can choose **Prepare a download** (Q-132). Scheduled and pre-deletion backups, and any export of a Deleted school, are never downloadable; restore them with `docs/runbooks/backup-and-restore.md` instead. The agent re-encrypts it to the AfroLandTech export public key. When ready, **Download encrypted copy** gives a 15-minute, one-time link. Open it only on the workstation that holds the private key.
4. Decrypt (on the offline workstation): follow `README.txt` inside the bundle (openssl commands; verify the SHA-256). Shred the decrypted files when finished.
5. The export is removed from the backup repository on its expiry date; the history keeps the record.

Raw database exports **to schools** are disabled (D-47, EV-16): schools receive the structured export only.

## 6. The export key pair (once, and on rotation)

1. On an offline workstation: `openssl genpkey -algorithm RSA -pkeyopt rsa_keygen_bits:4096 -out export-private-key.pem` and `openssl pkey -in export-private-key.pem -pubout -out export-public-key.pem`.
2. Keep the private key with the two custodians of `docs/runbooks/backup-key-management.md` (Q-121). Never copy it to a server.
3. Install the public key: production `/etc/alt-backup/keys/export-public-key.pem` (0644); local `docker/backup/keys/export-public-key.pem` (git-ignored).
4. Without it, downloads fail with "the AfroLandTech export public key is not installed"; backups and exports still run.
