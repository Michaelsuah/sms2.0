# Backup key rotation drill — 2 December 2026 (SEC-02; docs/runbooks/backup-key-management.md steps 1-4)

Script: `tests/backup/key-rotation-drill.sh`, run by `make backup-test` in a throw-away backup-agent container against a local repository. Output:

```
step 0: repository with one snapshot (aa99c618) under the old key
step 1: new key added (2 keys)
step 2: switched to the new key; snapshots readable
step 3: old key aa7fbdec removed (1 key left)
step 4: the old key no longer opens the repository
step 4: the snapshot taken before the rotation is readable with the new key (no re-encryption needed)
KEY ROTATION DRILL OK
```

The production rotation (yearly and on staff departure) follows the same steps; record each one in `docs/evidence/dr/key-rotations.md`. Escrow choice: Q-121.
