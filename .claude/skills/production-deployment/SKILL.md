---
name: production-deployment
description: "Deploy to the Hostinger KVM 4 production server ONLY with explicit written authorization recorded in docs/decisions/deployments/; follow the runbook with backup-first and rollback."
---

# production-deployment

Covers: Production deployment. Applies to AfroLandTech SMS 2.0 (architecture v1.4, `docs/architecture/`).

## Workflow
1. Verify authorization record (who, date, scope, version) exists — else stop.
2. Pre-flight: CI green, release tag, central DB backup, tenant migration dry-run on staging copy.
3. Maintenance window outside school hours.
4. Deploy: pull release, composer install --no-dev, build assets in CI, migrate central then tenants (batched, resumable), cache config/routes/views, restart workers gracefully.
5. Smoke tests; monitor errors 30 minutes; rollback plan ready.

## Checklist
- [ ] No live media on main VPS
- [ ] Firewall 22/80/443 only
- [ ] TLS valid, auto-renew
- [ ] Workers per queue under Supervisor

## Quality bar
Deployment log + smoke evidence stored; rollback tested on staging.

## Always
- Inspect existing code first; preserve valid work.
- Cite requirement IDs and § numbers.
- Never present placeholders as complete; never invent prices, agreements, legal answers or approvals.
