# PROMPT 24 — Funds, budgets, procurement, practical accounting foundation and the D-71 line

## 1. Purpose
Complete school financial control:
- school funds, including restricted funds
- budgets and budget versus actual
- purchase requests through to payment authorization with maker-checker
- the practical accounting foundation (D-56): cashbook, bank accounts, CSV bank reconciliation, receivables and payables, a simple chart of accounts, hidden balanced postings and statements
- the single permitted school-side entry for a school-funded AfroLandTech subscription payment (D-71)

## 2. Architecture sections to review
§10.6.4, §10.6.5, §10.6.6, §10.6.8 (complete D-71 text), §11.10 (Procurement as its own activatable module), §11.14 (grants link), §13.1, §13.9, §13.13, §18.5 (maker-checker: restricted-fund transfers, school payments above threshold), §21.1 (accounting foundation and D-71 dependencies), §28 (full General Ledger deferred), D-56, D-71, §33.7 (D-71 implementation notes).

## 3. Implementation objectives
- Trustworthy cash, fund and budget control for non-accountants.
- Every transaction posts automatically to balanced entries in the background.
- A restricted fund is never spent outside its purpose.
- The D-71 line has no income alternative, carries duplicate prevention, and **never** touches the central subscription ledger.

## 4. Detailed tasks
1. **Chart of accounts.** A simple, school-configurable chart (asset/cash/bank, receivables, payables, income categories, expense categories, fund balances). Seed a minimal default that the school can edit. It must include the dedicated expense category "AfroLandTech Platform Subscription Payment" (operating/technology subscription expense), which is locked from being re-typed as income.
2. **Cash and bank accounts.** Per currency, with opening balances. The cashbook view lists receipts and payments per account with running balance.
3. **Balanced postings (hidden).**
   - Every financial event (invoice, payment, income, expenditure, fund transfer, payroll posting from Prompt 25) posts a balanced entry set (debits = credits per currency) to `ledger_postings` through the hook from Prompt 23.
   - Postings are append-only, and reversals post contra entries.
   - There are **no manual journal entry screens** (the full GL is deferred, D-56).
4. **Funds (§10.6.5).**
   - Fund records with name, purpose, type (general, designated, restricted), source, amount and currency, date received, receiving account, restrictions, conditions, reporting obligations, end date, allocations, linked expenditures, calculated remaining balance (never typed), documents and approval history.
   - A restricted fund can only be charged for allowed purposes by users with fund permissions.
   - Transfers out of a restricted fund need a documented reason and maker-checker.
   - Fund statement: opening, receipts, expenditures, transfers, closing, per fund and currency.
5. **Budgets (§10.6.4).**
   - Annual, department and fund budgets with lines by expense category in a stated currency.
   - States: Draft → Submitted → Approved → Active → Closed, with revisions as versions.
   - Budget vs actual includes commitments (approved POs).
   - An overspend warning appears before a commitment is approved. Whether over-budget is blocked or allowed with a second approval is a school setting.
6. **Procurement (§10.6.4, §11.10, activatable).**
   - Purchase request → approval → purchase order → goods received (inventory link later in Prompt 35) → supplier bill → payment authorization.
   - The supplier register's payment details are visible to finance roles only.
   - Payment maker-checker: the preparer and approver must differ above a school threshold; below it, one authorized user may record the payment.
7. **Bank reconciliation.** Import a statement CSV with a column-mapping UI, or enter statement lines manually. Match against cashbook entries (auto-suggest by amount, date and reference). Unmatched items list. Reconciliation report.
8. **Receivables and payables.** Aging reports from invoices (Prompt 23) and supplier bills.
9. **Statements.** Income and expenditure statement, fund statements, cash position, receivables and payables aging, budget vs actual, through ReportOutput (PDF/XLSX).
10. **D-71 subscription payment expenditure line.**
    - A dedicated form with fixed description "AfroLandTech Platform Subscription Payment", locked to the dedicated expense category. **No income category is offered** (UI and server validation).
    - Required fields: amount, currency (with rate per §10.6.2), payment date, payment method, transaction reference, and supporting evidence (bank transfer confirmation, mobile money confirmation, or equivalent; file upload).
    - Optional later attachment of AfroLandTech's official receipt to the same entry.
    - Follows normal expenditure approval rules.
    - Appears in the cashbook, expenditure reports and bank reconciliation.
    - **Duplicate prevention:** check reference + method + amount + date against existing school expenditure entries. If a match exists (for example a general expenditure entry already recorded), block and link to it. The check against payments synchronized from the central subscription area is completed in Prompt 26, which adds the cross-workflow test. Record the open item in the register.
    - Corrections by audited reversal only; no edit or delete.
    - **No automatic posting, API call, job or sync from this entry to the central ledger.** Add an arch test: the Accounting module can't reference any central Subscription model or connection.
11. **Feature keys:** finance.funds, finance.budgets, procurement, finance.accounting, finance.bank_reconciliation.

## 5. Required Claude Code agents
financial-integrity-specialist (lead), laravel-backend-engineer, livewire-frontend-engineer, security-engineer (mandatory), code-reviewer.

## 6. Required skills
financial-integrity, laravel-module-development, mysql-schema-migrations, laravel-security, pest-testing.

## 7. Required external tools
A CSV import library, Pest (property tests), a PDF/XLSX writer.

## 8. Expected files and deliverables
`app/Modules/Finance/{Accounts,Postings,Funds,Budgets,Procurement,BankReconciliation,Statements,SubscriptionExpense}/**`, UIs, docs, and `docs/modules/accounting-scope.md` stating what is deferred (D-56).

## 9. Database changes
Tenant: `chart_of_accounts`, `cash_bank_accounts`, `ledger_postings` (append-only), `funds`, `fund_allocations`, `fund_transfers`, `budgets`, `budget_versions`, `budget_lines`, `suppliers`, `purchase_requests`, `purchase_orders`, `goods_receipts`, `supplier_bills`, `payment_authorizations`, `bank_statements`, `bank_statement_lines`, `reconciliation_matches`, `subscription_expense_entries` (or flagged expenditure rows plus evidence links).

## 10. Security requirements
- Maker-checker for restricted fund transfers and payments above the threshold (D-60).
- Every budget, approval, commitment and payment action is audited (§10.6.4).
- Supplier payment details restricted.
- Postings append-only.
- The D-71 separation is enforced by an arch test.
- Evidence files restricted.

## 11. Tenant isolation requirements
Isolation tests for every finance route, import and report.

## 12. Automated tests
- Postings always balance per currency (property test across random events).
- Restricted fund misuse is blocked.
- Fund transfer needs a second approver.
- Remaining balance is calculated.
- Budget versioning and overspend warning or block per setting.
- The procurement chain end to end.
- Payment maker-checker threshold.
- Bank CSV import and matching.
- D-71: income category impossible; duplicate blocked against an existing expenditure; reversal only; arch test shows no central ledger reference.
- Isolation.

## 13. Manual verification
A bursar records a grant into a restricted fund, attempts a non-allowed expense (blocked), records the D-71 subscription payment with evidence, and reconciles a sample bank CSV.

## 14. Acceptance criteria
- AC1: Funds, budgets, procurement and payment authorization per §10.6.4–§10.6.5.
- AC2: Practical accounting per D-56 (no GL screens) with balanced background postings and the listed statements.
- AC3: D-71 implemented exactly per §10.6.8 and §33.7.
- AC4: Maker-checker items enforced. Isolation passes.

## 15. Dependencies on previous prompts
23 Passed.

## 16. Conditions before proceeding
None.

## 17. Documentation updates
Module docs, a bursar quick guide "Funds, budgets & recording the AfroLandTech subscription payment", CHANGELOG and the register.

## 18. Final report requirements
Protocol section D, plus the posting balance invariant evidence.
