---
description: "Run a backup and single-school restore drill locally or on staging"
argument-hint: "[tenant-code]"
disable-model-invocation: true
---
Use infrastructure-dr-engineer with backup-disaster-recovery. Take encrypted backup of central + tenant `$ARGUMENTS` (default random demo tenant); restore into an isolated database/container; verify row counts, checksums, app login; time it against RTO 4 h; confirm other tenants untouched. Record docs/evidence/dr/<date>.md. Never run against production without an authorization record.
