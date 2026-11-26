# PROMPT 34 — Education governance reporting, aggregation, suppression and grants (Phase 5 exit)

## 1. Purpose
Implement the education governance hierarchy (Principal → DEO → County Education Officer → Ministry level, D-02) inside the Central Platform:
- versioned report definitions and the reporting calendar (D-69)
- the audited report workflow with consolidation
- tenant-scoped aggregation jobs writing de-identified snapshots
- the **single shared small-count suppression step** with complementary suppression (D-59)
- the expiring named-record grant register (D-58)
- multi-level dashboards with completeness labels
- statistics publication approval
- the D-70 Ministry account gate

## 2. Architecture sections to review
§8.6 and §8.6.1–§8.6.6 (all), §16.3, §16.4, §17, §17.1–§17.4, §12.6 (governance notifications), §15.5 (published statistics), §8.8.1 (governance maps), §18.5 (grants maker-checker), §25.1, §26.0 (D-58, D-59, D-69, D-70), §26.2 (EV-05, EV-06), §33.7 (D-59 note).

## 3. Implementation objectives
- Governance users see grouped, aggregated, suppressed statistics only by default.
- Governance views never query school DBs live.
- Reviewers can never edit figures.
- Every output path (dashboards, tables, exports, downloads, public pages) goes through one suppression layer.
- Named-record access requires a grant with a mandatory expiry, revoked automatically and audited.

## 4. Detailed tasks
1. **Indicators and report definitions (§8.6.2, §17.2, D-69).**
   - The indicator catalog: source module, calculation rule, period, filters, permissions, owner.
   - Report definitions (e.g. termly enrollment and attendance return, end-of-year promotion and repetition return, staff return, infrastructure return), each listing indicators, computed vs entered fields, period and due date.
   - **Versioned**; a submitted report keeps its definition version.
   - No invented Ministry forms. Official forms are added only when confirmed.
   - Reporting calendar with due dates.
2. **Aggregation (cross-tenant service #3, §17.3).**
   - Tenant-scoped jobs (`aggregation` queue) run on a schedule and on report preparation.
   - They compute **only defined indicators** from the school's own DB (counts and rates by level, class, sex and age band) and write **snapshots** to the central DB. Snapshots never contain names or identifiers.
   - Payroll, HR disciplinary and performance records (§10.10 Rules), welfare, clinic and student-level financial-category data are excluded.
   - School finance appears above the school only if a definition explicitly asks for an aggregate and the school submits it (§17.1).
3. **Suppression layer (D-59), implemented once.**
   - A `SuppressionService` plugged into the Prompt 04 `ReportOutput` `OutputFilter` **and** into dashboard and table query results **and** into public statistics.
   - Rules:
     - any cell 1–4 is suppressed
     - complementary suppression where a suppressed cell could be recovered from totals, row or column sums, or by subtracting visible figures
     - totals withheld where needed
     - a filter combination that isolates a group of 1–4 returns a suppressed result
   - The threshold is platform-standard (config), and governance users and schools can't lower it.
   - Arch test: every governance controller, Livewire component, export and public statistics route uses the service.
4. **Report workflow (§8.6.3).**
   - Statuses: Draft, Submitted (frozen snapshot; Principal or delegated "on behalf of"), Received, Under Review (claimed), Returned for Correction (reason mandatory; original preserved), Resubmitted (new linked version), Validated, Approved, Rejected (reason mandatory), Escalated, Closed.
   - Every transition records user, role, scope, time and comment.
   - Higher levels can return, comment, validate, approve or reject, but **never edit figures**.
   - Computed figures can't be changed by the Principal. Corrections are made at source and the report is regenerated with both versions kept. Narrative comments and attachments are allowed.
   - Consolidated district and county reports are built from approved lower-level reports and keep links to them.
   - Overdue flags. Reminders through the engine (governance SMS charged to the platform allocation).
5. **Dashboards (§8.6.1, §17.1, §30.2).**
   - Principal reporting dashboard, DEO, County Education Officer and Ministry/National, each with geo-scope filters (Prompt 07) and maps within scope (Prompt 14).
   - Completeness labels on every figure: Complete, Incomplete (n missing), Unverified. Coverage statement: "schools on the AfroLandTech platform".
   - Comparisons and compliance tracking.
   - Dashboards cached read-only for offline viewing with "data as of" (Prompt 30 framework).
6. **Exports (§17.4).** PDF and XLSX through ReportOutput with suppression. Headers carry user, scope, date and completeness. Audited.
7. **Named-record grants (§8.6.6, D-58).**
   - The grant register: grantor (authorized AfroLandTech platform role, at the education authority's written request; reference stored), recipient, purpose, geographic scope including school and record category, start, **mandatory expiry** (creation fails without it).
   - Maker-checker (D-60).
   - A scheduled job revokes grants at expiry; early revocation is allowed.
   - Access under a grant uses a dedicated, audited read path that is **visible to the school** in its audit view.
   - Grants never extend into platform or school administration functions.
8. **Statistics publication.** The Ministry level approves aggregated statistics for publication. They are written to the publication store with period, source, coverage and completeness, and are suppressed. The public site (Prompt 33) displays them.
9. **D-70 gate.**
   - Ministry-level account creation requires an authorization reference document recorded by a platform admin.
   - Until EV-06 is closed, the Ministry dashboard works only with demonstration or AfroLandTech-internal data (a flag in config), labelled as such.
   - District-level public statistics stay unpublished until EV-05 is closed.
10. **Vacancies and acting scope.** Unfilled assignments are flagged. Temporary acting scope is granted to the next level with an end date (Prompt 10 data).
11. **Phase 5 exit.** Public pages read only from the publication store. The governance workflow, suppression and grants pass. Write `docs/evidence/PHASE_5_EXIT.md`.

## 5. Required Claude Code agents
reporting-governance-specialist (lead), security-engineer (mandatory: suppression attacks, grants), multi-tenancy-specialist (aggregation service), livewire-frontend-engineer, chief-architect (Phase 5 sign-off), code-reviewer.

## 6. Required skills
reporting-suppression, data-privacy, tenancy-isolation, auth-mfa-authorization, pest-testing.

## 7. Required external tools
Pest (property and attack tests), PDF and XLSX writers, Playwright.

## 8. Expected files and deliverables
`app/Modules/Governance/**` (central), `app/Modules/Aggregation/**`, `app/Support/Reporting/SuppressionService.php`, dashboards, the grant register UI, docs, `docs/privacy/governance-statistics.md`, and `docs/evidence/PHASE_5_EXIT.md`.

## 9. Database changes
Central: `indicators`, `report_definitions`, `report_definition_versions`, `reporting_calendar`, `aggregation_runs`, `reporting_snapshots`, `report_submissions`, `report_versions`, `report_transitions`, `report_comments`, `report_attachments`, `consolidated_reports`, `consolidation_links`, `record_access_grants`, `record_access_log`, `statistics_publications`, `ministry_authorizations`.

## 10. Security requirements
- Suppression on every path.
- Grants expire, are revoked automatically and are audited.
- Governance can't reach platform routes (Prompt 07) or edit figures.
- Exports are audited.
- Ministry production accounts are gated.

## 11. Tenant isolation requirements
- Aggregation reads only the defined indicators per tenant and writes snapshots only.
- Tests prove that no governance request opens a tenant DB connection (connection spy). The only exception is the grant read path, which is single-scope and audited.

## 12. Automated tests
- Suppression property and attack tests: for random tables, no suppressed value is recoverable by subtraction across row and column totals, by two filter queries, or by export vs dashboard comparison.
- The arch test that every output path uses the service.
- Workflow transitions and no figure edits.
- Versioning of definitions and submissions.
- Consolidation links.
- Grant creation fails without an expiry; auto revoke; school-visible audit.
- Ministry account requires an authorization reference.
- Completeness labels.
- Scope tests per level.
- No live tenant queries from governance.

## 13. Manual verification
Run a termly return from demo1 → DEO returns it → resubmit → DEO approves and consolidates → County approves → Ministry (demo data) publishes a statistic. Check the suppression of a small group on the public page.

## 14. Acceptance criteria
- AC1: Hierarchy, workflow and consolidation per §8.6.
- AC2: Aggregation snapshots only; no live school queries (§17.3).
- AC3: D-59 suppression on every output path, with attack tests passing.
- AC4: D-58 grants with mandatory expiry and auto revocation, audited and visible to the school.
- AC5: D-69 and D-70 behaviour (no invented forms; Ministry gated).
- AC6: **Phase 5 exit** signed off.

## 15. Dependencies on previous prompts
10, 19, 22, 33 Passed (and the indicator sources already built).

## 16. Conditions before proceeding
None. EV-05 and EV-06 are open with safe interim behaviour.

## 17. Documentation updates
Module docs, privacy note, DEO, County and Principal reporting guides, CHANGELOG, and the register (tag `phase-5`).

## 18. Final report requirements
Protocol section D, plus suppression attack test evidence and the Phase 5 verdict.
