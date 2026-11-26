# PROMPT 07 — Four authorization domains, permission catalogs, assignment and geographic scope

## 1. Purpose
Build the authorization model used by every later module: separate permission catalogs, route groups and policies for the Platform, Governance, School and Public domains. Every check combines role, permission, assignment or geographic scope, and feature state (feature state is wired in Prompt 08). The prompt also covers audited support access and segregated permissions.

## 2. Architecture sections to review
§8.4, §8.4.1 (boundary tables), §8.6.4–§8.6.6, §16 (all subsections), §18.2, §18.4, §29.C (responsibility matrix), D-03, D-60 (maker-checker list), D-61 (role flags).

## 3. Implementation objectives
A permission catalog (platform-defined), school-configurable roles within the school catalog, policies that need both the permission and the scope, governance scope filters applied on the server, and a permission matrix test that covers every route.

## 4. Detailed tasks
1. **Permission catalogs (data, seeded, versioned).**
   - `platform` catalog:
     - provisioning, geographic administration, feature activation, SMS allocation, tenant export, device control, support access, location verification, directory moderation, public content
     - finance verification, allocation, reconciliation and refunds
     - learner identity review
     - governance user management, approve tenant deletion, super admin
   - `governance` catalog: prepare report, submit report, review/return/validate/approve/reject per level, consolidate, publication approval (Ministry).
   - `school` catalog: per module, from §10–§11 and §16.2, including:
     - Authorized Correction; manage academic rules; receive grade change alerts
     - hold permissions (enable a document type, place, review, release, exception)
     - transfer permissions (initiate, record consent, approve packet, manage codes, verify/accept)
     - payroll processing and payroll configuration
     - signature/seal image management; emergency SMS; register students offline
     - export data
   - Each permission has: key, domain, module feature key, description, `requires_mfa` flag (for D-61 roles a role is flagged if it holds any privileged permission), `segregated` flag (never implied by an admin role).
2. **Roles.**
   - Platform roles from §16.1.1.
   - Governance roles: Ministry, County Officer, DEO, Principal-reporting.
   - School baseline roles from §16.1, plus the school-domain roles of §16.1.1 (HR Officer, Transport Coordinator/Driver, Feeding Coordinator, Welfare Lead, Guidance Counsellor, Inspection follow-up officer, Online Learning Teacher/Student), as **templates**. New custom roles start empty (least privilege, §16.2). The School Administrator template does **not** include segregated permissions (payroll, signatures, export, device revoke, holds) unless they are granted explicitly (§16.2, §11.8).
   - Seed school role templates into each tenant at provisioning (hook from Prompt 05).
3. **Assignment scope (school).**
   - A generic `Assignment` contract and policies helper: a check passes only if the permission is held **and** an active assignment covers the record.
   - Implement the scope evaluators now:
     - class-subject (populated in Prompt 17)
     - Class Sponsor and Assistant Sponsor (Prompt 17)
     - "own linked students" (parents)
     - "own records" (students, staff own payslips)
   - Assistant Sponsor permissions are granted individually per report type and action (§10.3.1).
4. **Geographic scope (governance, §16.4).**
   - A `GeoScope` value from active assignments (school, district, county, national), created in Prompt 10.
   - A query macro or scope `->withinGeoScope($user)` that is **mandatory** on all governance queries. Add an arch test: governance repositories must call it.
   - Export headers carry the scope, and exports are audited (§16.4).
   - Acting scope requires an end date.
5. **Domain separation (§16.3, D-03).**
   - Route groups per domain with a domain middleware that rejects users not holding that domain's roles. Governance roles get 403 on every `/platform/*` route, even when the URL is typed directly.
   - Menus are built per domain from the permissions. Menus are presentation only; the policies are the control.
   - The Principal domain switch is explicit and audited. No other account may hold roles in more than one domain (§16.3: "only where defined"); assignment of a second-domain role to any other account is rejected.
6. **Support access (AUZ-05).** The platform permission `support.access` plus the PlatformContext API from Prompt 05. Every support read or write is audited in both the platform and tenant logs. Schools see the support access history in their audit view (UI in Prompt 12).
7. **Policy base classes.** `ModulePolicy` with helpers: `permits($user, $permission)`, `inScope($user, $record)`, `featureAllows($action)` (until Prompt 08 the stub **denies** — fails closed — except for an explicit test-only allow-list, so no route is ever open because the feature check is missing (§8.7.3); the stub is tracked in the register as "wired in 08", not presented as done).
8. **Livewire.** A base component trait that authorizes in `mount()` and before every action. Lock IDs (`#[Locked]`).
9. **Maker-checker framework (D-60).** A reusable `ApprovalRequest` model and service: requester, approver(s), required approver permission, threshold, status, reason, and the rule that the requester can't approve their own request. Module-specific uses come later; record the list of 10 operations to wire in the register.
10. **Permission matrix test.** Define `tests/Authorization/matrix.php` as role × route → expected status. A generator lists all named routes and fails if a route is missing from the matrix. Extend the matrix in every later prompt.

## 5. Required Claude Code agents
identity-access-specialist (lead), security-engineer (mandatory), chief-architect (domain separation), code-reviewer.

## 6. Required skills
auth-mfa-authorization, laravel-security, tenancy-isolation, pest-testing.

## 7. Required external tools
Laravel Gates and Policies. spatie/laravel-permission only if the ADR shows it supports per-domain catalogs and tenant connections cleanly; otherwise build it in-house. Pest.

## 8. Expected files and deliverables
Catalog seeders, role templates, the `Assignment`, `GeoScope` and `ApprovalRequest` frameworks, domain middleware, policy base classes, the matrix test, ADR 0009, and `docs/security/permission-catalog.md` (generated from the seeders).

## 9. Database changes
- Central: `permissions` (platform and governance), `central_roles`, `central_role_permissions`, `central_user_roles`, `approval_requests` (platform).
- Tenant: `permissions` (school catalog copy, versioned), `roles`, `role_permissions`, `user_roles`, `assignments` (generic), `assistant_sponsor_grants`, `approval_requests`.

## 10. Security requirements
- Server-side checks only.
- Segregated permissions are never implied.
- Domain separation is enforced by middleware **and** policy.
- All grant and revoke actions are audited (§16.2).
- Maker-checker prevents self-approval.

## 11. Tenant isolation requirements
- School roles and permissions are per tenant.
- Platform support access is the only path for platform staff into school data, and it is audited.
- Isolation tests: a role assignment in A has no effect in B.

## 12. Automated tests
- The matrix test (100% of named routes).
- Governance roles get 403 on every platform route.
- Assignment AND permission are both required.
- Segregated permission tests.
- Maker-checker: self-approval rejected.
- Geo-scope filter applied (an arch test plus behaviour tests with district A vs B data).
- Audit entries for grants.

## 13. Manual verification
Log in as a DEO test user and paste a `/platform/...` URL. Confirm the response is 403 and no platform menu is shown.

## 14. Acceptance criteria
- AC1: Four domains with separate route groups, guards, menus and policies (§16.3).
- AC2: Governance roles are blocked from every platform route (§33.6).
- AC3: Permission + assignment/scope enforced; least-privilege role creation.
- AC4: Segregated permissions are not part of admin templates.
- AC5: The maker-checker framework exists, with a register of the 10 D-60 operations and their owning prompts.
- AC6: The matrix test covers all routes and fails on unlisted routes.

## 15. Dependencies on previous prompts
06 Passed.

## 16. Conditions before proceeding
None.

## 17. Documentation updates
Permission catalog doc, ADR 0009, security plan update, CHANGELOG and the register.

## 18. Final report requirements
Protocol section D, plus the matrix size (roles × routes) and the D-60 wiring table.
