# PROMPT 26 — Per-student AfroLandTech subscription billing and Mobile Money service (Phase 3 exit)

## 1. Purpose
Implement AfroLandTech's own revenue system. It lives in the central DB and is completely separate from school finance (D-09). It covers:
- billing-period snapshots of eligible students (Active on the snapshot date, D-67)
- per-student charges in USD by default, payable in USD or LRD at dated AfroLandTech rates (D-35)
- individual and bulk payments, with deterministic selection-order allocation and unallocated excess (D-68)
- manual verification and reconciliation, receipts, and maker-checker refunds and reversals
- the provider-agnostic Mobile Money adapter, live only after agreements (D-33)
- the school-facing read-only subscription area, and subscription control and suspension

Then pass the Phase 3 exit gate.

## 2. Architecture sections to review
§13 and §13.1–§13.13 (all), §10.6.8 and D-71 (duplicate interplay), §9.2.1 (central ledger; school copy read-only; subscription sync is cross-tenant service #4), §8.4.1 (only AfroLandTech confirms payments), §16.1.1 (Finance & Billing Officer), §18.5 (maker-checker), §12.6 (subscription notifications), §26.0 records D-33–D-35, D-67, D-68, §26.2 (EV-09, EV-11, EV-17), §29.C.

## 3. Implementation objectives
- AfroLandTech can always answer: how much each school owes, how much has been received, which students are covered, and which charges remain outstanding.
- A payment is never confirmed by a reference alone.
- There are no duplicate transactions or allocations.
- **No price is invented**: no billing run happens until a rate is entered (D-34).

## 4. Detailed tasks
1. **Configuration (central, AfroLandTech management only).**
   - Plans and per-school or tier rates; billing currency (default USD; another currency only by a recorded decision); frequency; billing period dates; eligibility rules (default D-67); discounts and penalties (§13.5; configuration only, never invented); optional pro-rating flag (default off).
   - A billing run is refused while no rate is configured, with a clear message.
   - AfroLandTech exchange rates are a separate insert-only table (LRD↔USD) entered by an authorized finance user.
2. **Billing run.**
   - A queued `billing` job per school uses subscription sync (cross-tenant service #4) to read only enrollment status (student refs, Learner ID, School Student ID) for students **Active on the snapshot date**.
   - It stores the snapshot list and creates one charge per student (school, student refs, period, rate, amount due, amount paid, status).
   - Later enrollment changes never alter the snapshot; corrections are approved and audited credits or adjustments.
   - Students admitted after the snapshot are charged from the next period (unless pro-rating is configured). Students who leave after the snapshot keep that period's charge.
   - Graduates are excluded from later runs (Prompt 22 status).
3. **Payments.**
   - Payment requests: AfroLandTech requests payment for outstanding charges (§13.2).
   - Individual: a student, parent or guardian, or an authorized school representative initiates a payment for one charge.
   - Bulk: an authorized school user selects students. The screen shows each student's charge and the total. **The selection order is stored** with the payment request.
   - Payment record: total, currency, rate where LRD (LRD received, rate reference and value, USD credited), payment reference, provider transaction ID, channel, date, payer, initiator, verification status and method. Statuses: Pending, Successful, Failed, Reversed, Refunded, Partially Allocated.
4. **Verification.**
   - Verification comes only from:
     - a provider confirmation (webhook or status query, through the adapter), or
     - authorized manual verification by AfroLandTech finance, with the verifier recorded and a second approver above a configured amount.
   - A school user can **never** mark a payment received.
   - Entering a reference or recording the D-71 school expenditure never confirms anything.
5. **Allocation engine (D-68).**
   - Deterministic and idempotent: walk the stored selection order; fully cover charges while funds remain; then at most one partial allocation (that charge becomes Partially Paid); remaining students keep their balances; any excess goes to identifiable **unallocated funds** linked to the payment, payer and school.
   - Never alphabetical or by amount. Never over-allocate. Never allocate to students outside the initiating selection.
   - Unique constraints prevent duplicate allocations. Webhook and sync retries are idempotent.
6. **Unallocated, unmatched and reconciliation.**
   - Investigation queues.
   - Authorized allocation or refund of unallocated funds.
   - Provider statement import (CSV) and matching against central records and allocations.
   - Settlement records (to the AfroLandTech account). Subscription money is never deposited into a school's ordinary fee account unless an explicitly approved collection arrangement exists, which keeps ownership, settlement and reconciliation records (§13.10).
   - Refunds and reversals are maker-checker.
   - Downloadable and printable receipts. AfroLandTech issues its official receipt only after verification.
7. **Mobile Money adapter (D-33).**
   - Interface `MobileMoneyProvider` with initiate, queryStatus, verifyWebhook and parseStatement.
   - Ship `ManualVerificationProvider` and `FakeProvider`.
   - **Do not build an Orange Money or Lonestar MTN MoMo adapter** until `docs/decisions/external-inputs/` holds the signed agreement record and AfroLandTech supplies sandbox credentials (EV-09). Prompt 40 adds them. Document the adapter contract in `docs/integrations/mobile-money.md`.
8. **School-facing subscription area (§13.9).**
   - A read-only synchronized copy in the tenant DB (`subscription_charges_copy`, `subscription_payments_copy`), clearly separate from school fees and accounts.
   - Authorized users see per-student charges and statuses, outstanding charges, bulk selection with totals, payments and allocations, references, dates, channels, receipts and summaries.
   - They can initiate payments but never confirm them or alter allocations or settlements.
   - The area shows whether a D-71 expenditure entry exists for a payment.
9. **Complete the D-71 cross-workflow duplicate check.** Extend the Prompt 24 check to synchronized subscription payments. When the bursar records a school-funded payment, offer to link it to the synchronized payment record. The same payment is never recorded twice. The synchronized records themselves are never counted as expenditure.
10. **Parent visibility.** In the Parent Portal (Prompt 29 surfaces it; the API comes now), a parent sees only their own child's charge and can initiate a payment. Never other students' charges.
11. **Subscription control (§13.5).**
    - Suspend or restrict a school for non-payment under the subscription terms (status in the registry), without affecting other schools, deleting or altering records, blocking public verification, or blocking legally required transfers or records release.
    - An overdue school can always view and pay.
    - Restore on payment.
12. **Notifications (§12.6):** charges generated, payment received and verified, payment failed, allocation completed, unallocated funds, suspension warnings.
13. **Reports.** Platform: by school, student, period, channel, outstanding, unallocated, reconciliation status. School view: its own.
14. **Retention.** Subscription records are Category 2, kept for at least the accounting retention period AfroLandTech's accountant confirms; interim: never deleted (§9.10.6 row 4, EV-17).
15. **Phase 3 exit.** E2E: billing run → bulk payment with excess → manual verification by two users → allocation → school copy synced → D-71 entry linked without duplication → reports reconcile. Plus the Prompt 23–25 scenarios. Write `docs/evidence/PHASE_3_EXIT.md`.

## 5. Required Claude Code agents
financial-integrity-specialist (lead), integrations-notification-engineer (adapter, webhooks), multi-tenancy-specialist (sync service), security-engineer (mandatory), code-reviewer, chief-architect (Phase 3 sign-off).

## 6. Required skills
financial-integrity, mobile-money-integration, tenancy-isolation, api-development, laravel-security, pest-testing.

## 7. Required external tools
FakeProvider, a CSV import library, Pest (property tests).

## 8. Expected files and deliverables
`app/Modules/Subscription/**` (central), `app/Integrations/MobileMoney/**`, the tenant subscription copy module, platform and school UIs, docs, `docs/integrations/mobile-money.md`, and `docs/evidence/PHASE_3_EXIT.md`.

## 9. Database changes
- Central: `subscription_plans`, `subscription_rates`, `platform_exchange_rates` (insert-only), `billing_periods`, `billing_snapshots`, `billing_snapshot_students`, `subscription_charges`, `charge_adjustments`, `payment_requests` (with `selection_order` JSON), `payments`, `payment_allocations` (unique on payment+charge), `unallocated_funds`, `payment_verifications`, `refunds`, `reversals`, `provider_statements`, `provider_statement_lines`, `reconciliation_matches`, `settlements`, `official_receipts`.
- Tenant: `subscription_charges_copy`, `subscription_payments_copy`, `subscription_allocations_copy`.

## 10. Security requirements
- Separate permissions for initiation (school) and for verification, allocation, reconciliation, refunds and reporting (AfroLandTech).
- Maker-checker for manual verification above a threshold, refunds and reversals.
- Webhook signature and replay protection.
- Idempotency everywhere.
- Original amounts, currency, rate, date and reference preserved permanently.

## 11. Tenant isolation requirements
- Sync reads only enrollment status fields per tenant and writes only the copy tables.
- Isolation: school A can never see B's charges. A parent sees only their own child.
- Cross-tenant sync is audited.

## 12. Automated tests
- No rate → no billing.
- D-67 snapshot eligibility (active on the date only), snapshot immutability, post-snapshot admission charged next period.
- D-68 property tests: random selections and payment amounts → allocations follow selection order, at most one partial, excess unallocated, sum invariant holds, idempotent on replay.
- No duplicate transaction by provider reference.
- A school user can't confirm.
- Reference alone never confirms.
- Manual verification needs a second approver above the threshold.
- LRD payment stores LRD, rate and USD credited.
- Suspension effects and exceptions.
- D-71 cross-workflow duplicate blocked.
- Parent scope.
- Isolation.
- The Phase 3 exit E2E.

## 13. Manual verification
An AfroLandTech finance user enters a test rate, runs billing for demo1, a school user pays 10 selected students with an excess, a second finance user verifies, and both views are checked.

## 14. Acceptance criteria
- AC1: Central ledger, snapshots and per-student charges per §13.6/D-67; no billing without a rate.
- AC2: Allocation exactly per D-68, idempotent, with unallocated funds handled.
- AC3: Verification rules per §13.11; maker-checker; receipts; reconciliation.
- AC4: The school area is read-only with initiation only; the parent sees only their own child; D-71 duplicates prevented across workflows.
- AC5: Adapter interface with Manual and Fake only (EV-09 gate).
- AC6: **Phase 3 exit** evidence signed off.

## 15. Dependencies on previous prompts
16, 18, 22, 23, 24, 25 Passed (the Phase 3 exit includes the Prompt 23–25 scenarios).

## 16. Conditions before proceeding
None. EV-09 and EV-11 are open with safe interim behaviour.

## 17. Documentation updates
Module docs, integration doc, an AfroLandTech finance runbook "Verifying and allocating subscription payments", a school guide "Paying the AfroLandTech subscription", CHANGELOG, and the register (tag `phase-3`).

## 18. Final report requirements
Protocol section D, plus allocation property test evidence and the Phase 3 verdict.
