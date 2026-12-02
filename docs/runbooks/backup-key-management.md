# Runbook — Backup keys (Prompt 11; SEC-02, §18.5)

Audience: AfroLandTech management and platform operators.

§18.5: keys are stored outside the code repository **and outside the backups**, with named-role access, rotated on a
schedule and when a key holder leaves.

## The keys

| Key | Protects | Where it lives | Who may hold it (named roles) |
|---|---|---|---|
| restic repository key | Every backup (encryption before leaving the VPS) | `/etc/alt-backup/secrets/restic_password` (host, mode 0400, user `altbackup`); escrow copy | AfroLandTech Platform Owner and the on-duty platform operator |
| Off-server provider credentials (EV-20) | Access to the repository location | Same folder or the provider's own mechanism; escrow | Same |
| `alt_backup`, `alt_restore`, `alt_monitor` MySQL passwords | Database access of the agent, the restore verifier, the exporter | `/etc/alt-backup/secrets/`, `/etc/mysql/sms20-monitor.cnf`; CLI env (restore only) | Platform operators |
| `APP_KEY`, `ALT_FIELD_ENCRYPTION_KEY` | Encrypted fields inside the backups | Application environment; escrow | Platform Owner, Technical Lead |

**Escrow:** a second copy of the restic key and the application keys, outside the VPS and outside the backup
destination (for example a sealed copy in AfroLandTech's password manager with two named custodians). Without it, the
loss of the VPS makes every backup unreadable. The choice of escrow is AfroLandTech's (Q-121).

Locally (development), `make init` creates these as git-ignored files in `docker/secrets/`; the backups of file
storage never include that folder.

## Rotation

- **Schedule:** yearly for the restic key and the MySQL passwords; immediately when a holder leaves or a key may have
  been exposed.
- restic supports several keys on one repository, so rotation needs no re-encryption:
  1. `restic key add` (new password from a file) and store the new key in escrow;
  2. switch `/etc/alt-backup/secrets/restic_password` to the new key; `restic snapshots` must work;
  3. `restic key list`, then `restic key remove <old key ID>`;
  4. prove the old key no longer opens the repository (`RESTIC_PASSWORD_FILE=<old> restic snapshots` fails);
  5. record the date, the operator and the result in `docs/evidence/dr/key-rotations.md`.
- MySQL passwords: `ALTER USER … IDENTIFIED BY …`, update the secret file (and the CLI env for `alt_restore`), run
  `alt-backup central` and `backup:status`.
- The application keys follow ADR 0006 (previous keys list for decryption during rotation).

## Drill

The Prompt 11 local drill of the rotation steps 1–4 is recorded in docs/evidence/dr/key-rotation-drill.md.
