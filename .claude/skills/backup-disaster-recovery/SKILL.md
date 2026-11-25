---
name: backup-disaster-recovery
description: "Operate encrypted backups (nightly full per DB, binlogs every 15 min off-server), restores per school and full platform, and drills against RPO/RTO targets."
---

# backup-disaster-recovery

Covers: Backup and disaster recovery. Applies to AfroLandTech SMS 2.0 (architecture v1.4, `docs/architecture/`).

## Workflow
1. Per-database logical dumps (consistent snapshot) + binlog shipping every 15 min; encrypt before leaving host; ship to separate provider.
2. File storage: nightly incremental, weekly full.
3. Retention 14 daily / 8 weekly / 12 monthly.
4. Restore one school into isolated environment; verify row counts/checksums/app login; time it (≤4 h).
5. Quarterly full-platform restore to replacement VM (≤8 h).
6. Record drill results in docs/evidence/dr/.

## Checklist
- [ ] Keys outside repo and outside backups
- [ ] Single-school restore doesn't touch others
- [ ] Pre-deployment central backup

## Quality bar
Latest drill within RTO and RPO; documented.

## Always
- Inspect existing code first; preserve valid work.
- Cite requirement IDs and § numbers.
- Never present placeholders as complete; never invent prices, agreements, legal answers or approvals.
