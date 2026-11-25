# PROMPT 38 — Security and privacy hardening

## 1. Purpose
Do a full pass over §18 to confirm and complete every control:
- encryption at rest and key management
- rate limiting on every public endpoint
- security monitoring and alerts
- the incident response plan
- data retention and minimization jobs
- audit of sensitive reads
- the D-60 maker-checker coverage
- session and API hardening, dependency hygiene, and privacy notes per module

## 2. Architecture sections to review
§18 (all subsections), §9.10.4 (classification), §14.6 (device minimization), §15.4.3, §16.2, §24 and §24.1 (privacy, auditability), §25 and §25.1 (risks), D-41, D-58–D-61.

## 3. Implementation objectives
Every §18 control has a named implementation, a test and evidence. No HIGH or CRITICAL findings remain open.

## 4. Detailed tasks
1. **Control matrix.**
   - `docs/security/CONTROL_MATRIX.md`: one row per §18 bullet and §18.5 table row, with implementation location, test reference, evidence and status.
   - Fill any gaps now.
2. **Encryption.**
   - TLS everywhere: HSTS in production; local dev documented.
   - Encrypted casts for MFA secrets, identity documents, payment details, supplier bank details and DB credentials.
   - Encrypted backups (Prompt 11).
   - DB volume or disk encryption is documented for production (Prompt 43). If Hostinger's disk encryption isn't available, MySQL tablespace encryption (keyring) is evaluated in an ADR.
3. **Key management.**
   - `docs/runbooks/key-management.md`: inventory of keys (APP_KEY, backup keys, peppers for code hashing, VAPID, JWT for Jitsi, provider secrets); storage outside the repository and backups; named-role access; rotation schedule and on staff departure.
   - Re-encryption procedure for APP_KEY rotation using Laravel's previous keys support.
   - Run a rotation drill in staging or locally.
4. **Rate limiting and enumeration.**
   - Verify the limits on login, reset, MFA, document verification, portal sign-in, transfer status, onboarding status and applications, webhooks and APIs.
   - Increasing delays, lockouts and bot challenges on public endpoints.
   - Identical failure messages.
   - Enumeration alerts.
5. **Security monitoring (§18.5).** Events and alerts for failed-login bursts, unusual exports, cross-tenant access attempts (from the `CrossTenantService` guard), enumeration patterns, privilege changes, tile container health, and device revocations. Route them to the on-call list (Prompt 11 monitoring).
6. **Sensitive-read audit coverage.** Welfare, discipline, clinic, payroll, HR disciplinary, all exports and downloads, governance grant access and administrative actions. Add a test enumerating the sensitive models and asserting a read audit occurs.
7. **Maker-checker coverage (D-60).** Verify all ten operations: tenant deletion; manual tenant export; learner identity merge/correction; subscription refunds, reversals and manual verification above the threshold; restricted-fund transfers; school payments above the threshold; transcript, diploma and transfer certificate issue and reissue; location verification; governance identifiable-record grants; changes to locked academic structures. Each needs a test.
8. **Session and API hardening.** Cookie flags, timeouts, re-auth, CSRF, the CSP header set (script-src self plus needed hashes; Livewire compatible), security headers, no internal IDs or stack traces, input validation and output encoding review.
9. **Retention and minimization jobs.**
   - Device anonymization (D-41).
   - Expired export files.
   - Verification attempt logs (coarse, retention set).
   - Login event retention.
   - Offline data clearing.
   - Learning materials retention (school-set).
   - Category 2 never deleted while EV-01 is open.
10. **Incident response.** `docs/security/INCIDENT_RESPONSE_PLAN.md`: detection, containment, assessment, notification of affected schools, recovery and review, named incident lead (AfroLandTech provides the name), and contact list. Run a tabletop exercise (scenario: a suspected cross-tenant leak) and record it.
11. **Dependencies.** Composer and npm audit clean. Trivy clean or with time-boxed exceptions. Laravel, Livewire and PHP on supported versions with the security patch cadence documented. OS update process for production in the runbook.
12. **Privacy notes.** Confirm `docs/privacy/<module>.md` exists for every module handling personal data, and that minors' data protections are stated.

## 5. Required Claude Code agents
security-engineer (lead), identity-access-specialist, infrastructure-dr-engineer (keys, encryption at rest), code-reviewer, chief-architect.

## 6. Required skills
laravel-security, data-privacy, auth-mfa-authorization, monitoring-observability, backup-disaster-recovery.

## 7. Required external tools
Gitleaks, Trivy, composer and npm audit, a CSP evaluator, Pest.

## 8. Expected files and deliverables
Control matrix, key management runbook, incident response plan, tabletop record, retention jobs, CSP configuration, tests, and closed findings.

## 9. Database changes
Retention policy configuration tables if needed; no functional schema changes expected.

## 10. Security requirements
This prompt's subject is §18 in full.

## 11. Tenant isolation requirements
Re-run the full isolation suite and confirm 100% route, job and file coverage (generate a report listing routes without isolation tests; it must be empty).

## 12. Automated tests
Control matrix tests, maker-checker tests (10), sensitive-read audit tests, rate-limit tests per public endpoint, CSP and security header tests, retention job tests, and the isolation coverage report.

## 13. Manual verification
Tabletop exercise. Key rotation drill.

## 14. Acceptance criteria
- AC1: Every §18 control is implemented, tested and evidenced.
- AC2: All 10 D-60 operations are maker-checker.
- AC3: The isolation coverage report shows zero untested routes, jobs or files.
- AC4: No HIGH or CRITICAL findings open.
- AC5: Incident response plan approved by AfroLandTech.

## 15. Dependencies on previous prompts
37 Passed (all functional modules built).

## 16. Conditions before proceeding
AfroLandTech names the incident lead and contact list.

## 17. Documentation updates
Security docs, runbooks, CHANGELOG and the register.

## 18. Final report requirements
Protocol section D, plus control matrix statistics.
