# Coverage Matrix

Architecture section → requirement/module → assigned prompt → responsible agent → tools → acceptance test → status.
Status values: `Planned` (prompt written, not executed). Claude Code updates the status column in `IMPLEMENTATION_PROMPT_EXECUTION_REGISTER.md` and `planning/requirements-analysis/traceability/` as prompts execute.

| Architecture § | Requirement / module | Prompt | Responsible agent | Required tools | Acceptance test | Status |
|---|---|---|---|---|---|---|
| 9.1, 9.2 | TEN-01: Multi-Tenant DB & Resolver — Database-per-school: one central platform DB plus one dedicated MySQL DB per school; no sharding, shard keys o… | 05 | multi-tenancy-specialist | MySQL, Redis, Pest | Two tenant DBs created; schema split verified | Planned |
| 9.3 | TEN-02: Tenant & School Management — Tenant registry (tenant_id, connection/assignment info, status, subscription info, timestamps); credentials ne… | 05 | multi-tenancy-specialist | MySQL, Redis, Pest | Registry CRUD; credential redaction test | Planned |
| 9.3, 9.4 | TEN-03: Multi-Tenant DB & Resolver — Tenant Database Resolver resolves every authenticated/requested tenant to its DB per request | 05 | multi-tenancy-specialist | MySQL, Redis, Pest | Cross-tenant request tests (A cannot reach B) | Planned |
| 9.4 | TEN-04: Tenant & School Management — Automated tenant DB provisioning: create DB, run tenant migrations, register in registry | 05 | multi-tenancy-specialist | MySQL, Redis, Pest | Provision test school end-to-end | Planned |
| 9.4 | TEN-05: Multi-Tenant DB & Resolver — Tenant-aware queues: every job carries tenant context and runs against the correct school DB | 05 | multi-tenancy-specialist | MySQL, Redis, Pest | Queue isolation tests | Planned |
| 9.4, 9.9 | TEN-06: Multi-Tenant DB & Resolver — Application-level enforcement that a request can never read/write another school's DB; tenant-scoped cache, fi… | 05 | multi-tenancy-specialist | MySQL, Redis, Pest | Isolation suite: requests, queues, files, exports, map endpoints | Planned |
| 9.5 | TEN-07: Dev environment — Local multi-database dev environment: central DB + >=3 tenant DBs | 00, 05 | devops-container-engineer | Docker Compose, PHP, Composer, Node/Vite, Git, Pest, Pint | docker compose brings up central + 3 tenants | Planned |
| 9.4 note | TEN-08: Dev environment — phpMyAdmin is optional admin tooling only; application never depends on it | 00 | devops-container-engineer | Docker Compose, PHP, Composer, Node/Vite, Git, Pest, Pint | Config review | Planned |
| 9.9 | TEN-09: Tenant & School Management — Onboarding produces: registry record, new DB, default academic structure config, default roles, plan features,… | 12 | laravel-backend-engineer | Laravel, Livewire, Pest | Provisioning output checklist test | Planned |
| 9.7, 19.2.5 | TEN-10: Multi-Tenant DB & Resolver — Moving a school DB to another server is registry/config change only (no tenant-specific code path) | 05, 39 | multi-tenancy-specialist | MySQL, Redis, Pest | Resolver test with alternate host | Planned |
| 9.10.1, 9.10.7 | OFF-01: Tenant & School Management — Tenant lifecycle states Active, Cancellation Requested, Suspended, Archived, Pending Deletion, Deleted with re… | 13 | multi-tenancy-specialist | Scheduler, queues, encryption tooling, Pest | State-machine tests | Planned |
| 9.10.2 (D-20) | OFF-02: Tenant lifecycle scheduler — Defaults 30-day grace + 90-day retention; final warning at day 106 inside retention; earliest deletion day 120… | 13 | multi-tenancy-specialist | Scheduler, queues, encryption tooling, Pest | Date arithmetic tests: deletion=cancelled+120, warning=day 106 | Planned |
| 9.10.3, D-23 | OFF-03: Tenant lifecycle — Reactivation during grace/retention; after warning until scheduled timestamp with platform approval and settle… | 13 | multi-tenancy-specialist | Scheduler, queues, encryption tooling, Pest | Reactivation tests clear deletion date | Planned |
| 9.10.4 | OFF-04: Tenant lifecycle — Data classification Category 1 deletable / 2 retained / 3 backups before any deletion | 13 | multi-tenancy-specialist | Scheduler, queues, encryption tooling, Pest | Classification coverage test | Planned |
| 9.10.5 | OFF-05: Tenant lifecycle; Tenant DB Export — Structured exports offered at cancellation, grace and warning; pre-deletion backup via tenant export pipeline | 13 | multi-tenancy-specialist | Scheduler, queues, encryption tooling, Pest | Export offered at 3 points; backup reference recorded | Planned |
| 9.10.8, 9.10.9, D-21 | OFF-06: Tenant lifecycle — Permanent deletion only after two-person approval (Super Admin + 'approve tenant deletion'); requester not an … | 13 | multi-tenancy-specialist | Scheduler, queues, encryption tooling, Pest | Approval tests incl. requester-as-approver rejection | Planned |
| 9.10.6, D-22, 15.6 | OFF-07: Tenant lifecycle; Publication store — At Cancelled: school website offline + holding page, directory listing Inactive in same transaction; restore o… | 13, 33 | multi-tenancy-specialist | Scheduler, queues, encryption tooling, Pest | Same-transaction test; reactivation restore test | Planned |
| 9.10.6, D-24, D-25, D-27 | OFF-08: Tenant lifecycle — Stage notifications to school admins/Principal + parent notice template; per-tenant retention only by written … | 13, 28 | multi-tenancy-specialist | Scheduler, queues, encryption tooling, Pest | Notification + code-issuance-blocked tests | Planned |
| 9.11.1 | ACS-01: Academic Year & Session — School-configurable academic structure per academic year: labels, depth, counts (Semester/Period/Term/Quarter/… | 15 | academic-rules-specialist | Laravel, Livewire, Pest | Structures of School A/B/term-based modelled | Planned |
| 9.11.2 | ACS-02: Academic Year & Session — Final examinations modelled separately from academic periods | 15 | academic-rules-specialist | Laravel, Livewire, Pest | Schema test: exam not a period | Planned |
| 9.11.3 | ACS-03: Academic Year & Session — Structure versioned per academic year; changing one year never alters another | 15 | academic-rules-specialist | Laravel, Livewire, Pest | Versioning tests | Planned |
| 9.11.4 | ACS-04: Academic Year & Session — Structure locked once meaningful records exist | 15 | academic-rules-specialist | Laravel, Livewire, Pest | Lock triggers on first grade/attendance/exam | Planned |
| 9.11.5, D-60 | ACS-05: Academic Year & Session — Controlled correction workflow for locked structures (request, authorization by second person, change, audit o… | 15 | academic-rules-specialist | Laravel, Livewire, Pest | Correction workflow tests | Planned |
| 9.11.6-9.11.7 | ACS-06: All academic modules — All modules reference configured structure; concepts (year, structure, period, exam, submission, rules, semest… | 15, 20 | academic-rules-specialist | Laravel, Livewire, Pest | Architecture test: no fixed period identifiers | Planned |
| 10.3.2 | ACS-07: Academic Levels & Curriculum — Academic levels (ECE, KG, Primary, JSS, SSS, Alternative, TVET) with own structure, subjects, curriculum versi… | 15 | academic-rules-specialist | Laravel, Livewire, Pest | Level configuration tests; curriculum version applies to future years only | Planned |
| 8.5 | GEO-01: Global Registries & Codes — County (2-digit), district (5-digit), school (8-digit) codes as strings, auto-generated per-parent sequences i… | 10 | database-architect | MySQL locking, Pest | Concurrency test for code generation; prefix validation | Planned |
| 8.5, D-52 | GEO-02: Global Registries & Codes — Hard limit 99 districts per county; warning near limit; 100th district refused | 10 | database-architect | MySQL locking, Pest | 100th district refused test | Planned |
| 8.5, D-39 | GEO-03: Global Registries & Codes — Redistricting: permanent code; current administrative district as dated assignment with history; reports use a… | 10 | database-architect | MySQL locking, Pest | Reassignment history tests | Planned |
| 8.5 | GEO-04: School Onboarding Profile — Onboarding profile: county, district, name, code, category, levels, location, estimated enrolment, Principal c… | 12 | laravel-backend-engineer | Laravel, Livewire, Pest | Profile validation tests | Planned |
| 8.5 | GEO-05: Platform reporting — Platform search/filter/report schools by county, district, category, level, tenant & subscription status; aggr… | 12, 37 | laravel-backend-engineer | Laravel, Livewire, Pest | Filter tests | Planned |
| 8.5, 8.8.5 | GEO-06: Global Registries — Country reference on counties for future countries | 10 | database-architect | MySQL locking, Pest | Schema test | Planned |
| 8.6.4 | GOV-01: Governance Assignments — Governance assignment records (Principal/DEO/County Officer/Ministry) with effective dates, assigning user, re… | 10 | database-architect | MySQL locking, Pest | Assignment/reassignment tests | Planned |
| 8.7.1 | FEA-01: Feature Management — Feature catalog (module/submodule/capability; release status; dependencies; deactivatable flag; permissions; j… | 08 | laravel-backend-engineer | Laravel, Redis cache, Pest | Catalog seeding tests | Planned |
| 8.7.2 | FEA-02: Feature Management — Activate/deactivate per school, selected schools or plan; overrides with reason/end date; scheduled activation… | 08 | laravel-backend-engineer | Laravel, Redis cache, Pest | Dependency-block tests; schedule tests | Planned |
| 8.7.3 | FEA-03: Authorization — Runtime evaluation on server: released + entitled + state + permission + scope; cached per tenant, invalidated… | 08 | laravel-backend-engineer | Laravel, Redis cache, Pest | Feature-state tests: inactive/read-only blocks writes | Planned |
| 8.7.4, D-66 | FEA-04: Feature Management — States Active/Scheduled/Read-only/Inactive; impact preview; pending item handling; notify school; never delete… | 08 | laravel-backend-engineer | Laravel, Redis cache, Pest | Deactivation never deletes; jobs stop | Planned |
| 8.7, D-49 | FEA-05: Feature Management — Base school record set always active for active tenants; read-only only via suspension/offboarding | 08 | laravel-backend-engineer | Laravel, Redis cache, Pest | Cannot deactivate base set | Planned |
| 8.7.4, 29.A.6 | FEA-06: Foundations — Foundations (auth, authz, isolation, audit, integrity, security, backup) are not catalog modules and cannot be… | 08 | laravel-backend-engineer | Laravel, Redis cache, Pest | Catalog excludes foundations | Planned |
| 8.2, 8.4 | PLT-01: Platform Admin — Platform Administration console: tenants, provisioning, plans, configuration, monitoring views, support access… | 12 | laravel-backend-engineer | Laravel, Livewire, Pest | Support-access audit test | Planned |
| 8.5, 15.7 | PLT-02: Tenant & School Management — Onboarding application approval gate; provisioning only after authorized approval; initializes Student ID sequ… | 12 | laravel-backend-engineer | Laravel, Livewire, Pest | Approval-gate test | Planned |
| 8.5 | PLT-03: School Onboarding Profile — School admin views own profile and submits change requests applied by AfroLandTech | 12 | laravel-backend-engineer | Laravel, Livewire, Pest | Change request workflow test | Planned |
| 8.8.2 | MAP-01: School Network Mapping — Location capture via device location, pin, manual entry; validation; statuses Pending/Verified/Rejected; captu… | 14 | laravel-backend-engineer | TileServer GL, MapLibre GL JS, Nginx, Trivy | Capture/verify/reject tests | Planned |
| 8.8.3, D-07, D-62 | MAP-02: School Network Mapping — Self-hosted tiles: OSM MBTiles, TileServer GL container (read-only mount, no DB/secrets/socket, private port, … | 14 | laravel-backend-engineer | TileServer GL, MapLibre GL JS, Nginx, Trivy | Container security scan; no DB reachability | Planned |
| 8.8.4 | MAP-03: School Network Mapping — Authorized GeoJSON endpoints [lon,lat] with scope, publication filters, field minimization, viewport/filter lo… | 14 | laravel-backend-engineer | TileServer GL, MapLibre GL JS, Nginx, Trivy | Scope tests per role; payload field tests | Planned |
| 8.8.4 | MAP-04: School Network Mapping — Map failure never blocks onboarding: 'map unavailable' + manual entry + list view | 14 | laravel-backend-engineer | TileServer GL, MapLibre GL JS, Nginx, Trivy | Tile service stopped test | Planned |
| 8.8.5 | MAP-05: School Network Mapping — Visible OSM attribution; licence verification documented (EV) | 14 | laravel-backend-engineer | TileServer GL, MapLibre GL JS, Nginx, Trivy | Attribution UI test | Planned |
| 18.3 | AUT-01: Authentication — Authentication with password policy, reset flow, login history, failed-login lockout and alerting | 06 | identity-access-specialist | Laravel Fortify (or equivalent), TOTP library, Pest | Auth feature tests; lockout tests | Planned |
| 16.2, 18.5, D-61 | AUT-02: Authentication — Mandatory server-enforced MFA (TOTP; SMS fallback) for platform staff, governance officers, school admins incl… | 06 | identity-access-specialist | Laravel Fortify (or equivalent), TOTP library, Pest | Login refused without verified factor per role | Planned |
| 18.3, 18.5 | AUT-03: Authentication — Session security: secure HTTP-only cookies, idle and absolute timeouts (shorter for privileged), re-auth for s… | 06 | identity-access-specialist | Laravel Fortify (or equivalent), TOTP library, Pest | Session timeout tests | Planned |
| 14.6.1 | AUT-04: Device Management — Device registration at sign-in: random installation ID; minimal data; opaque user reference | 06 | identity-access-specialist | Laravel Fortify (or equivalent), TOTP library, Pest | Data-minimization test | Planned |
| 8.1, 8.4.1, 16.3, D-03 | AUZ-01: Authorization — Four authorization domains (Platform, Governance, School, Public) with own permission catalogs, route groups, … | 07 | identity-access-specialist | Laravel policies/gates, Pest | Route-domain tests per role | Planned |
| 16, 16.1, 16.1.1, 16.2 | AUZ-02: Authorization — Platform permission catalog; school-configurable roles within it; least privilege (new roles empty); grant/rev… | 07 | identity-access-specialist | Laravel policies/gates, Pest | Permission matrix tests | Planned |
| 16.2, 10.3.1 | AUZ-03: Authorization — Assignment-scoped access: permission AND active assignment (class-subject, sponsor, assistant sponsor) | 07, 17 | identity-access-specialist | Laravel policies/gates, Pest | Both-conditions tests | Planned |
| 8.6.4, 16.4 | AUZ-04: Authorization — Geographic scope as mandatory server-side filter on every governance query, export, map, widget; export header… | 07 | identity-access-specialist | Laravel policies/gates, Pest | Scope leakage tests | Planned |
| 8.4, 16.1, 18.1 | AUZ-05: Authorization — Audited AfroLandTech support access to a school's data; visible to the school | 07 | identity-access-specialist | Laravel policies/gates, Pest | Support access audit test | Planned |
| 16.2 | AUZ-06: Authorization — Segregated permissions never implied by admin roles: payroll processing/config, signature/seal images, tenant … | 07 | identity-access-specialist | Laravel policies/gates, Pest | Negative permission tests | Planned |
| 18.1-18.2, 24 | AUD-01: Audit Log — Audit logging foundation (append-only) platform and school level, including sensitive reads | 04 | chief-architect | Laravel, MySQL, Pest arch tests | Append-only tests | Planned |
| 18.5 | SEC-01: Security — Encryption: TLS; encrypted backups; encryption at rest for DB volumes/backups and sensitive fields (identity d… | 04, 38 | chief-architect | Laravel, MySQL, Pest arch tests | Encrypted-cast tests | Planned |
| 18.5 | SEC-02: Security — Key management outside repo and backups; rotation schedule and on staff departure; named-role access | 38 | security-engineer | Gitleaks, Trivy, composer/npm audit | Gitleaks; key rotation runbook drill | Planned |
| 18.5, 18.6 | SEC-03: Security — Rate limiting & enumeration protection on all public endpoints, login, password reset; identical failure messa… | 38 | security-engineer | Gitleaks, Trivy, composer/npm audit | Rate-limit tests | Planned |
| 18.5 | SEC-04: Security — Security monitoring: failed logins, unusual exports, cross-tenant attempts, enumeration, privilege changes, ti… | 38, 39 | security-engineer | Gitleaks, Trivy, composer/npm audit | Alert trigger tests | Planned |
| 18.5 | SEC-05: Security — Written incident response plan with named lead and contact list | 38 | security-engineer | Gitleaks, Trivy, composer/npm audit | Tabletop exercise | Planned |
| 18.5 | SEC-06: Security — Maker-checker list (D-60): tenant deletion, manual export, identity merge, subscription refunds/manual verific… | 38 | security-engineer | Gitleaks, Trivy, composer/npm audit | Maker-checker test per operation | Planned |
| 18.5 | SEC-07: Security — Vulnerability & dependency management: update cadence, automated checks, OS updates, annual external review be… | 03, 38 | devops-container-engineer | GitHub Actions, Pest, Pint, Larastan, Gitleaks, Trivy, Playwright | Composer/npm audit, Trivy in CI | Planned |
| 18.4, 18.5 | SEC-08: API — API security: authenticated tenant-scoped APIs, CSRF, input validation, output encoding, no internal IDs/stack… | 04, 38 | chief-architect | Laravel, MySQL, Pest arch tests | API security tests | Planned |
| 30.3 | SEC-09: UI foundation — Friendly errors with reference number; details only in logs | 04, 09 | chief-architect | Laravel, MySQL, Pest arch tests | Error page test | Planned |
| 10.2, 10.2.1 | STU-01: Student Management; Admissions — Student, guardian, enrollment, admissions modules; configurable custom fields (core relational + tenant custom… | 16 | laravel-backend-engineer | MySQL locking, Pest | Custom-field tests | Planned |
| 10.2.2 A, D-08, D-52 | LID-01: Learner Identity Service — Central Learner Identity Service: ALT-YEAR-NNNNNNNN, one never-resetting network sequence in locked transactio… | 16 | laravel-backend-engineer | MySQL locking, Pest | Concurrency test; format tests | Planned |
| 10.2.2 C | LID-02: Learner Identity Service — Duplicate detection with matching fields only; masked minimal results; reuse only on positive verification; fl… | 16 | laravel-backend-engineer | MySQL locking, Pest | Never-auto-merge test | Planned |
| 10.2.2 B, D-52 | LID-03: Student Management — School Student ID CC-DD-SSSS-YY-NNNN derived from codes at issue time; per school+admission-year sequence, con… | 16 | laravel-backend-engineer | MySQL locking, Pest | Derivation tests (06001001→06-01-0001-YY-) | Planned |
| 10.2.2 D-G | LID-04: Learner Identity Service — Transfers keep Learner ID; external identifiers recorded manually; previous-school references; controlled corr… | 16 | laravel-backend-engineer | MySQL locking, Pest | Merge/unmerge tests | Planned |
| 10.2.3 | STU-02: Student Management — Student lifecycle statuses incl. withdrawal (read-only), re-entry rules, alumni; over-age never blocks enrollm… | 16 | laravel-backend-engineer | MySQL locking, Pest | Lifecycle tests | Planned |
| 10.3 | CLS-01: Academic Structure & Scheduling — Class (incl. graduating flag), Subject, Class-Subject (teacher), Timetable modules | 17 | laravel-backend-engineer | Laravel, Livewire, Pest | CRUD + timetable clash tests | Planned |
| 10.3.1 | CLS-02: Class Sponsor Assignment — Exactly one Class Sponsor per class per year; assistant sponsors with individually granted view/compile/print/… | 17 | laravel-backend-engineer | Laravel, Livewire, Pest | Sponsor permission matrix tests | Planned |
| 10.10 | HR-01: Human Resources (base) — Staff profile, employee number (pattern, server-generated), employment type incl. government-paid | 17 | laravel-backend-engineer | Laravel, Livewire, Pest | Employee number uniqueness | Planned |
| 10.5 | ATT-01: Attendance — Student daily/period attendance, staff attendance, attendance reports | 19 | laravel-backend-engineer | Laravel, Livewire, Pest | Attendance feature tests | Planned |
| 14.2, 14.5 | ATT-02: Attendance; PWA — Offline attendance with idempotency keys; conflicts flagged for authorized review (no last-write-wins) | 19, 30 | laravel-backend-engineer | Laravel, Livewire, Pest | Conflict flagging tests | Planned |
| 10.4.1-10.4.2 | ASM-01: Grade Submission; Examinations — Two record types: period grade entry and semester final exam entry; semester result never typed | 20 | academic-rules-specialist | Expression parser, Pest | Model tests | Planned |
| 10.4.3 | ASM-02: Grading Management — School-configurable semester and annual formulas (not presets); safe expression evaluation; school approval; l… | 20 | academic-rules-specialist | Expression parser, Pest | Formula examples School A/B; golden tests | Planned |
| 10.4.6 | ASM-03: Grade Workflow — Grade statuses Draft/Submitted/Reviewed/Finalized/Correction Requested/Authorized Correction; corrections reco… | 20 | academic-rules-specialist | Expression parser, Pest | Status machine tests | Planned |
| 10.4.11, D-50 | ASM-04: Assessment Components — Assessment Components (activatable) calculate the period grade via approved component formula; LMS marks only … | 20 | academic-rules-specialist | Expression parser, Pest | Component formula tests | Planned |
| 10.4.12, D-38 | ASM-05: Descriptive Assessment — Descriptive assessment per level: descriptor scales, domains, comments; descriptive report card template; prom… | 20 | academic-rules-specialist | Expression parser, Pest | Mixed numeric/descriptive school test | Planned |
| 10.4.4 | RES-01: Results & Grade Sheets — Exactly three grade sheets: Master (Year→Class→Subject), Periodic cumulative per student, Final Yearly per stu… | 21 | academic-rules-specialist | PDF renderer, Pest | Golden PDF/data tests per sheet | Planned |
| 10.3.1, 10.4.4 | RES-02: Results & Grade Sheets — Grade-sheet access: subject teacher own subjects; sponsor all; assistant as granted; admins by role; server-si… | 21 | academic-rules-specialist | PDF renderer, Pest | Access matrix tests | Planned |
| 10.4.5 | RES-03: Results — Ranking: system-calculated, finalized only, class scope default, configurable tie method, disable option | 21 | academic-rules-specialist | PDF renderer, Pest | Tie-handling tests | Planned |
| 10.4.9 | RES-04: Grade Change Alerts — Grade change records & alerts for non-draft changes; consolidated alerts; parent notification of finalized cha… | 21 | academic-rules-specialist | PDF renderer, Pest | No-duplicate notification tests; failure-isolation tests | Planned |
| 10.4.8 | PRO-01: Promotion Rules — Configurable promotion rules (pass marks, core/optional, required subjects, minimum passed, failure thresholds… | 22 | academic-rules-specialist | Pest | Illustrative rule set test; first-match ordering | Planned |
| 10.4.8 | PRO-02: Promotion — Vacation school: separate auditable result type linked to yearly result; never overwrites; re-evaluation | 22 | academic-rules-specialist | Pest | Vacation school tests | Planned |
| 10.4.13 | PRO-03: Promotion Engine — Simulation (writes nothing), bulk approval, overrides with reason, configurable approval steps, history across… | 22 | academic-rules-specialist | Pest | Simulation no-write test | Planned |
| 10.4.10 | GRD-01: Graduation Management — Graduation: graduating classes, requirements, eligibility list, overrides, approval, graduate status; K-II con… | 22 | academic-rules-specialist | Pest | Eligibility tests | Planned |
| 12.1-12.4 | NOT-01: Notification Engine — Central Notification Engine (template resolution, channel selection, per-channel queues, delivery tracking) fo… | 18 | integrations-notification-engineer | Redis queues, Mailpit, fake SMS adapter | Engine contract tests | Planned |
| 12.3, 12.4, D-28 | NOT-02: Notification Engine; SMS adapter — SMS capabilities (individual, bulk, class, grade, parent/teacher/staff/school-wide, emergency, scheduled, temp… | 18 | integrations-notification-engineer | Redis queues, Mailpit, fake SMS adapter | Fake adapter + contract tests | Planned |
| 12.5, D-29 | SMS-01: SMS Credit Allocation — Central append-only SMS credit ledger (plan, top-up, adjustment, consumption, refund, emergency use, emergency… | 18 | integrations-notification-engineer | Redis queues, Mailpit, fake SMS adapter | Ledger invariant tests | Planned |
| 12.5 | SMS-02: SMS Credit Allocation — Send-time atomic reservation: segments (160 GSM-7 / 70 Unicode) × recipients; refuse if insufficient; release/… | 18 | integrations-notification-engineer | Redis queues, Mailpit, fake SMS adapter | Parallel worker overspend test | Planned |
| 12.5, D-31 | SMS-03: SMS Credit Allocation — Emergency allowance 500 credits/school/term (central config); negative balance recovered from next allocation … | 18 | integrations-notification-engineer | Redis queues, Mailpit, fake SMS adapter | Recovery & carry-forward tests | Planned |
| 12.5, D-30, D-32 | SMS-04: SMS Credit Allocation — Refund policy: auto for pre-acceptance failures; post-acceptance per Orange agreement (EV; manual goodwill mea… | 18, 40 | integrations-notification-engineer | Redis queues, Mailpit, fake SMS adapter | Refund classification tests | Planned |
| 12.5 | SMS-05: SMS Credit Allocation — Platform and school credit views, low-balance & unusual-consumption alerts, reconciliation vs provider capacit… | 18, 37 | integrations-notification-engineer | Redis queues, Mailpit, fake SMS adapter | View scope tests | Planned |
| 12.6 | NOT-03: Notification Engine — Version 1.3 notification additions (governance, feature notices, subscription, online learning, transport, onb… | 18 | integrations-notification-engineer | Redis queues, Mailpit, fake SMS adapter | Per-event tests in owning prompts | Planned |
| 10.6, 10.6.7 | FIN-01: School Finance — Fee structures/items, student billing, installments, payments/partial, balances, receipts, statements, income,… | 23 | financial-integrity-specialist | Pest, bcmath/brick-money | Invoice/payment tests | Planned |
| 10.6.1 | FIN-02: Financial Categories — Financial categories with per-item treatments applied at invoicing; gross/adjustment/net lines; one per year; … | 23 | financial-integrity-specialist | Pest, bcmath/brick-money | Isolation test: no academic dependency | Planned |
| 10.6.2 | FIN-03: Currency & Exchange Rates — LRD/USD: operating currency, fee item currencies, accepted currencies, two dated non-editable rates, rounding;… | 04, 23 | chief-architect | Laravel, MySQL, Pest arch tests | Rate immutability and conversion tests | Planned |
| 10.6.3, D-40 | FIN-04: Document Financial Holds — Document financial holds: per document type, off by default, school compliance confirmation, never auto, never… | 27 | laravel-backend-engineer | PDF renderer, SHA-256, Pest | Gate tests; transfer-never-blocked test | Planned |
| 10.6.4, 11.10 | FIN-05: Budgeting & Procurement — Budgets (versions, states), budget vs actual, purchase requests→PO→GRN→bill→payment authorization, maker-check… | 24 | financial-integrity-specialist | Pest | Workflow tests | Planned |
| 10.6.5 | FIN-06: Fund Management — School funds (general/designated/restricted); restricted spending only for purpose; transfers out need reason … | 24 | financial-integrity-specialist | Pest | Restricted fund tests | Planned |
| 10.6.6, D-56 | FIN-07: Accounting Foundation — Practical accounting: cash/bank accounts per currency, cashbook, CSV bank reconciliation, receivables/payables… | 24 | financial-integrity-specialist | Pest | Balanced posting invariant test | Planned |
| 10.6.8, D-71 | FIN-08: Accounting Foundation — Manual 'AfroLandTech Platform Subscription Payment' expenditure line: dedicated category, no income option, ev… | 24 | financial-integrity-specialist | Pest | No-income-category test; duplicate test; no-ledger-write test | Planned |
| 10.10 | HR-02: Human Resources — HR expansion: employment history, contracts from templates, qualifications verification, workload, leave, inte… | 25 | laravel-backend-engineer | Pest, PDF renderer | Permission tests | Planned |
| 11.8 | PAY-01: Staff Payroll — Payroll: salary structures, allowances, school-configured deductions (no statutory rates), advances, run workf… | 25 | laravel-backend-engineer | Pest, PDF renderer | Gross-to-net tests; lock tests | Planned |
| 13.1, D-09 | SUB-01: Subscription Billing — Separate AfroLandTech subscription billing system in central ledger; never school revenue | 26 | financial-integrity-specialist | Pest, fake MoMo adapter | Architecture test: no school-account writes | Planned |
| 13.6, 13.12, D-67 | SUB-02: Subscription Billing — Billing-period snapshots of students Active on snapshot date; one charge per student linked to Learner ID/Scho… | 26 | financial-integrity-specialist | Pest, fake MoMo adapter | Snapshot immutability tests | Planned |
| 13.5, 13.6, D-34, D-35 | SUB-03: Subscription Billing — Rates/currency/frequency/eligibility configurable; no billing until rate entered; USD default, USD/LRD payment… | 26 | financial-integrity-specialist | Pest, fake MoMo adapter | No-rate-no-billing test | Planned |
| 13.7, D-68 | SUB-04: Allocation engine — Individual and bulk payments; selection order stored; allocation in selection order, full first, one partial, … | 26 | financial-integrity-specialist | Pest, fake MoMo adapter | Deterministic allocation property tests | Planned |
| 13.2, 13.3, 13.8, 13.10, 13.11, D-33 | SUB-05: Mobile Money Service — Payment statuses; manual verification (second approver above threshold); reconciliation, unmatched queue; refu… | 26 | financial-integrity-specialist | Pest, fake MoMo adapter | Maker-checker and verification tests | Planned |
| 13.4 | SUB-06: Mobile Money Service — Provider-agnostic MobileMoney adapter interface; adapters only after signed agreements (EV) | 26, 40 | financial-integrity-specialist | Pest, fake MoMo adapter | Contract tests with fake adapter | Planned |
| 13.9, 13.13 | SUB-07: Subscription sync — School-facing read-only synchronized copy and 'AfroLandTech Platform Subscription' area; parents see own child… | 26 | financial-integrity-specialist | Pest, fake MoMo adapter | Sync idempotency; parent scope tests | Planned |
| 13.5 | SUB-08: Subscription Control — Suspension for non-payment per school, never affecting others, never deleting records, blocking verification o… | 26 | financial-integrity-specialist | Pest, fake MoMo adapter | Suspension scope tests | Planned |
| 10.4.10 | DOC-01: Academic Documents — Document templates (versioned), signatories with effective dates (restricted images), numbering patterns (serv… | 27 | laravel-backend-engineer | PDF renderer, SHA-256, Pest | Numbering concurrency tests | Planned |
| 10.4.10 | DOC-02: Issued Document Registry — Issued Document Registry: stored PDF + SHA-256, verification code, statuses Issued/Superseded/Revoked/Expired;… | 27 | laravel-backend-engineer | PDF renderer, SHA-256, Pest | Checksum/immutability tests | Planned |
| 10.4.10 | DOC-03: Academic Documents — Expanded document set (report cards, transcript, recommendation, character letter, transfer, enrollment, atten… | 27 | laravel-backend-engineer | PDF renderer, SHA-256, Pest | Per-type generation tests | Planned |
| 15.4, 15.4.1, 15.8, D-51 | VER-01: Public Verification — Central verification index with hashes + minimal metadata only; school-site and central verification pages; mi… | 27 | laravel-backend-engineer | PDF renderer, SHA-256, Pest | Index content test | Planned |
| 15.4.2-15.4.3, D-43, D-44 | VER-02: Document Portal — Document portal for graduates/transferred: Access ID + PIN (hashed) + DOB (+ optional SMS OTP), validity/use l… | 27 | laravel-backend-engineer | PDF renderer, SHA-256, Pest | Brute-force/lockout tests | Planned |
| 10.9.1-10.9.4 | TRF-01: Student Transfer Management — Transfer out: request, clearance checklist, consent (minor/adult), packet snapshot, approval, certificate, cod… | 28 | multi-tenancy-specialist | Pest | Code expiry/reuse tests | Planned |
| 10.9.5 | TRF-02: Transfer Verification Service — Transfer Verification Service: code + DOB, hash lookup, consent check, reads only one packet, rate limit, lock… | 28 | multi-tenancy-specialist | Pest | Cross-tenant single-record tests | Planned |
| 10.9.6-10.9.8 | TRF-03: Student Transfer Management — Off-platform transfers (manual verification statuses), complete lifecycle 13 steps, provisional admission, tra… | 28 | multi-tenancy-specialist | Pest | Lifecycle tests | Planned |
| 15.9, D-57 | TRF-04: Public Services — Public transfer status: reference + DOB (or code); status only | 28 | multi-tenancy-specialist | Pest | Enumeration tests | Planned |
| 10.7 | COM-01: Communication — Notice board, internal chat, email, notifications inbox | 29 | livewire-frontend-engineer | Pest, Playwright | Feature tests | Planned |
| 10.7.1 | COM-02: Internal Memos — Internal memos: reference pattern, To/CC, classification, attachments, approval, immutable issue, forward, wit… | 29 | livewire-frontend-engineer | Pest, Playwright | Memo lifecycle tests | Planned |
| 10.8 | POR-01: Portals — Teacher, Student, Parent portals; homework register; parents own child only; holds status; subscription status… | 29 | livewire-frontend-engineer | Pest, Playwright | Portal scope tests | Planned |
| 14.1 | PWA-01: PWA platform — PWA: installable, service worker, app shell, offline fallback, caching, secure local storage, network detectio… | 30 | pwa-offline-specialist | Workbox or hand-written SW, IndexedDB + WebCrypto, Playwright | Lighthouse/PWA tests | Planned |
| 14.3, 14.3.1, 14.3.2, 14.3.3, 14.3.4 | PWA-02: Offline grade entry — Offline grade entry reference pattern: prior sync; local drafts; sync through normal API; idempotency; server … | 30 | pwa-offline-specialist | Workbox or hand-written SW, IndexedDB + WebCrypto, Playwright | Conflict/idempotency tests | Planned |
| 14.4, 14.4.1, 14.4.2, 14.4.3, 14.4.4 | PWA-03: Offline registration — Offline student registration: permission + registered device, encrypted local data, provisional refs, server d… | 30 | pwa-offline-specialist | Workbox or hand-written SW, IndexedDB + WebCrypto, Playwright | Duplicate-hold and revoke tests | Planned |
| 14.2, 14.7 | PWA-04: PWA platform — Offline scope limited to listed functions (transport marks, cached materials, drafts, dashboards cached, locat… | 30, 31, 35 | pwa-offline-specialist | Workbox or hand-written SW, IndexedDB + WebCrypto, Playwright | Online-only enforcement tests | Planned |
| 14.6, 14.6.2, 14.6.3, D-41, D-42 | DEV-01: Device Management — Device console: statistics, block/revoke with reason, clear-data instruction, notifications, 12-month retentio… | 30 | pwa-offline-specialist | Workbox or hand-written SW, IndexedDB + WebCrypto, Playwright | Block/revoke tests; anonymization job test | Planned |
| 10.11.1, 10.11.3-10.11.6, 18.7 | OLL-01: Online Learning — Lightweight learning: lessons/topics, materials, recorded lessons, assignments/submissions (idempotent), quizz… | 31 | laravel-backend-engineer | ClamAV, signed URLs, Pest | Feature tests; no per-heartbeat writes | Planned |
| 10.11.4, D-63 | OLL-02: Online Learning; File storage — File rules: formats, validation, malware scan/quarantine, file storage not MySQL, signed short-lived URLs, quo… | 31 | laravel-backend-engineer | ClamAV, signed URLs, Pest | Upload validation & URL expiry tests | Planned |
| 10.11.13 | OLL-03: Feature Management — Online Learning and Live Classroom separate catalog entries; Live depends on Online Learning; deactivation pre… | 31 | laravel-backend-engineer | ClamAV, signed URLs, Pest | Dependency test | Planned |
| 10.11.7-10.11.9, D-53, D-54 | LIV-01: Live Virtual Classroom — Jitsi Meet on separate server behind LiveMediaProvider (create room, issue token, end room, webhooks); Laravel… | 32 | integrations-notification-engineer | Jitsi Meet (separate server), JWT, k6 | Token/authorization tests; webhook attendance tests | Planned |
| 10.11.12, D-55 | LIV-02: Live Virtual Classroom — Recording policy: off by default, never public, consent policy; production recording blocked until legal clari… | 32 | integrations-notification-engineer | Jitsi Meet (separate server), JWT, k6 | Recording-disabled-in-production test | Planned |
| 15.1-15.3 | PUB-01: School Public Website — School website builder: pages enable/rename/reorder, content, images/docs, menus, homepage sections, quick lin… | 33 | livewire-frontend-engineer | Lighthouse, Playwright | Page config tests | Planned |
| 15.5 | PUB-02: Central Public Website — Central public education website: directory, profiles, listings, onboarding info, announcements, news, calenda… | 33 | livewire-frontend-engineer | Lighthouse, Playwright | Lighthouse low-bandwidth test | Planned |
| 15.6, 15.10 | PUB-03: Public Directory & Map — Directory & profiles: school selects fields, AfroLandTech moderates; publication store; public map with approv… | 33 | livewire-frontend-engineer | Lighthouse, Playwright | Publication-store-only read test | Planned |
| 15.7 | PUB-04: Public Onboarding — Public onboarding applications: reference + status code, statuses, rate-limited, bot protection, never creates… | 33 | livewire-frontend-engineer | Lighthouse, Playwright | Rate-limit and no-tenant tests | Planned |
| 8.6.2 | RPT-01: Governance Reporting — Versioned report definitions (indicators, calculation rule, source, period, due date, computed vs entered fiel… | 34 | reporting-governance-specialist | Pest, PDF/XLSX export | Definition versioning test | Planned |
| 8.6.3 | RPT-02: Governance Reporting — Report workflow statuses Draft→Closed; versions; reviewers never edit figures; consolidation from approved rep… | 34 | reporting-governance-specialist | Pest, PDF/XLSX export | Workflow tests | Planned |
| 17.3, D-59 | RPT-03: Aggregation & Suppression — Tenant-scoped aggregation jobs → central snapshots (counts/rates, no identifiers); single shared suppression s… | 34 | reporting-governance-specialist | Pest, PDF/XLSX export | Suppression property tests incl. subtraction/filter attacks | Planned |
| 8.6.6, D-58 | RPT-04: Governance privacy — Named-record grant register: grantor, recipient, purpose, scope, start, mandatory expiry; auto revocation job;… | 34 | reporting-governance-specialist | Pest, PDF/XLSX export | Expiry auto-revoke test | Planned |
| 8.6.1, D-70 | RPT-05: Governance — Ministry-level accounts only with written authorization reference; demonstration data until then (EV) | 34 | reporting-governance-specialist | Pest, PDF/XLSX export | Account creation requires reference | Planned |
| 17.1-17.2, 17.4 | RPT-06: Governance dashboards — Multi-level dashboards (school, district, county, national) with completeness labels; PDF/XLSX exports carryin… | 34 | reporting-governance-specialist | Pest, PDF/XLSX export | Export header tests | Planned |
| 17 | RPT-07: Reporting service — Report catalogue per module (school reports table) and platform reports (schools by county, SMS, PWA adoption,… | 37 | reporting-governance-specialist | PDF/XLSX exporters, Pest | Report coverage checklist | Planned |
| 8.8.1, 11.13 | RPT-08: Governance; Inspection — Governance maps within scope; inspection & supervision module | 34, 36 | reporting-governance-specialist | Pest, PDF/XLSX export | Scope tests | Planned |
| 11.1 | EXT-01: Library — Library management | 35 | laravel-backend-engineer | Pest, PDF renderer | Feature tests | Planned |
| 11.2 | EXT-02: Hostel — Hostel management | 35 | laravel-backend-engineer | Pest, PDF renderer | Feature tests | Planned |
| 11.3 | EXT-03: Transportation — Transportation: vehicles, drivers, routes/stops, assignments with capacity, trips & offline boarding marks, fe… | 35 | laravel-backend-engineer | Pest, PDF renderer | Capacity & offline conflict tests | Planned |
| 11.4, 11.10 | EXT-04: Inventory; Procurement — Inventory and Procurement module activation | 35 | laravel-backend-engineer | Pest, PDF renderer | Feature tests | Planned |
| 11.7 | EXT-05: Student ID Cards — Student ID cards: designer bound to fields, CR80 PDF front/back, printer profiles & offsets, issuance log; QR … | 35 | laravel-backend-engineer | Pest, PDF renderer | PDF dimension tests | Planned |
| 11.5, 11.6, 11.12 | EXT-06: Sensitive care modules — Discipline, Clinic/Health (strictest audit), Student Welfare & Safeguarding (named designated roles; never in … | 36 | laravel-backend-engineer | Pest | Sensitive read audit tests | Planned |
| 11.9–11.17, 11.9, 11.11, 11.13-11.17 | EXT-07: Extended operations — Infrastructure & facilities, School Feeding, Inspection & Supervision, Grants, Alumni (consent), Extracurricul… | 36 | laravel-backend-engineer | Pest | Feature tests | Planned |
| 19.1, D-45, D-46, D-47 | EXP-01: Tenant Database Export — Tenant DB export pipeline: one school per export, optional files, queued, encrypted, checksummed, single-use s… | 11, 13 | infrastructure-dr-engineer | mysqldump/mysqlbinlog, restic or equivalent, monitoring stack | Single-tenant scope test; approval test | Planned |
| 19, 19.3, D-36 | BAK-01: Backup & Recovery — Nightly full logical backup per DB; binlogs off-server every 15 min; encrypted before leaving VPS; separate pr… | 11, 39 | infrastructure-dr-engineer | mysqldump/mysqlbinlog, restic or equivalent, monitoring stack | Restore within RTO test | Planned |
| 19.3 | BAK-02: Backup & Recovery — Restore testing: monthly random school restore; quarterly full drill; recorded results; single-school restore … | 11, 39 | infrastructure-dr-engineer | mysqldump/mysqlbinlog, restic or equivalent, monitoring stack | Restore drills | Planned |
| 9.6, 19.2.1-19.2.2 | INF-01: Infrastructure — KVM 4 workload placement: Nginx/TLS, PHP-FPM, MySQL (central+schools), Redis, Supervisor queues (notifications… | 11, 43 | infrastructure-dr-engineer | mysqldump/mysqlbinlog, restic or equivalent, monitoring stack | Provisioning verification checklist | Planned |
| 19.2.3-19.2.5 | INF-02: Infrastructure — Storage allocation plan, disk alerts 70/85%, monitoring signals, separation triggers documented and alerting | 39 | infrastructure-dr-engineer | k6, monitoring stack, backup tooling | Alert tests | Planned |
| 19.4, D-37 | INF-03: Operations — 99.5% monthly internal availability target; maintenance outside school hours | 39, 43 | infrastructure-dr-engineer | k6, monitoring stack, backup tooling | Uptime monitoring report | Planned |
| 23, 24.1 | INF-04: Performance — Performance targets benchmarked (page <3s, server <1s on 3G for common tasks); heavy work queued; capacity rev… | 39, 41 | infrastructure-dr-engineer | k6, monitoring stack, backup tooling | k6 load tests | Planned |
| 27 Phase 0, 9.2.1 | FS-01: File storage — Storage abstraction for files (local disk → object storage) with tenant-scoped paths; no binary files in MySQL | 04 | chief-architect | Laravel, MySQL, Pest arch tests | Storage isolation tests | Planned |
| 27 Phase 0, 15.10 | PUB-05: Publication store — Publication store skeleton: public pages read only approved records | 04, 33 | chief-architect | Laravel, MySQL, Pest arch tests | Read-only path test | Planned |
| 30.1, D-06, D-64 | UI-01: UI foundation — Blade + Livewire + Tailwind + bundled Alpine; Vite; SweetAlert2; Toastr; Lucide; MapLibre maps only; no Bootst… | 00, 09 | devops-container-engineer | Docker Compose, PHP, Composer, Node/Vite, Git, Pest, Pint | Dependency audit check in CI | Planned |
| 30.1-30.2 | UI-02: UI foundation — AfroLandTech component library (navigation, cards, tables w/ search/sort/filter/bulk/responsive cards, forms, … | 09 | ux-accessibility-designer | Tailwind, Livewire, Alpine, Vite, Lucide, SweetAlert2, Toastr, axe-core | Component tests | Planned |
| 30.3-30.5, 24.1 | UI-03: UI foundation — Beginner-first design, guided setup checklist, plain validation, confirmations for irreversible actions after … | 09, 41 | ux-accessibility-designer | Tailwind, Livewire, Alpine, Vite, Lucide, SweetAlert2, Toastr, axe-core | axe-core + Playwright mobile viewport | Planned |
| 20, 21, 21.1 | INT-01: Integrations — Integration boundaries: SMS gateway, mobile money, bank CSV import, web push, SMTP, tiles, live media, malware… | 40 | integrations-notification-engineer | Provider sandboxes (only with agreements), ClamAV, web push | Contract tests per adapter | Planned |
| 33.6 | OPS-01: Acceptance — Must-pass list before first school (isolation, domains, feature states, concurrency, duplicates, restore, MFA,… | 41, 44 | qa-automation-engineer | Pest, Playwright, axe-core, k6 | All listed tests | Planned |
| 27 Ongoing, 18.5, 22, 22.1, 25, 25.1 | OPS-02: Operations — Continuous: security hardening, audit, monitoring, backup/restore tests, capacity reviews, dependency updates,… | 03, 39, 46 | devops-container-engineer | GitHub Actions, Pest, Pint, Larastan, Gitleaks, Trivy, Playwright | Recurring checks | Planned |
| 7.2, 28, 33.4, 33.5, 26.2 | OPS-03: Governance of scope — Deferred items stay disabled/absent: full GL, GPS, second SMS provider (until trigger), automated MoMo APIs (u… | 45, 47 | chief-architect | As required | Feature catalog shows gated state | Planned |
| 27 Phase 7, D-28 | P7-01: Phase 7 — Phase 7 by demand: advanced analytics, predictive (justified), progression analysis, advanced learning, second… | 45 | chief-architect | As required | Per feature | Planned |
| 9.3 (IMPL-REC) | IR-01: Multi-Tenant DB — Per-tenant MySQL user with privileges limited to its own schema; central app user cannot read tenant schemas e… | 05 | multi-tenancy-specialist | MySQL, Redis, Pest | Privilege test | Planned |
| 10.4.3 (IMPL-REC) | IR-02: Grading — Formula engine uses a whitelisted expression parser (no eval) with variables bound to configured periods/exams | 20 | academic-rules-specialist | Expression parser, Pest | Fuzz tests | Planned |
| 13.7, 14.3.4 (IMPL-REC) | IR-03: Foundations — Generic idempotency-key store (client key + scope + response hash) used by sync, payments, notifications | 04 | chief-architect | Laravel, MySQL, Pest arch tests | Replay tests | Planned |
| 10.11.4 (IMPL-REC) | IR-04: Integrations — ClamAV container (dev/test) and host service (prod) for malware scanning behind a Scanner interface | 31, 40 | laravel-backend-engineer | ClamAV, signed URLs, Pest | EICAR test file quarantined | Planned |
| Section 8.2 (IMPL-REC) | IR-05: Foundations — Modular monolith layout (app/Modules/<Domain>) with explicit central vs tenant model base classes and connecti… | 04 | chief-architect | Laravel, MySQL, Pest arch tests | Architecture tests (Pest arch) | Planned |

## Appendix — every numbered architecture section and where it is addressed

Matching is by section number appearing in a requirement source or a prompt's review list; parent sections inherit from children. `All` prompts (01, 47) review every section.

| Section | Addressed by | Prompts |
|---|---|---|
| 1. Executive Summary | direct | 01 |
| 1.1 Version 1.1 Integration Summary | direct | 01 |
| 1.2 Version 1.3 Integration Summary | direct | 01 |
| 1.3 Version 1.4 Integration Summary | direct | 01 |
| 2. Project Vision | direct | 44 |
| 3. Project Goals | direct | 01 |
| 4. Target Users | direct | 01 |
| 5. Liberian School Context | direct | 01 |
| 6. Design Principles | direct | 00 |
| 7. Scope | direct | 01, 45, 47 |
| 7.1 In Scope for This Document | direct | 01 |
| 7.2 Out of Scope for This Document | direct | 01, 45, 47 |
| 8. AfroLandTech Platform Architecture | direct | 04, 07, 08, 10, 12, 14, 34, 36, 37 |
| 8.1 High-Level Architecture | direct | 07 |
| 8.2 AfroLandTech Platform Administration Responsibilities | direct | 04, 12 |
| 8.3 School Administration Responsibilities | direct | 12 |
| 8.4 Platform vs School Boundary Table | direct | 07, 12 |
| 8.4.1 Version 1.3 Boundary Additions | direct | 07 |
| 8.5 School Onboarding Profile & Geographic Administration | direct | 10, 12, 37 |
| 8.6 Central Education Governance Hierarchy | direct | 07, 10, 34 |
| 8.6.1 Governance Levels and Responsibilities | direct | 34 |
| 8.6.2 Report Definitions and Reporting Calendar | direct | 34 |
| 8.6.3 Report Workflow and Status Management | direct | 34 |
| 8.6.4 Geographic and Organizational Assignment | direct | 07, 10 |
| 8.6.5 Separation from AfroLandTech Platform Administration | direct | 07 |
| 8.6.6 Access to Identifiable Records | direct | 34 |
| 8.7 Centralized Feature Activation and Deactivation | direct | 08 |
| 8.7.1 Feature Catalog | direct | 08 |
| 8.7.2 Controls Available to AfroLandTech Platform Administrators | direct | 08 |
| 8.7.3 Runtime Evaluation | direct | 08 |
| 8.7.4 Deactivation Safeguards | direct | 08 |
| 8.8 Centralized School Network Mapping and Geospatial Services | direct | 10, 14, 34, 36 |
| 8.8.1 Users and Capabilities | direct | 34, 36 |
| 8.8.2 Location Capture and Verification | direct | 14 |
| 8.8.3 Self-Hosted Mapping Architecture | direct | 14 |
| 8.8.4 Application Integration and Performance | direct | 14 |
| 8.8.5 Licensing, Operations, and Acceptance | direct | 10, 14 |
| 9. Multi-Tenant Database Architecture Requirements | direct | 00, 04, 05, 11, 12, 13, 15, 20, 28, 33, 39, 43 |
| 9.1 Tenancy Architecture Decision — Database-Per-School | direct | 05 |
| 9.2 Central Platform Database & School Databases | direct | 04, 05 |
| 9.2.1 Version 1.3 Central and School Data Placement | direct | 04 |
| 9.3 Tenant Database Provisioning & Resolution | direct | 05 |
| 9.4 What Must Be Implemented Initially (A) | direct | 00, 05 |
| 9.5 Local Development Environment | direct | 00, 05 |
| 9.6 Initial Production Infrastructure — Hostinger KVM 4 VPS | direct | 11, 43 |
| 9.7 What the Architecture Should Be Ready to Support Later (B) | direct | 05, 39 |
| 9.8 Explicitly Future / Not Needed Now (Future Enhancement) | direct | 05 |
| 9.9 Tenant Isolation & Data Provisioning | direct | 05, 12 |
| 9.10 Tenant Offboarding, Data Retention & Deletion | direct | 13, 28, 33 |
| 9.10.1 Tenant Lifecycle | direct | 13 |
| 9.10.2 Default Timings — AfroLandTech-Confirmed Decision (D-20) | direct | 13 |
| 9.10.3 Suspension & Reactivation | direct | 13 |
| 9.10.4 Data Classification for Deletion | direct | 13 |
| 9.10.5 Pre-Deletion Data Export & Backup | direct | 13 |
| 9.10.6 Resolution of Legal and Contractual Questions | direct | 13, 28, 33 |
| 9.10.7 Configuration & Data Fields Required | direct | 13 |
| 9.10.8 Authorized Deletion Approval | direct | 13 |
| 9.10.9 Database-Per-School Isolation in Offboarding & Deletion | direct | 13 |
| 9.11 Academic Calendar & Structure Architecture (Finalized) | direct | 15, 20 |
| 9.11.1 Academic Year & Configurable Structure | direct | 15 |
| 9.11.2 Final Examinations Are Not Academic Periods | direct | 15 |
| 9.11.3 Versioned, Historical Structure Per Academic Year | direct | 15 |
| 9.11.4 Structure Locking | direct | 15 |
| 9.11.5 Controlled Corrections to a Locked Structure | direct | 15 |
| 9.11.6 Cross-Module Reference Requirement | direct | 15, 20 |
| 9.11.7 Conceptual Model — Separation of Concepts | direct | 15, 20 |
| 10. Core School Modules | direct | 04, 07, 15, 16, 17, 19, 20, 21, 22, 23, 24, 25, 27, 28, 29, 31, 32, 40 |
| 10.1 Foundation & Access | direct | 17 |
| 10.2 Admissions, Students & Guardians | direct | 16 |
| 10.2.1 Configurable Application/Student Form Fields | direct | 16 |
| 10.2.2 Student Identity and Identification Management | direct | 16 |
| 10.2.3 Student Lifecycle | direct | 16 |
| 10.3 Academic Structure & Scheduling | direct | 07, 15, 17, 21 |
| 10.3.1 Class Sponsor & Assistant Sponsor Assignment | direct | 07, 17, 21 |
| 10.3.2 Academic Levels, Curriculum, and Structures | direct | 15 |
| 10.4 Assessment & Results | direct | 20, 21, 22, 27 |
| 10.4.1 Core Grade Submission & Results Model | direct | 20 |
| 10.4.2 Academic Period Grade Submission | direct | 20 |
| 10.4.3 Grading Calculation — Configurable Formulas | direct | 20 |
| 10.4.4 Grade Sheets | direct | 21 |
| 10.4.5 Student Ranking | direct | 21 |
| 10.4.6 Grade Workflow & Corrections | direct | 20 |
| 10.4.7 Detailed Assessment (Superseded by Assessment Components) | direct | 20 |
| 10.4.8 Promotion & Final Results Pipeline | direct | 22 |
| 10.4.9 Grade Change Alerts | direct | 21 |
| 10.4.10 Academic Documents, Graduation & Issued Document Registry | direct | 22, 27 |
| 10.4.11 Configurable Assessment Components | direct | 20 |
| 10.4.12 Descriptive Assessment for Early Childhood, Kindergarten, and Lower Primary | direct | 20 |
| 10.4.13 Promotion Engine Enhancements | direct | 22 |
| 10.5 Attendance | direct | 19 |
| 10.6 Finance | direct | 04, 23, 24, 27 |
| 10.6.1 Student Financial Categories | direct | 23 |
| 10.6.2 Dual Currency (LRD/USD) & Exchange Rates | direct | 04, 23 |
| 10.6.3 Document Financial Holds (Optional, School-Controlled) | direct | 27 |
| 10.6.4 Budgeting and Financial Control | direct | 24 |
| 10.6.5 School Fund Management | direct | 24 |
| 10.6.6 Accounting Foundation (Practical Scope) | direct | 24 |
| 10.6.7 Student Billing and Collections (Version 1.3 Completeness) | direct | 23 |
| 10.6.8 Separation from AfroLandTech Subscription Billing | direct | 24 |
| 10.7 Communication | direct | 29 |
| 10.7.1 Internal Memo Workflow | direct | 29 |
| 10.8 Portals & Learning | direct | 29 |
| 10.9 Student Transfer Management | direct | 28 |
| 10.9.1 Transfer Out (Sending School) | direct | 28 |
| 10.9.2 Transfer Packet | direct | 28 |
| 10.9.3 Transfer Verification Code | direct | 28 |
| 10.9.4 Parent/Guardian or Student Consent | direct | 28 |
| 10.9.5 Platform-Mediated Verification (Schools on the Platform) | direct | 28 |
| 10.9.6 Transfers Involving Schools Outside the Platform | direct | 28 |
| 10.9.7 Financial Clearance, Permissions & Audit | direct | 28 |
| 10.9.8 Complete Transfer Lifecycle (Version 1.3) | direct | 28 |
| 10.10 Human Resources and Staff Management | direct | 17, 25 |
| 10.11 Online Learning and Virtual Classroom (Deliverable 5A) | direct | 31, 32, 40 |
| 10.11.1 Lightweight Virtual Learning (Default Mode) | direct | 31 |
| 10.11.2 Live Virtual Classroom (Optional Mode) | direct | 31 |
| 10.11.3 Dashboards and Workflow | direct | 31 |
| 10.11.4 Files, Recorded Lessons, and Media Storage | direct | 31, 40 |
| 10.11.5 Assignments and Classroom Assessments | direct | 31 |
| 10.11.6 Discussions, Progress, and Notifications | direct | 31 |
| 10.11.7 Live Classroom Technology Evaluation | direct | 32 |
| 10.11.8 Live Session Workflow and Access Control | direct | 32 |
| 10.11.9 Deployment and Capacity Decision | direct | 32 |
| 10.11.10 Low-Bandwidth, Liberia-First, and PWA Behavior | direct | 31 |
| 10.11.11 Tenant Data Ownership and Database Design | direct | 31 |
| 10.11.12 Security, Privacy, and Safeguarding | direct | 32 |
| 10.11.13 Feature Activation, Storage, and Operations | direct | 31 |
| 10.11.14 Implementation Phases and Acceptance | direct | 31 |
| 10.11.15 Architectural Constraints | direct | 31 |
| 11. Extended School Modules (Centrally Activated) | direct | 24, 25, 34, 35, 36 |
| 11.1 Library Management | direct | 35 |
| 11.2 Hostel Management | direct | 35 |
| 11.3 Transportation Management | direct | 35 |
| 11.4 Inventory Management | direct | 35 |
| 11.5 Discipline Management | direct | 36 |
| 11.6 School Clinic / Health | direct | 36 |
| 11.7 Student Identification Cards | direct | 35 |
| 11.8 Staff Payroll Management | direct | 25 |
| 11.9–11.17 Additional School Operations (Version 1.3) | direct | 36 |
| 12. Communication & Notification Architecture | direct | 18, 37, 40 |
| 12.1 Supported Channels (in priority order) | direct | 18 |
| 12.2 Notification Engine — Architecture | direct | 18 |
| 12.3 SMS Capabilities Required | direct | 18 |
| 12.4 Why Centralized, Not Per-Module | direct | 18, 40 |
| 12.5 Centralized SMS Credit Allocation | direct | 18, 37, 40 |
| 12.6 Version 1.3 Notification Additions | direct | 18 |
| 13. AfroLandTech Mobile Money, Subscription Billing & Payment Separation | direct | 04, 26, 40 |
| 13.1 Scope — What AfroLandTech Mobile Money and Subscription Billing Are | direct | 26 |
| 13.2 Required Capabilities | direct | 26 |
| 13.3 Architecture Diagram | direct | 26 |
| 13.4 Extensibility | direct | 26, 40 |
| 13.5 AfroLandTech Subscription Control | direct | 26 |
| 13.6 Per-Student Subscription Billing Model | direct | 26 |
| 13.7 Individual and Bulk Payments | direct | 04, 26 |
| 13.8 AfroLandTech Central Subscription and Payment Records | direct | 26 |
| 13.9 Subscription Visibility on School Platforms | direct | 26 |
| 13.10 Payment Channels and Settlement | direct | 26 |
| 13.11 Verification, Reconciliation, and Financial Controls | direct | 26 |
| 13.12 Billing Periods, Eligibility, and Historical Records | direct | 26 |
| 13.13 Financial Ownership, Database Separation, and Reporting | direct | 26 |
| 14. PWA & Offline Architecture | direct | 04, 06, 19, 30, 31, 35 |
| 14.1 PWA Requirements | direct | 30 |
| 14.2 What Should Work Offline, and Why | direct | 19, 30, 31, 35 |
| 14.3 Offline Grade Entry — Reference Architecture | direct | 04, 30 |
| 14.3.1 Prerequisite: Prior Synchronization | direct | 30 |
| 14.3.2 Offline Teacher Workflow | direct | 30 |
| 14.3.3 Synchronization Flow | direct | 30 |
| 14.3.4 Duplicate Prevention, Conflicts & Sync Status | direct | 04, 30 |
| 14.4 Offline Student Registration | direct | 30 |
| 14.4.1 Prerequisites & Access | direct | 30 |
| 14.4.2 Local Validation & Provisional References | direct | 30 |
| 14.4.3 Duplicate Prevention & Conflict Handling | direct | 30 |
| 14.4.4 Sync Status & Secure Offline Storage | direct | 30 |
| 14.5 What the Architecture Should Be Ready to Support Later | direct | 19, 30 |
| 14.6 Device Registration & Centralized PWA Installation Management | direct | 06, 30 |
| 14.6.1 Device Registration & Data Collected | direct | 06 |
| 14.6.2 Platform Installation Statistics | direct | 30 |
| 14.6.3 Blocking & Revoking a Device | direct | 30 |
| 14.7 Version 1.3 Offline and PWA Additions | direct | 30, 31, 35 |
| 15. Public Education Website, School Directory & Public Services | direct | 04, 12, 13, 27, 28, 33, 42 |
| 15.1 Website Configuration Capabilities | direct | 33 |
| 15.2 Standard Pages and Their Sections | direct | 33 |
| 15.3 Relationship to the Core System | direct | 33 |
| 15.4 Public Document Verification & Retrieval Portal | direct | 27, 42 |
| 15.4.1 Document Verification (Public) | direct | 27 |
| 15.4.2 Document Retrieval (Graduates & Transferred Students) | direct | 27 |
| 15.4.3 Protection Against Guessing & Manipulation | direct | 27, 42 |
| 15.5 Central Public Education Website | direct | 33 |
| 15.6 Public School Directory and School Profiles | direct | 13, 33 |
| 15.7 Public School Onboarding Information and Applications | direct | 12, 33 |
| 15.8 Public Document Verification (Central Service) | direct | 27 |
| 15.9 Public Student Transfer Status Checking | direct | 28 |
| 15.10 Public Privacy and Publishing Controls | direct | 04, 33 |
| 16. User Roles & Access | direct | 06, 07, 17 |
| 16.1 Baseline Roles | direct | 07 |
| 16.1.1 Version 1.3 Roles | direct | 07 |
| 16.2 Access Principles | direct | 06, 07, 17 |
| 16.3 Authorization Domains | direct | 07 |
| 16.4 Geographic Scope Enforcement | direct | 07 |
| 17. Reporting & Analytics | direct | 34, 37 |
| 17.1 Multi-Level Education Reporting | direct | 34 |
| 17.2 Indicator Definitions and Data Quality | direct | 34 |
| 17.3 Aggregation Architecture | direct | 34 |
| 17.4 Report Outputs | direct | 34, 37 |
| 18. Security Requirements | direct | 02, 03, 04, 05, 06, 07, 14, 31, 38, 39, 42, 46 |
| 18.1 Platform-Level | direct | 04, 05, 07 |
| 18.2 School-Level | direct | 04 |
| 18.3 User-Level | direct | 06 |
| 18.4 API Security | direct | 04, 07, 38 |
| 18.5 Version 1.3 Strengthened Controls | direct | 03, 04, 06, 38, 39, 46 |
| 18.6 Public Service Protections | direct | 38, 42 |
| 18.7 Online Learning Security and Safeguarding | direct | 31 |
| 18.8 Map Service Security | direct | 14 |
| 19. Backup & Disaster Recovery | direct | 05, 11, 13, 39, 43 |
| 19.1 Centralized Tenant Database Export | direct | 11, 13 |
| 19.2 Infrastructure Architecture on Hostinger KVM 4 (Deliverable 5B) | direct | 05, 11, 39, 43 |
| 19.2.1 Confirmed Specification | direct | 11, 43 |
| 19.2.2 Workload Placement | direct | 11, 43 |
| 19.2.3 Storage Strategy (200 GB NVMe) | direct | 39 |
| 19.2.4 Monitoring and Capacity Signals | direct | 39 |
| 19.2.5 Separation Triggers | direct | 05, 39 |
| 19.3 Backup Frequency, RPO, RTO and Retention (Confirmed Targets) | direct | 11, 39 |
| 19.4 Availability Target | direct | 39, 43 |
| 20. System Integrations | direct | 13, 40 |
| 21. Cross-Module Dependencies | direct | 13, 40, 47 |
| 21.1 Version 1.3 Dependencies | direct | 40, 47 |
| 22. Configuration Requirements | direct | 03, 13, 33, 39, 46, 47 |
| 22.1 Version 1.3 Configuration Additions | direct | 03, 39, 46, 47 |
| 23. Scalability Requirements | direct | 13, 39, 41, 44 |
| 24. Non-Functional Requirements | direct | 03, 04, 09, 13, 28, 38, 39, 41 |
| 24.1 Version 1.3 Non-Functional Requirements | direct | 09, 39, 41 |
| 25. Potential Risks | direct | 03, 13, 28, 39, 46, 47 |
| 25.1 Version 1.3 Risks | direct | 03, 39, 46, 47 |
| 26.0 Decisions Required from AfroLandTech — Version 1.4 Resolution | direct | 01, 47 |
| 26.1 Decisions Confirmed By AfroLandTech | direct | 01 |
| 26.2 External Validation Register | direct | 01, 40, 45, 47 |
| 27. Recommended Development Phases (Deliverable 5) | direct | 03, 04, 11, 13, 28, 33, 39, 44, 45, 46 |
| 28. Future Expansion | direct | 18, 45, 47 |
| 29. Final Module Inventory & Summary Matrices (Deliverable 4) | direct | 08, 18, 37, 47 |
| 30. UI/UX and Frontend Architecture | direct | 00, 04, 09, 12, 18, 40, 41, 46 |
| 30.1 Confirmed Frontend Technology | direct | 00, 09 |
| 30.2 Dashboard Design and Role-Based Layouts | direct | 09 |
| 30.3 Beginner-Friendly Interaction Design | direct | 04, 09, 12, 41, 46 |
| 30.4 Modals, Confirmations, and Notifications | direct | 09, 41 |
| 30.5 Accessibility, Responsiveness, and Usability | direct | 09, 41 |
| 31. Change Logs (Deliverable 2) | direct | 01, 18 |
| 31.1 Version 1.3 to Version 1.4 Change Log | direct | 01 |
| 31.2 Version 1.2 to Version 1.3 Change Log (retained) | direct | 01 |
| 32. Final Architectural Decision Register (Deliverable 3) | direct | 01, 18, 40, 47 |
| 33. Developer Handoff Notes (Deliverable 6) | direct | 00, 01, 02, 05, 26, 41, 43, 44, 45, 46, 47 |
| 33.1 Build First | direct | 00 |
| 33.2 Foundations Not to Change Casually | direct | 02 |
| 33.3 Fixed Decisions | direct | 01, 47 |
| 33.4 External Validations Still Required | direct | 01, 45, 47 |
| 33.5 Intentionally Deferred | direct | 45, 47 |
| 33.6 Must Pass Before the First School Is Onboarded | direct | 05, 41, 43, 44, 47 |
| 33.7 Version 1.4 Notes and Items for AfroLandTech Review | direct | 01, 47 |

Sections addressed by implementation prompts: 256 of 256. Review-only sections (context, history, change logs): 0.
