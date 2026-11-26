# PROMPT 37 — Reporting service consolidation and platform analytics

## 1. Purpose
Make sure every report family in §17 and §17.4 exists, is consistent and runs through the shared reporting service with the correct exclusions and suppression. Complete the cross-tenant platform analytics (adoption, feature usage, SMS, payments, PWA, exports), which never expose one school's records.

## 2. Architecture sections to review
§17 (report category table and the platform rows), §17.1–§17.4, §8.5 (platform search and reporting), §12.5 (SMS consoles), §14.6.2, §19.1 (export history), §29.A (module inventory), §10.6.1 and §11.8 (exclusions), D-59.

## 3. Implementation objectives
- A complete report catalogue, each entry with an owner module, filters, permissions and PDF/XLSX/print output.
- Platform analytics are aggregated and anonymized where appropriate.
- Payroll and student-level financial-category data are excluded cross-tenant.

## 4. Detailed tasks
1. **Inventory.**
   - Build `docs/reporting/REPORT_CATALOGUE.md` listing every row of the §17 table, the §17.4 additional families, and the reports named in module sections (e.g. memo acknowledgement, ID card issuance, holds, transfers, currency).
   - For each: owning module, prompt where built, route, permissions, filters, outputs and test.
   - Mark any missing report and build it now.
2. **Consistency.**
   - Every report uses `ReportOutput` (arch test).
   - Consistent headers (school, user, date, filters, scope, completeness where relevant), print-friendly layout, plain-language titles.
   - Large reports run as queued jobs on `reports` with a "ready" notification.
3. **Platform analytics.**
   - Aggregated across tenants through the central registry and snapshots or aggregation jobs, never by merging school DBs.
   - Includes: school search and filtering by county, district, category, level, tenant status and subscription status, with school counts, estimated enrollment and actual active-student counts by county and district (§8.5), feature adoption and usage, SMS allocation and consumption (by county, district, module and date), PWA adoption and devices (§14.6.2), payment volume (subscription), tenant export history, onboarding pipeline.
   - SMS platform console (§12.5), if not completed in Prompt 18: low-balance and unusual-consumption alerts and reconciliation of credits allocated against capacity purchased from the provider.
   - Exclusions enforced: payroll, student-level financial categories, HR disciplinary, welfare, clinic.
   - Suppression applies wherever a figure is shown above school level to governance or public audiences. Platform-internal operational figures (e.g. SMS credits per school) are not student counts; document which views are platform-internal and restricted to platform roles.
4. **Report performance.** Index review for the heaviest report queries (EXPLAIN). Caching for dashboards from snapshots. Time budgets recorded.
5. **Phase 7 hooks.** Document where advanced analytics would attach (Prompt 45) without building them.

## 5. Required Claude Code agents
reporting-governance-specialist (lead), database-architect (query performance), security-engineer (exclusions), code-reviewer.

## 6. Required skills
reporting-suppression, data-privacy, mysql-schema-migrations, pest-testing.

## 7. Required external tools
PDF and XLSX writers, Pest.

## 8. Expected files and deliverables
`docs/reporting/REPORT_CATALOGUE.md`, any missing reports, the platform analytics dashboards, and report tests.

## 9. Database changes
Central: `platform_metrics_daily` (aggregates) if needed. Tenant: report indexes as required by EXPLAIN findings.

## 10. Security requirements
- Exclusions enforced.
- Permission per report.
- Exports audited.
- Suppression above school level.

## 11. Tenant isolation requirements
Platform analytics never expose one school's records to another. Isolation tests on platform analytics endpoints for school users (403).

## 12. Automated tests
- Every catalogue row has a passing test (generated test that iterates the catalogue).
- Exclusion arch tests.
- Suppression on governance and public outputs.
- Queued report notification.
- Performance budget checks for top reports.

## 13. Manual verification
A platform admin reviews the SMS consumption and PWA adoption analytics by county.

## 14. Acceptance criteria
- AC1: Every §17/§17.4 report family exists, with tests.
- AC2: Platform analytics are complete and aggregated, with exclusions enforced.
- AC3: All outputs go through ReportOutput, with suppression where required.

## 15. Dependencies on previous prompts
34, 35, 36 Passed.

## 16. Conditions before proceeding
None.

## 17. Documentation updates
Report catalogue, report user guides, CHANGELOG and the register.

## 18. Final report requirements
Protocol section D, plus catalogue coverage counts.
