---
name: laravel-security
description: "Secure-coding checklist for Laravel in AfroLandTech SMS 2.0: OWASP risks, mass assignment, authorization, CSRF, file handling, rate limiting, secrets, public code endpoints."
---

# laravel-security

Covers: Laravel security. Applies to AfroLandTech SMS 2.0 (architecture v1.4, `docs/architecture/`).

## Workflow
1. Threat-model the change: actors, assets, entry points, trust boundaries (tenant, domain, public).
2. Apply the checklist; write a negative test for each relevant risk.
3. Run composer audit, npm audit and Gitleaks.
4. Record findings in docs/security/reviews/<date>-<module>.md.

## Checklist
- [ ] $fillable/guarded explicit; no request()->all() into models
- [ ] Policies on every route and Livewire action (Livewire actions are public endpoints)
- [ ] Livewire: lock sensitive public properties (#[Locked]); never trust client-sent IDs without policy check
- [ ] CSRF on, SameSite cookies, secure/HTTP-only
- [ ] Rate limiters on login, reset, public verification, transfer status, onboarding status
- [ ] Public codes high-entropy, stored as hashes (password_hash or HMAC-SHA256 with pepper), constant-time compare
- [ ] Identical error messages for verification failures
- [ ] Uploads: extension + MIME + size, sanitized names, outside webroot, malware scan, signed URLs
- [ ] No secrets/PII in URLs or logs; no stack traces to users
- [ ] Encrypted casts for MFA secrets, identity docs, payment details
- [ ] SQL only via query builder/bindings

## Quality bar
No HIGH/CRITICAL findings open; every finding has a test or a documented accepted risk approved by AfroLandTech.

## Always
- Inspect existing code first; preserve valid work.
- Cite requirement IDs and § numbers.
- Never present placeholders as complete; never invent prices, agreements, legal answers or approvals.
