# PROMPT 40 — External integration readiness and production adapters

## 1. Purpose
Finalise every external integration boundary in §20. Build the production adapters **only** where AfroLandTech has supplied the external inputs: the Orange SMS agreement, Mobile Money agreements and sandbox credentials, the SMTP provider, web push keys, a production-ready ClamAV setup, and media server details. Keep safe interim behaviour everywhere else, and confirm that no core workflow depends on any Ministry or third-party system (D-01).

## 2. Architecture sections to review
§20, §12.4, §12.5 (D-30), §13.2, §13.4, §13.10, §13.11, §10.11.4 (malware scanning), §10.11.7, §11.7 (printers via the OS driver), §26.0 (D-28, D-30, D-33), §26.2 (EV-09, EV-10).

## 3. Implementation objectives
- Each integration has an interface, a fake, contract tests, configuration from secrets, monitoring and a runbook.
- Real adapters exist only with documented agreements.
- No EMIS, Ministry API or national ID dependency.

## 4. Detailed tasks
1. **Integration register update.** `docs/integrations/INTEGRATION_REGISTER.md` (from Prompt 01) gets per-integration status: interface, fake, real adapter (Not started / Gated EV / Built / Verified in sandbox / Production-ready), owner, secrets required, monitoring and runbook.
2. **Orange SMS (EV-10).**
   - If `docs/decisions/external-inputs/EV-10.md` exists with API documentation and test credentials: implement `OrangeSmsProvider` (send, delivery reports, sender ID, error mapping for pre- and post-acceptance), contract tests against the sandbox, configure post-acceptance refund rules per the agreement (D-30), and monitor delivery rates (D-28 trigger: below 95% over a month or an outage above 24 h raises an alert recommending the second-provider work in Prompt 45).
   - Otherwise keep the Fake and record the deferral.
3. **Mobile Money (EV-09).**
   - With signed agreement records and sandbox credentials per provider (Orange Money Liberia; Lonestar Cell MTN MoMo): implement adapters with initiate, status query, webhook verification and statement parsing, all idempotent, plus reconciliation mapping and sandbox contract tests.
   - **Never guess API endpoints or fields.** Use only the documentation AfroLandTech supplies and flag anything unverifiable.
   - Otherwise keep manual verification only.
4. **Email.** A production SMTP provider (AfroLandTech chooses) with SPF, DKIM and DMARC documented, bounce handling, and Mailpit kept for dev.
5. **Web push.** VAPID keys in secrets, delivery and expiry cleanup, and a fallback to in-app.
6. **Malware scanning.** ClamAV host service for production with freshclam updates and a health check. Quarantine workflow verified.
7. **Bank statements.** CSV import formats for school bank reconciliation and AfroLandTech provider statements. Column mapping is configurable. No bank APIs.
8. **Card printers.** Confirm the print-ready PDF approach works with the OS driver on at least one real printer setup (Prompt 35 evidence).
9. **Live media.** Confirm the `LiveMediaProvider` config for the separate server (Prompt 32).
10. **Map tiles.** Confirm the release process and licence record (EV-12).
11. **Independence check (D-01).** Run the application with outbound network blocked except the configured providers. Every core workflow (registration, promotion, transfers, reporting, verification) still works, with provider-dependent sends queued or failed gracefully. Record this as evidence.
12. **Future third-party API.** Document the gating model (per school, per scope tokens) without building external consumer onboarding (Phase 7 by demand).

## 5. Required Claude Code agents
integrations-notification-engineer (lead), security-engineer (secrets, webhooks), financial-integrity-specialist (MoMo reconciliation), infrastructure-dr-engineer, code-reviewer.

## 6. Required skills
notifications-sms, mobile-money-integration, api-development, laravel-security, monitoring-observability.

## 7. Required external tools
Provider sandboxes (only with agreements), ClamAV, an SMTP provider, web push, Pest contract tests.

## 8. Expected files and deliverables
Adapters (where unblocked), contract tests, the integration register, provider runbooks, and independence-check evidence.

## 9. Database changes
Provider-specific reference columns if needed (e.g. provider message IDs).

## 10. Security requirements
- Secrets only in the secret store.
- Webhook signatures and replay windows.
- Least-privilege provider credentials.
- No real customer data in sandbox tests.

## 11. Tenant isolation requirements
Provider callbacks resolve the tenant from stored references, never from untrusted payload fields alone. Isolation tests on webhook handlers.

## 12. Automated tests
Contract tests per adapter (fake and sandbox), webhook signature, replay and idempotency, the delivery-rate alert, the independence check script, and the EICAR test in production-like configuration.

## 13. Manual verification
With the Orange sandbox (if available), send a test SMS to an AfroLandTech staff phone and confirm the delivery report.

## 14. Acceptance criteria
- AC1: Every §20 integration has an interface, a fake, tests and a runbook. The register is current.
- AC2: Real adapters exist only where EV inputs are recorded. Otherwise safe interim behaviour, documented.
- AC3: The independence check passes (D-01).

## 15. Dependencies on previous prompts
18, 26, 31, 32, 39 Passed.

## 16. Conditions before proceeding
Whatever EV inputs AfroLandTech has supplied. Missing ones are recorded as deferrals, not blockers.

## 17. Documentation updates
Integration register, runbooks, CHANGELOG and the register.

## 18. Final report requirements
Protocol section D, plus a per-integration status table.
