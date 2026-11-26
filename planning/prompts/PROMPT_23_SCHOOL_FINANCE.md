# PROMPT 23 — School fees, billing, payments, financial categories and dual currency

## 1. Purpose
Build the school's own finance module: fee structures and items, student billing with installments, payments (including partial and cross-currency), receipts and statements, income and expenditure records, financial categories with billing rules (§10.6.1), and LRD/USD dual currency with dated immutable exchange rates (§10.6.2). It stays completely separate from AfroLandTech subscription billing.

## 2. Architecture sections to review
§10.6 (module table), §10.6.1, §10.6.2, §10.6.7, §10.6.8 (separation), §13.1 (AfroLandTech Mobile Money is never used for school fees), §5 (LRD/USD, mobile money prevalence), §9.11.6 (finance uses periods only for per-period fee items), §16.2 and §18.2 (finance roles), §17 (financial, scholarship/waiver/ward, currency reports), §21 (dependencies), §24 (financial accuracy).

## 3. Implementation objectives
- Accurate, auditable school billing in two currencies.
- Category treatments are applied at invoicing, never by editing totals.
- Every monetary record keeps the original amount, currency, the rate applied (reference and value) where a conversion occurred, and the converted amount in the operating currency on that date (§10.6.2).
- Rates are never edited once used.
- Category is never an academic input.

## 4. Detailed tasks
1. **Currency settings (§10.6.2).**
   - Operating (reporting) currency, accepted payment currencies, rounding and precision per currency.
   - Exchange rates: USD→LRD and LRD→USD as **two separate dated rates**, entered by an authorized finance role with effective date/time, user and an optional note or source.
   - Insert-only: a rate used by a transaction is never edited, and corrections are new rates.
   - No automatic feeds (out of scope, §28).
2. **Fee structure and items.**
   - Fee items have a name, currency, amount, applicability (class level/section, academic year, period-based or one-off) and category (tuition, registration, exam, uniform, transport, hostel…; school-defined).
   - Installment plans: dates and percentages or amounts.
3. **Financial categories (§10.6.1).**
   - Starter categories (Regular, Partial Scholarship, Full Scholarship, Tuition Waiver, Ward) that the school can rename, disable or extend.
   - For each fee item, a treatment: no change, percentage discount, fixed discount (in the item currency), full waiver, or replacement amount. Plus remaining obligations and an effective year/period.
   - Optional scholarship sponsor.
   - Assignment: one category per student per year, changeable at a period boundary with permission, effective date, reason and optional approval. Audited. Never retroactive unless an authorized adjustment is made.
   - Ward links to a staff record and relationship. If that staff member leaves, the student is flagged for review and not changed automatically.
   - Renewal and end dates are recorded but not evaluated automatically.
   - **Visibility:** finance roles and authorized administrators only. Never on grade sheets, report cards, transcripts, ID cards or portals. Never an input to grading, ranking, promotion, attendance, timetabling, document eligibility or portal access (§10.6.1), and never an input to any academic module. A category never creates a balance or a hold by itself. Enforce with an arch test and a UI test.
4. **Billing.**
   - Invoice generation per student per billing run (period or year), as a queued `billing` job.
   - Each invoice line stores gross amount, category adjustment and net amount, plus currency.
   - Installments.
   - Balance is held in the invoice currency.
   - Invoices are immutable after issue; corrections go through credit notes or adjustments with permission and a reason.
5. **Payments.**
   - Recorded by the school (cash, bank, mobile money as a **method label**; the school receives the money itself; AfroLandTech doesn't collect school fees, §10.6.7).
   - Cross-currency: for a USD invoice paid in LRD, store the LRD tendered and the USD credited at the rate in effect, and show both plus the rate on the receipt.
   - Split payment: two payment lines on one receipt.
   - Partial payments and allocation to invoices. The document does not fix a default allocation order: record the bursar's choice on every payment; any default (e.g. oldest first) is an implementation recommendation in an ADR, not a product rule (open question raised in Prompt 01).
   - Receipts are numbered server-side (pattern) and never reused.
   - Payment reversal by an authorized role with a reason. Maker-checker above a school threshold is an implementation recommendation (ADR): D-60/§18.5 names "school payments above a threshold", which §10.6.4 applies to expenditure payments (open question raised in Prompt 01).
6. **Income and expenditure (basic records).** Non-tuition income (donations, other fees) and expenditure entries with categories, supporting documents (FileStore), currency and rate fields. Prompt 24 extends these with funds, budgets and accounting postings; design the posting hook interface now.
7. **Statements and reports.** Student financial statement; outstanding balances and aging; income and expenditure; scholarship, waiver and ward value (gross vs net); currency and exchange-rate reports with totals in the operating currency **and by original currency** for daily cash reconciliation (cashiers hold LRD and USD separately).
8. **Parent view hook.** A read-only balance and statement API for the Parent Portal (Prompt 29).
9. **Guardrails.**
   - No AfroLandTech subscription data in school finance tables. Add an arch test that the Finance module never references Subscription models.
   - The subscription area (Prompt 26) is a separate UI section.
10. **Feature keys:** finance.billing, finance.categories, finance.currency, finance.income_expenditure.

## 5. Required Claude Code agents
financial-integrity-specialist (lead), laravel-backend-engineer, livewire-frontend-engineer, security-engineer (mandatory), code-reviewer.

## 6. Required skills
financial-integrity, laravel-module-development, mysql-schema-migrations, laravel-security, pest-testing.

## 7. Required external tools
bcmath or brick/money (from Prompt 04), a PDF renderer (receipts and statements), Pest (property tests).

## 8. Expected files and deliverables
`app/Modules/Finance/{Currency,Fees,Categories,Billing,Payments,IncomeExpenditure,Reports}/**`, UIs, receipt and statement templates, and docs.

## 9. Database changes
Tenant: `currency_settings`, `exchange_rates` (insert-only), `fee_items`, `fee_structures`, `installment_plans`, `financial_categories`, `category_treatments`, `student_financial_categories`, `scholarship_sponsors`, `invoices`, `invoice_lines` (gross, adjustment, net, currency), `credit_notes`, `payments`, `payment_lines` (original amount, currency, rate ref/value, credited amount), `payment_allocations`, `receipts`, `receipt_counters`, `income_entries`, `expenditure_entries`, `finance_audit` (or the shared audit log).

## 10. Security requirements
- Finance-permission roles only.
- Category visible only to finance and authorized admins.
- Reversals need a reason, with maker-checker above the threshold.
- No floats.
- Rates are immutable.
- Supporting documents are restricted.

## 11. Tenant isolation requirements
Isolation tests for billing jobs, payment routes, receipts and reports.

## 12. Automated tests
- Property tests: invoice net = gross − adjustments; allocations ≤ outstanding; a cross-currency payment credits the exact amount at the stored rate; historical records are never re-converted after a new rate is added.
- Rate edit blocked once used.
- Category rules for each treatment type.
- Category hidden from academic outputs (render the report card and assert absence) and not an academic input (arch).
- Receipt numbering under concurrency.
- Split-currency receipt.
- Reports reconcile by original currency.
- Isolation.

## 13. Manual verification
A bursar bills a class in USD, takes a payment in LRD, issues a receipt showing both amounts and the rate, and runs the daily cash report by currency.

## 14. Acceptance criteria
- AC1: The fee, billing, payment and receipt cycle works with installments and partial payments.
- AC2: Category treatments applied at invoicing, with gross/adjustment/net reporting (§10.6.1).
- AC3: Dual currency per §10.6.2; rates immutable; original values preserved.
- AC4: Category never shown on academic documents or portals and never an academic input.
- AC5: Complete separation from subscription billing (arch test).

## 15. Dependencies on previous prompts
17 Passed. The Phase 2 exit (Prompt 22) is recommended first.

## 16. Conditions before proceeding
None.

## 17. Documentation updates
Module doc, a bursar quick guide "Fees, payments & exchange rates", CHANGELOG and the register.

## 18. Final report requirements
Protocol section D, plus the property test summary.
