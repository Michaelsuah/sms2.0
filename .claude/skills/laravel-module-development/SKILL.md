---
name: laravel-module-development
description: "Conventions for building a feature module in the AfroLandTech SMS 2.0 Laravel 13 modular monolith (structure, models, actions, jobs, events, policies, tests)."
---

# laravel-module-development

Covers: Laravel development. Applies to AfroLandTech SMS 2.0 (architecture v1.4, `docs/architecture/`).

## Workflow
1. Place code in app/Modules/<Module>/ (Models, Actions, Http, Livewire, Policies, Jobs, Events, Data) per Prompt 04 ADR.
2. Tenant models extend TenantModel (tenant connection); central models extend CentralModel. Never mix.
3. Write business operations as single-purpose Action classes, wrapped in DB transactions where state changes.
4. Use the module's feature key from the catalog (`FeatureCatalog`, Prompt 08; move it to Pilot when the module is accepted). Guard routes with `feature:<key>,read|write`, Livewire components with `FeatureGatedComponent` (`featureKey()`, `requireWritable()`), jobs with `FeatureAwareJob` + `FeatureAware`, and implement `PendingItemsProvider` for work deactivation must not drop. See docs/modules/feature-management.md.
5. Authorize every action with a Policy that checks permission + assignment/scope + feature state.
6. Dispatch side effects as events → queued listeners; notifications only via the Notification Engine.
7. Write Pest tests: unit for rules, feature for HTTP/Livewire, isolation for tenant scope, arch for layering.
8. Audit sensitive actions via the AuditLogger.

## Checklist
- [ ] No business logic in controllers/views
- [ ] Money via Money value object (no floats)
- [ ] Dates/timezone explicit (Africa/Monrovia display; UTC storage)
- [ ] Validation via Form Requests / Livewire rules with plain-language messages
- [ ] Idempotency key on retryable writes
- [ ] Strings for codes/IDs

## Quality bar
Code passes Pint, Larastan at the configured level, and tests; no TODO in delivered paths.

## Always
- Inspect existing code first; preserve valid work.
- Cite requirement IDs and § numbers.
- Never present placeholders as complete; never invent prices, agreements, legal answers or approvals.
