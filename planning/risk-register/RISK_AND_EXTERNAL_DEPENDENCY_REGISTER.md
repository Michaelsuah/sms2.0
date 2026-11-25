# Risk and External Dependency Register

## A. External prerequisites that an AI system must not invent (§26.2, §33.4, §33.7)
Claude Code must never invent any value in this table: no prices, agreements, legal answers, approvals or measurements. Each capability ships in its **safe interim behaviour** and is guarded by a feature flag or a configuration gate until AfroLandTech records the external input. The input is recorded in `docs/decisions/external-inputs/` and needs AfroLandTech approval.

| ID | Item to obtain | Responsible party | Blocks (production only) | Safe interim behaviour (build it this way) | Gate implemented in prompt |
|---|---|---|---|---|---|
| EV-01 | Liberian legal retention periods for academic, financial and minors' data | AfroLandTech legal counsel | Permanent deletion of Category 2 / academic records | Category 2 never deleted; exports offered | 13 |
| EV-02 | Legality of document financial holds (D-40) | Legal counsel; education authority | Production activation of holds | Holds built; platform availability flag OFF | 27 |
| EV-03 | Consent and legal rules for recording minors (D-55) | Legal counsel | Production recording | Recording disabled in production | 32 |
| EV-04 | Age of majority and valid consent for transfers | Legal counsel | None (configurable) | Configured value + documented source | 28 |
| EV-05 | Official county and district lists vs AfroLandTech registries | Management + education authority | Public district-level statistics | Registries labelled "AfroLandTech-maintained" | 10, 34 |
| EV-06 | Written authorization of Ministry-level users (D-70) | Management / education authority | Production Ministry accounts | Demonstration data only; account creation requires an authorization reference | 34 |
| EV-07 | Existence of national learner identifiers | Management | None | Manual recording only | 16 |
| EV-08 | Statutory payroll requirements | AfroLandTech + qualified adviser | Labelling deductions as "statutory" | School-configured deductions only; wording blocked | 25 |
| EV-09 | Mobile Money provider agreements (D-33): fees, settlement, API, terms | Management | Automated mobile money | Manual verification channel | 26, 40 |
| EV-10 | Orange SMS agreement (D-30): undelivered charging, sender IDs | Management | Automatic post-acceptance refunds; production sender ID | Manual goodwill adjustments; fake/sandbox adapter | 18, 40 |
| EV-11 | Subscription price (D-34) and SMS top-up price list (D-32) | Management | Billing pilot schools; priced top-ups | No billing until a rate is entered; manual top-ups | 26, 18 |
| EV-12 | Map dataset completeness and licence; style, font and sprite licences | Technical lead | Public map | Internal map and list view only | 14, 33 |
| EV-13 | Authoritative Liberia boundary data | Technical lead | Boundary validation claims | Format/range checks + human verification | 14 |
| EV-14 | Jitsi Meet pilot results (D-53/D-54) | Technical lead; management budget for the separate server | Phase 4B production | Lightweight learning only | 32 |
| EV-15 | Measured KVM 4 capacity | Technical lead | Large onboarding batches | Capacity review before every batch | 39, 44 |
| EV-16 | Raw export contract terms (D-47) | Management | Raw exports | Structured exports only | 13 |
| EV-17 | Accounting retention for subscription records | AfroLandTech accountant | Deleting subscription history | Never deleted | 26 |
| EV-18 | Retention end date for verification index after offboarding (D-26) | Legal counsel | Purging index rows | Retained indefinitely | 27 |
| EV-19 | Legal duty to inform parents of deletion (D-24) | Legal counsel | None | AfroLandTech notifies the school; template provided | 13 |
| EV-20 | Production credentials, domains, DNS, TLS, VPS access, off-server backup provider | AfroLandTech management | Prompt 43 | Local/staging only | 11, 43 |
| EV-21 | Explicit written authorization to deploy to production | AfroLandTech management | Prompt 43 | Hooks block deployment commands | 02, 43 |
| EV-22 | Pilot school selection, agreements and staff availability for usability tests | Management | Prompt 44 | — | 44 |

## B. Product and technical risks (§25, §25.1, plus implementation risks)
| # | Risk | Impact | Mitigation in this programme |
|---|---|---|---|
| R-01 | Missed tenant scoping leaks data across schools | High | Prompt 05 isolation suite in CI from day one; `tenancy-isolation` skill; `/tenant-isolation-test`; arch tests forbid un-based models; code review gate |
| R-02 | Education roles reach platform administration | High | Separate route groups, guards and policies (Prompt 07); negative route tests for every governance role |
| R-03 | Governance re-identification through small counts | High | One shared suppression layer (Prompt 34) with property tests, including subtraction and filter attacks |
| R-04 | Subscription fraud or double allocation | High | Idempotency store, deterministic allocation, maker-checker, reconciliation (Prompt 26) |
| R-05 | Wrong learner merges | High | Never auto-merge; maker-checker merges with unmerge (Prompt 16) |
| R-06 | Live media degrades the main app | High | Separate server only (D-54); hooks deny media containers in production compose (Prompt 32) |
| R-07 | Scope growth delays first school | High | Strict phase gates; extended modules only on demand (Prompts 35–36 can run after pilot) |
| R-08 | KVM 4 resources hit early | Medium | Monitoring and separation triggers (Prompt 39); resolver supports moving DBs (TEN-10) |
| R-09 | Learning files fill the disk | Medium | Quotas, 80/95% warnings, object-storage trigger (Prompts 31, 39) |
| R-10 | Offline sync conflicts or lost registrations | Medium | Idempotency keys, server-wins for grades, review queue for attendance, encrypted local storage (Prompt 30) |
| R-11 | Map licence or attribution error | Medium | EV-12 gate; attribution test (Prompt 14) |
| R-12 | Platform statistics mistaken for national statistics | Medium | Completeness and coverage labels on every figure (Prompt 34) |
| R-13 | Claude Code invents placeholder implementations and reports them complete | High | Governance rule 00; `/verify-requirements` and `/trace`; evidence folder required; code-reviewer agent checks for TODO stubs; final acceptance re-verifies |
| R-14 | Formula engine allows code execution | High | Whitelisted parser (IR-02); fuzz tests (Prompt 20) |
| R-15 | Secrets committed | High | Gitleaks pre-commit and CI; hook scans written content; `.env` read-deny |
| R-16 | Laravel / Livewire / PHP version drift during a long programme | Medium | Prompt 00 pins versions; Prompt 38 handles the update cadence; upgrades via a dedicated branch with the full suite |
| R-17 | Small team operating many servers | Medium | Only the media server is separated initially; runbooks in Prompt 46 |
| R-18 | Exchange rate errors | Medium | Immutable dated rates; stored rate on each transaction (Prompt 23) |
