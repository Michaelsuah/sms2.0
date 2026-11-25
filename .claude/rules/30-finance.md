---
paths:
  - "app/Modules/Finance/**"
  - "app/Modules/Billing/**"
  - "app/Modules/Subscription/**"
  - "app/Modules/Payroll/**"
  - "app/Modules/Sms*/**"
---
# Money (§10.6, §12.5, §13)
- Money is never a float. Use the Money value object with decimal strings and explicit rounding per currency.
- Every monetary record stores the original amount and currency, the rate applied (reference and value) and the converted amount. Rates are insert-only.
- Ledgers are append-only. Corrections are reversal entries with a reason.
- AfroLandTech subscription records (central) and school finance (tenant) never mix. The single bridge is the D-71 manual expenditure line, which never writes to the central ledger.
- No price, fee, rate or statutory deduction is hardcoded. Prices are configuration entered by AfroLandTech management.
