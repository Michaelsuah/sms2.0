# PROMPT 18 — Notification Engine and central SMS credit ledger

## 1. Purpose
Build the single, centralized, SMS-first Notification Engine that every module must use. It covers in-app, SMS, web push and email channels, templates, per-channel queues and delivery tracking. It also builds the central SMS credit ledger with atomic send-time reservation, non-expiring credits (D-29) and the 500-credit-per-term emergency allowance with negative-balance recovery (D-31).

## 2. Architecture sections to review
§12, §12.1–§12.6 (all), §10.7 (SMS and Notifications modules), §9.2 (ledger in CDB; message history in SDB), §18.1 (rate limiting), §21 ("SMS sending → SMS Credit Ledger"), §21.1 (emergency allowance dependencies), §22 (SMS templates configurable; allocations platform-only), §26.0 records D-28–D-32, §26.2 (Orange agreement EV-10, prices EV-11).

## 3. Implementation objectives
- Modules raise notification requests and never send directly.
- SMS cost (segments × recipients) is reserved atomically before queueing, so parallel workers can't overspend.
- Failures never roll back the triggering business action.
- The ledger is append-only, with balance = sum of entries.
- Orange is the first adapter, behind an interface. A Fake adapter is used until the Orange agreement and credentials are supplied.

## 4. Detailed tasks
1. **Engine API.**
   - `Notify::send(NotificationRequest)`, where the request carries: type key, recipients (users, guardians, phone numbers, groups resolved by module resolvers), template key plus data, requested channels, priority (normal or emergency), scheduled_at, idempotency key, and the originating module and record.
   - Template resolution per school (`notification_templates` with placeholders; school-configurable SMS templates, §22). Defaults are seeded in plain English.
   - Channel selection uses school config per notification type (§22 "Notification channel preference"), restricted to what the platform allows.
2. **Channels.**
   - In-app: tenant `notifications` inbox, always available.
   - SMS: `SmsProvider` interface with `OrangeSmsProvider` (configured only after EV-10; until then it is not registered) and `FakeSmsProvider` (dev/test, recording to a table).
   - Email: Laravel mail through SMTP; Mailpit in dev.
   - Web push: VAPID keys from secrets. The PWA subscription endpoint stores subscriptions. Delivery is completed in Prompt 30, but the adapter exists now.
3. **Queues.** A per-channel queue (`notifications`), retries with backoff, a dead-letter list visible to the sender ("failed SMS handling", §12.3). Delivery status per recipient, channel and attempt (Queued, Sent, Delivered, Failed) with timestamps. Provider delivery-report webhook handler with signature verification, once the provider is known.
4. **SMS capabilities (§12.3).** Individual, bulk, class (all guardians of a class), grade/level, parent/teacher/staff/school-wide, emergency, scheduled, templates, queues, tracking, failed handling, history (tenant `sms_messages` and `sms_recipients`), usage tracking, and reporting of volume, cost and delivery rate by module and date (§12.3). Bulk and school-wide sending needs specific permissions (§12.5 school view).
5. **SMS credit ledger (central, §12.5).**
   - `sms_credit_ledger` (append-only) with entry types: plan_allocation, topup_allocation, adjustment (+/−, reason mandatory), consumption, refund, reservation and release (or implement reservations in a separate `sms_reservations` table and record consumption on send; document the choice in ADR 0015), emergency_use, emergency_recovery.
   - Plan allocation entries are created automatically each billing cycle where the school's plan includes credits (§12.5, §13.5). The billing-cycle trigger arrives with Prompt 26; until then plan allocations are entered by an authorized platform administrator.
   - **No expiry entry type** (D-29). Add a test that the enum has no expiry value.
   - Ledger rows hold quantities only, never message content.
   - Balance = SUM. Add a materialised balance cache table only if needed, reconciled nightly.
6. **Send-time enforcement.**
   - Segment calculation: GSM-7 160 / 153 multipart; Unicode (UCS-2) 70 / 67 multipart.
   - Cost = segments × recipients.
   - Reserve atomically (row lock on the per-tenant balance row or a Redis Lua script with DB confirmation; document in the ADR).
   - Insufficient balance → do not queue; show the shortfall and options (reduce recipients, request a top-up).
   - On final failure: release or refund per D-30. Pre-acceptance failures are refunded automatically. Post-acceptance undelivered messages are **not** refunded automatically (EV-10) but are listed for platform goodwill adjustment.
7. **Emergency SMS (D-31).**
   - Permission `sms.emergency`; message flagged emergency.
   - Can exceed the normal balance within the per-term allowance (central config `emergency_allowance_credits = 500`, per school per academic term). Term boundaries come from the school's academic calendar, or a platform-defined term table if the school hasn't configured one; record the choice in the ADR.
   - A negative balance is created. Each emergency use is its own ledger entry linked to user, message and term.
   - On the next allocation, an emergency_recovery entry recovers as much as possible, and any remainder carries forward.
   - Notify AfroLandTech and the school's authorized administrator. Audit.
   - The allowance renews each term and is **not** added to the ordinary balance.
8. **Platform and school consoles.**
   - Platform: allocate (plan, top-up), adjust with a reason, view balances and consumption by county, district, module and date, low-balance and unusual-consumption alerts, reconciliation against capacity purchased (a manual entry of purchased capacity).
   - Top-ups are recorded manually with the agreed amount and reference until a price list exists (D-32). **No price is hardcoded.**
   - School: own balance, usage by module, user and date, allocation history, low-balance alert config. The school can't change its balance.
   - The initial SMS allocation at provisioning (Prompt 12 pending instruction) is now executed.
9. **Governance SMS.** SMS sent to governance users is charged to an AfroLandTech platform allocation, not the school (§12.6).
10. **Wire existing callers.** Auth resets and MFA SMS fallback (Prompt 06), provisioning invitations and onboarding status notices (Prompt 12), lifecycle and manual-export notices (Prompt 13), feature notices (Prompt 08) and possible-duplicate review requests to identity reviewers (Prompt 16, §12.6) move from the Fake channel to the engine.
11. **Feature keys.** SMS sending, Emergency SMS and Parent grade-change SMS are separate capabilities.

## 5. Required Claude Code agents
integrations-notification-engineer (lead), financial-integrity-specialist (ledger), security-engineer, multi-tenancy-specialist, code-reviewer.

## 6. Required skills
notifications-sms, financial-integrity, tenancy-isolation, api-development, pest-testing.

## 7. Required external tools
Redis queues, Mailpit, Fake SMS adapter, web-push library, Pest.

## 8. Expected files and deliverables
`app/Modules/Notifications/**`, `app/Integrations/Sms/**`, `app/Modules/SmsCredits/**` (central), consoles, ADR 0015, `docs/modules/notification-engine.md`, and `docs/integrations/orange-sms.md` (adapter contract and what is needed from the agreement).

## 9. Database changes
- Central: `sms_credit_ledger`, `sms_reservations`, `sms_emergency_allowances` (per school and term), `sms_capacity_purchases`, `platform_sms_allocations`.
- Tenant: `notification_templates`, `notification_preferences`, `notifications` (inbox), `notification_deliveries`, `notification_attempts`, `sms_messages`, `sms_recipients`, `push_subscriptions`, `scheduled_notifications`.

## 10. Security requirements
- No provider credentials in code.
- Webhook signature verification.
- Rate limiting per tenant on sends.
- The emergency permission is segregated.
- Phone numbers are never in URLs or logs.
- Ledger corrections only by reasoned adjustment.

## 11. Tenant isolation requirements
- Ledger rows are per tenant reference.
- Message content stays in the tenant DB.
- Tests: tenant A can't read B's history or balance, and a job for A can't consume B's credits.

## 12. Automated tests
- Segment calculation (GSM-7 and Unicode edge cases).
- Concurrency: 20 parallel bulk sends never overspend.
- Insufficient balance blocks queueing.
- Refund classification per D-30.
- Emergency: within allowance → negative balance; next allocation recovers; partial recovery carries forward; the allowance resets next term; non-emergency sends are still blocked at ≤ 0.
- No expiry type exists.
- Idempotency: no duplicate notification per (event, recipient, channel).
- A failure doesn't roll back the business action.
- Isolation.

## 13. Manual verification
Send a class SMS with the Fake provider in demo1 and inspect balance, history, and the platform view.

## 14. Acceptance criteria
- AC1: Every module notification goes through the engine (arch test forbids direct Mail/SMS usage in modules).
- AC2: All §12.3 capabilities are available, with tracking and history.
- AC3: Ledger is append-only, non-expiring, with atomic reservation and no overspend under concurrency.
- AC4: D-31 emergency allowance and recovery work exactly as specified.
- AC5: Orange adapter is gated behind EV-10; the Fake is used otherwise; no prices hardcoded.

## 15. Dependencies on previous prompts
17 Passed (Phase 1 exit).

## 16. Conditions before proceeding
None.

## 17. Documentation updates
Module doc, ADR 0015, the integration register, a school admin quick guide "Sending SMS and checking credits", CHANGELOG and the register.

## 18. Final report requirements
Protocol section D, plus concurrency test evidence and a ledger invariant report.
