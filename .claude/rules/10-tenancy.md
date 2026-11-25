---
paths:
  - "app/**/*.php"
  - "database/**/*.php"
  - "routes/**/*.php"
  - "config/**/*.php"
---
# Tenancy and data placement (§9, §9.2.1)
- Every school has its own database. School operational data lives only in tenant models and tenant migrations. The central DB holds only the records listed in §9.2 and §9.2.1.
- Tenant models extend `TenantModel`; central models extend `CentralModel`. Never use the default connection for tenant data.
- Resolve the tenant through the Tenant Database Resolver. Never switch databases from request input, raw `USE` statements or ad-hoc `DB::connection()` names built from user data.
- Jobs carry the tenant identifier and fail closed without it. Cache keys and storage paths are tenant-prefixed. Signed URLs bind the tenant.
- Only four cross-tenant read paths exist: Transfer Verification, Learner Identity, reporting aggregation and subscription sync. Adding another needs an approved decision.
- Every new endpoint, Livewire action, job, file path, export or map query gets an A-vs-B isolation test (`--group=isolation`).
- No binary files in MySQL. Use the storage abstraction.
