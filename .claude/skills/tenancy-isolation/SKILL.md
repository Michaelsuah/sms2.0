---
name: tenancy-isolation
description: "Implement and test database-per-school tenancy (registry, resolver, provisioning, tenant-aware queues/cache/files) and prove no cross-tenant access."
---

# tenancy-isolation

Covers: Multi-tenancy + tenant isolation testing. Applies to AfroLandTech SMS 2.0 (architecture v1.4, `docs/architecture/`).

## Workflow
1. Resolve tenant from authenticated session/domain → registry → connection; fail closed if unresolved.
2. Set tenant context for the request, Livewire, jobs (serialized tenant id), scheduled tasks (iterate tenants explicitly), cache prefix, filesystem prefix.
3. Provision: create DB + least-privilege user, run tenant migrations, seed defaults, register — all audited, idempotent, resumable.
4. For every new endpoint/job/file/export/map query, add an isolation test: user of tenant A requesting B's resource IDs → 403/404, and no query executed on B's connection.
5. Run the full isolation suite (`/tenant-isolation-test`).

## Checklist
- [ ] No model uses the default connection for tenant data
- [ ] Job without tenant context throws
- [ ] Cache keys and storage paths tenant-prefixed
- [ ] Signed URLs bind tenant
- [ ] Only the 4 approved cross-tenant services read other tenants, each audited
- [ ] Support access audited and visible to the school

## Quality bar
Isolation suite runs in CI on every push and is 100% green.

## Always
- Inspect existing code first; preserve valid work.
- Cite requirement IDs and § numbers.
- Never present placeholders as complete; never invent prices, agreements, legal answers or approvals.
