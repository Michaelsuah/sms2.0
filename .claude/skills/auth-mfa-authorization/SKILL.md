---
name: auth-mfa-authorization
description: "Implement login, mandatory MFA for D-61 roles, sessions, and the four-domain authorization model with role + permission + assignment/geographic scope + feature state; generate permission matrix tests."
---

# auth-mfa-authorization

Covers: Authentication, MFA, authorization + permission testing. Applies to AfroLandTech SMS 2.0 (architecture v1.4, `docs/architecture/`).

## Workflow
1. Separate guards/route groups per domain: platform, governance, school, public.
2. MFA middleware: if user holds any D-61 role and has no verified factor → force enrolment; refuse access otherwise. TOTP primary, SMS OTP fallback via Notification Engine.
3. Recovery codes shown once, stored hashed; second-factor reset only by another authorized admin, audited.
4. Permission catalog seeded per domain; roles start empty.
5. Policies: can(permission) AND scope(assignment/geography) AND feature(active/read-only).
6. Generate a permission matrix test from a YAML/PHP matrix: every role × every route → expected status.

## Checklist
- [ ] Governance roles get 403 on every platform route, even by direct URL
- [ ] Sponsor needs permission AND active assignment
- [ ] Acting scope has end date
- [ ] Domain switch audited
- [ ] Idle/absolute timeouts shorter for privileged roles
- [ ] Re-auth for sensitive actions

## Quality bar
Matrix test covers 100% of named routes; MFA enforcement test per D-61 role.

## Always
- Inspect existing code first; preserve valid work.
- Cite requirement IDs and § numbers.
- Never present placeholders as complete; never invent prices, agreements, legal answers or approvals.
