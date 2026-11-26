# Coverage Matrix

Architecture section → requirement/module → assigned prompt → responsible agent → tools → acceptance test → status.
Status values: `Planned` (prompt written, not executed). Claude Code updates the status column in `IMPLEMENTATION_PROMPT_EXECUTION_REGISTER.md` and `planning/requirements-analysis/traceability/` as prompts execute.

| Architecture § | Requirement / module | Prompt | Responsible agent | Required tools | Acceptance test | Status |
|---|---|---|---|---|---|---|
| 9, 9.1, 9.2, 9.2.1, 9.8, D-11 | TEN-01: Multi-Tenant DB & Resolver — Database-per-school: exactly two DB categories, one central platform DB plus one dedicated MySQL DB per school… | 04, 05 | chief-architect | Laravel, MySQL, Pest arch tests | Two tenant DBs created; schema split verified; CDB table allow-list test against 9.2/9.2.1 (no school operational table or 'never contains' column in CDB) | Planned |
| 9.2, 9.3, 9.4, 8.5, 18.1 | TEN-02: Tenant & School Management — Tenant registry (stable tenant_id independent of DB host, connection/assignment info, status, subscription pla… | 05 | multi-tenancy-specialist | MySQL, Redis, Pest | Registry CRUD; credential redaction test; tenant_id never rendered in any school/public response | Planned |
| 9.1, 9.3, 9.4, 18.1 | TEN-03: Multi-Tenant DB & Resolver — Tenant Database Resolver resolves every authenticated/requested tenant to its own DB per request through Larav… | 05 | multi-tenancy-specialist | MySQL, Redis, Pest | Cross-tenant request tests (A cannot reach B) | Planned |
| 8.2, 9.3, 9.4, 9.9 | TEN-04: Tenant & School Management — Automated, structured tenant DB provisioning (create DB, run tenant migrations, register in registry) as a reg… | 05 | multi-tenancy-specialist | MySQL, Redis, Pest | Provision test school end-to-end | Planned |
| 9.4 | TEN-05: Multi-Tenant DB & Resolver — Tenant-aware queues: every job carries tenant context and runs against the correct school DB | 05 | multi-tenancy-specialist | MySQL, Redis, Pest | Queue isolation tests | Planned |
| 6, 9.4, 9.9, 18.1, 18.3, 24, 33.6 | TEN-06: Multi-Tenant DB & Resolver — Application-level enforcement that a request can never read/write another school's DB; tenant-scoped cache, fi… | 05, 13, 14, 41 | multi-tenancy-specialist | MySQL, Redis, Pest | Isolation suite: requests, queues, files, exports, map endpoints | Planned |
| 9.5 | TEN-07: Dev environment — Local multi-database dev environment: central DB + >=3 tenant DBs | 00, 05 | devops-container-engineer | Docker Compose, PHP, Composer, Node/Vite, Git, Pest, Pint | docker compose brings up central + 3 tenants; resolver, isolation, provisioning and cross-school aggregation (without merging DBs) exercised locally | Planned |
| 9.4 note | TEN-08: Dev environment — phpMyAdmin is optional admin tooling only; application never depends on it | 00 | devops-container-engineer | Docker Compose, PHP, Composer, Node/Vite, Git, Pest, Pint | Config review | Planned |
| 8.5, 9.9, 21 | TEN-09: Tenant & School Management — Onboarding produces: registry record, new DB, default academic-structure configuration, default role/permissio… | 12, 15, 18, 22 | laravel-backend-engineer | Laravel, Livewire, Pest | Provisioning output checklist test | Planned |
| 9.7, 9.10.9, 19.2.5, 23 | TEN-10: Multi-Tenant DB & Resolver — Moving a school DB to another server is registry/config change only (no tenant-specific code path) | 05, 39 | multi-tenancy-specialist | MySQL, Redis, Pest | Resolver test with alternate host | Planned |
| 9.2.1, 18.1, 29.A.5 | TEN-11: Multi-Tenant DB & Resolver — Only four platform services read across tenants (Transfer Verification, Learner Identity, aggregation jobs, su… | 05 | multi-tenancy-specialist | MySQL, Redis, Pest | Cross-tenant allow-list test | Planned |
| 9.10.1, 9.10.7, 13.5, 22 | OFF-01: Tenant & School Management — Tenant lifecycle states Active, Cancellation Requested (school or AfroLandTech initiates; withdrawable before … | 05, 13 | multi-tenancy-specialist | MySQL, Redis, Pest | State-machine tests | Planned |
| 9.10.1, 9.10.2 (D-20), 22, 33.6 | OFF-02: Tenant lifecycle scheduler — Defaults 30-day grace + 90-day retention as configuration (AfroLandTech policy only; per tenant by written agr… | 13 | multi-tenancy-specialist | Scheduler, queues, encryption tooling, Pest | Date arithmetic tests: deletion=cancelled+120, warning=day 106 | Planned |
| 9.10.3, 9.10.6, D-23 | OFF-03: Tenant lifecycle — Reactivation during grace/retention restores Active status, login, website/profile and clears the deletion dat… | 13 | multi-tenancy-specialist | Scheduler, queues, encryption tooling, Pest | Reactivation tests clear deletion date | Planned |
| 9.10.4, 9.10.6, 18.1, 26.2 | OFF-04: Tenant lifecycle — Data classification Category 1 deletable / 2 retained / 3 backups before any deletion | 13 | multi-tenancy-specialist | Scheduler, queues, encryption tooling, Pest | Classification coverage test | Planned |
| 8.4, 9.10.5, 19 | OFF-05: Tenant lifecycle; Tenant DB Export — Structured self-service export (CSV/spreadsheet records + generated documents) available to the school on requ… | 13 | multi-tenancy-specialist | Scheduler, queues, encryption tooling, Pest | Export offered at 3 points; backup reference recorded | Planned |
| 9.10.4, 9.10.8, 9.10.9, 18.1, 18.5, D-21 | OFF-06: Tenant lifecycle — Permanent deletion never automatic: system raises request showing school, lifecycle history, exports, backup r… | 13 | multi-tenancy-specialist | Scheduler, queues, encryption tooling, Pest | Approval tests incl. requester-as-approver rejection; other tenants untouched after deletion; post-deletion verification | Planned |
| 9.10.1, 9.10.6, 15.6, 26.0 (D-22) | OFF-07: Tenant lifecycle; Publication store — At Cancelled: school website offline + holding page, directory listing Inactive in same transaction; restore o… | 13, 33 | multi-tenancy-specialist | Scheduler, queues, encryption tooling, Pest | Same-transaction test; reactivation restore test | Planned |
| 9.10.6, D-24, D-25, D-26, D-27 | OFF-08: Tenant lifecycle — Stage notifications to school admins/Principal + parent notice template; per-tenant retention only by written … | 13, 27, 28, 44 | multi-tenancy-specialist | Scheduler, queues, encryption tooling, Pest | Notification + code-issuance-blocked tests | Planned |
| 5, 9.11.1, 22 | ACS-01: Academic Year & Session — School-configurable academic structure per academic year: labels, depth, counts (Semester/Period/Term/Quarter/… | 15 | academic-rules-specialist | Laravel, Livewire, Pest | Structures of School A/B/term-based modelled | Planned |
| 9.11.2 | ACS-02: Academic Year & Session — Final examinations modelled separately from academic periods | 15 | academic-rules-specialist | Laravel, Livewire, Pest | Schema test: exam not a period | Planned |
| 9.11.3 | ACS-03: Academic Year & Session — Structure versioned per academic year; changing one year never alters another | 15 | academic-rules-specialist | Laravel, Livewire, Pest | Versioning tests | Planned |
| 9.11.4 | ACS-04: Academic Year & Session — Structure locked once the academic year is active and meaningful records (grades/attendance/exams) exist; futu… | 15, 19, 20 | academic-rules-specialist | Laravel, Livewire, Pest | Lock triggers on first grade/attendance/exam | Planned |
| 9.11.5, 18.5, D-60 | ACS-05: Academic Year & Session — Controlled correction workflow for locked structures (request, authorization by second person, change, audit o… | 15 | academic-rules-specialist | Laravel, Livewire, Pest | Correction workflow tests | Planned |
| 9.11.6-9.11.7 | ACS-06: All academic modules — All modules reference the configured structure for the year (grade entry, sheets, exams, semester/yearly resul… | 15, 19, 20, 21, 22 | academic-rules-specialist | Laravel, Livewire, Pest | Architecture test: no fixed period identifiers | Planned |
| 10.3.2, 22.1 | ACS-07: Academic Levels & Curriculum — Academic levels from a platform-managed list (ECE, KG, Primary, JSS, SSS, Alternative, TVET) each with own str… | 15, 20, 22 | academic-rules-specialist | Laravel, Livewire, Pest | Level configuration tests; curriculum version applies to future years only | Planned |
| 8.5, 22, 33.6 | GEO-01: Global Registries & Codes — County (2), district (5), school (8) codes as fixed-length strings, platform-generated (never typed), unique-c… | 10 | database-architect | MySQL locking, Pest | Concurrency test for code generation; prefix validation | Planned |
| 8.5, D-52 | GEO-02: Global Registries & Codes — Hard limit 99 districts per county (no Student ID format extension); 99 counties and 999 schools per district;… | 10 | database-architect | MySQL locking, Pest | 100th district refused test | Planned |
| 8.5, D-39 | GEO-03: Global Registries & Codes — Redistricting (D-39): permanent code; current administrative district as dated assignment (from, to, changed b… | 10 | database-architect | MySQL locking, Pest | Reassignment history tests | Planned |
| 8.5, 22 | GEO-04: School Onboarding Profile — Onboarding profile: county, active district, name, generated code, category and levels from platform-managed l… | 12 | laravel-backend-engineer | Laravel, Livewire, Pest | Profile validation tests | Planned |
| 8.5 | GEO-05: Platform reporting — Platform search/filter schools by county, district, category, level, tenant & subscription status; report scho… | 12, 37 | laravel-backend-engineer | Laravel, Livewire, Pest | Filter tests | Planned |
| 7.2, 8.8.5, 28 | GEO-06: Global Registries — Country reference on counties for future countries | 10 | database-architect | MySQL locking, Pest | Schema test | Planned |
| 8.4.1, 8.6.4, 16.4, 22.1, D-02 | GOV-01: Governance Assignments — Creation of governance users and assignment records (Principal/DEO/County Officer/Ministry) with effective-fro… | 10 | database-architect | MySQL locking, Pest | Assignment/reassignment tests | Planned |
| 8.6.1 | GOV-02: Governance — Governance messaging: DEO with assigned Principals; County Officer with DEOs and schools in scope | 34 | reporting-governance-specialist | Pest, PDF/XLSX export | Scope tests | Planned |
| 8.4.1, 8.6.1, 15.5, 29.C | GOV-03: Governance — Ministry-level approval before aggregated statistics are published; platform publishes approved | 33, 34 | livewire-frontend-engineer | Lighthouse, Playwright | Unapproved never public | Planned |
| 8.7.1, 21, 21.1, 29.A, 29.B | FEA-01: Feature Management — Feature catalog (module/submodule/capability; release status; dependencies; deactivatable flag; permissions; j… | 08 | laravel-backend-engineer | Laravel, Redis cache, Pest | Catalog seeding tests | Planned |
| 8.7.2 | FEA-02: Feature Management — Activate/deactivate per school, selected schools or plan; plan entitlements; overrides with reason/end date; s… | 08, 37 | laravel-backend-engineer | Laravel, Redis cache, Pest | Dependency-block tests; schedule tests | Planned |
| 8.7.3, 16.2, 18.5 | FEA-03: Authorization — Runtime evaluation on server: released + entitled + state + permission + scope; cached per tenant, invalidated… | 08 | laravel-backend-engineer | Laravel, Redis cache, Pest | Feature-state tests: inactive/read-only blocks writes | Planned |
| 8.7.4, D-66 | FEA-04: Feature Management — States Active/Scheduled/Read-only/Inactive; impact preview; pending item handling; notify school; never delete… | 08, 18 | laravel-backend-engineer | Laravel, Redis cache, Pest | Deactivation never deletes; jobs stop | Planned |
| 8.7.4, 29.B, D-49 | FEA-05: Feature Management — Base school record set always active for active tenants; read-only only via suspension/offboarding | 08 | laravel-backend-engineer | Laravel, Redis cache, Pest | Cannot deactivate base set | Planned |
| 8.7.4, 29.A.6, 29.B | FEA-06: Foundations — Foundations (auth, authz, isolation, audit, integrity, security, backup) are not catalog modules and cannot be… | 08 | laravel-backend-engineer | Laravel, Redis cache, Pest | Catalog excludes foundations | Planned |
| 8.2, 8.4, 9.2, 29.A.1 | PLT-01: Platform Admin — Platform Administration console: tenants, provisioning, plan assignment, platform configuration (global defaul… | 12 | laravel-backend-engineer | Laravel, Livewire, Pest | Support-access audit test | Planned |
| 8.5, 15.7 | PLT-02: Tenant & School Management — Onboarding application approval gate; provisioning only after authorized approval; initializes Student ID sequ… | 12 | laravel-backend-engineer | Laravel, Livewire, Pest | Approval-gate test | Planned |
| 8.5 | PLT-03: School Onboarding Profile — School admin views own profile and submits change requests applied by AfroLandTech; other schools see only nam… | 12, 28 | laravel-backend-engineer | Laravel, Livewire, Pest | Change request workflow test | Planned |
| 8.3, 10.1, 22, 22.1 | PLT-04: School Configuration — School Configuration base module (terminology, branding, SMS templates, channel preferences); 22/22.1 school-c… | 04, 15, 47 | chief-architect | Laravel, MySQL, Pest arch tests | Configuration ownership matrix test | Planned |
| 8.5, 8.8.2, 18.5, 26.2 | MAP-01: School Network Mapping — Location capture via device location, pin, manual entry (with accuracy explanation); format/range/plausibility… | 14 | laravel-backend-engineer | TileServer GL, MapLibre GL JS, Nginx, Trivy | Capture/verify/reject tests | Planned |
| 8.8.3, 18.8, 19.2.2, D-07, D-62 | MAP-02: School Network Mapping — Self-hosted tiles: OSM MBTiles, TileServer GL or equivalent container on main VPS (read-only mount, no DB/secr… | 14, 43 | laravel-backend-engineer | TileServer GL, MapLibre GL JS, Nginx, Trivy | Container security scan; no DB reachability | Planned |
| 8.8.1, 8.8.4, 18.8 | MAP-03: School Network Mapping — Internal map (filters county, district, category, level, onboarding/tenant/verification status), scoped govern… | 14 | laravel-backend-engineer | TileServer GL, MapLibre GL JS, Nginx, Trivy | Scope tests per role; payload field tests; low-bandwidth map test | Planned |
| 8.8.4, 33.6 | MAP-04: School Network Mapping — Map failure never blocks onboarding: 'map unavailable' + manual entry + list view | 14 | laravel-backend-engineer | TileServer GL, MapLibre GL JS, Nginx, Trivy | Tile service stopped test | Planned |
| 8.8.5, 26.2 | MAP-05: School Network Mapping — Visible OSM attribution; tile, style, font, sprite licences verified and documented (EV-12, public map off unt… | 14, 33, 46 | laravel-backend-engineer | TileServer GL, MapLibre GL JS, Nginx, Trivy | Attribution UI test | Planned |
| 10.1, 18.3, 18.5 | AUT-01: Authentication — Authentication with password policy, reset flow, login history, failed-login lockout and alerting | 06 | identity-access-specialist | Laravel Fortify (or equivalent), TOTP library, Pest | Auth feature tests; lockout tests | Planned |
| 16.2, 18.5, 22.1, 33.6, D-61 | AUT-02: Authentication — Mandatory server-enforced MFA (TOTP; SMS fallback) for platform staff, governance officers, school admins incl… | 06, 18 | identity-access-specialist | Laravel Fortify (or equivalent), TOTP library, Pest | Login refused without verified factor per role | Planned |
| 18.3, 18.5 | AUT-03: Authentication — Session security: secure HTTP-only cookies, idle and absolute timeouts (shorter for privileged), re-auth for s… | 06 | identity-access-specialist | Laravel Fortify (or equivalent), TOTP library, Pest | Session timeout tests | Planned |
| 14.6.1 | AUT-04: Device Management — Device registration at first sign-in: random installation ID; only 14.6.1 fields; opaque user reference; acces… | 06 | identity-access-specialist | Laravel Fortify (or equivalent), TOTP library, Pest | Data-minimization test | Planned |
| 8.1, 8.4.1, 8.6.5, 16.3, D-03 | AUZ-01: Authorization — Four authorization domains (Platform, Governance, School, Public) with own permission catalogs, route groups, … | 07 | identity-access-specialist | Laravel policies/gates, Pest | Route-domain tests per role | Planned |
| 5, 10.1, 16, 16.1, 16.1.1, 16.2, 22, 29.C | AUZ-02: Authorization — Platform permission catalogs; school-configurable roles within them (baseline templates from 16.1/16.1.1); lea… | 07 | identity-access-specialist | Laravel policies/gates, Pest | Permission matrix tests; 29.C responsibility matrix check | Planned |
| 16.2, 10.3.1 | AUZ-03: Authorization — Assignment-scoped access: permission AND active assignment (class-subject, sponsor, assistant sponsor); parent… | 07, 17 | identity-access-specialist | Laravel policies/gates, Pest | Both-conditions tests | Planned |
| 8.6.4, 16.4 | AUZ-04: Authorization — Geographic scope as mandatory server-side filter on every governance query, export, map, widget; export header… | 07, 14, 34 | identity-access-specialist | Laravel policies/gates, Pest | Scope leakage tests | Planned |
| 8.4, 8.4.1, 16.1, 16.2, 18.1 | AUZ-05: Authorization — Audited AfroLandTech support access to one school's data under an individually granted platform permission | 05, 07, 12 | multi-tenancy-specialist | MySQL, Redis, Pest | Support access audit test | Planned |
| 16.2 | AUZ-06: Authorization — Segregated permissions never implied by admin roles: payroll processing/config, signature/seal images, tenant … | 07 | identity-access-specialist | Laravel policies/gates, Pest | Negative permission tests | Planned |
| 8.2, 18.1, 18.2, 18.5, 24 | AUD-01: Audit Log — Append-only audit foundation (platform and school): staff/support/cross-tenant and offboarding actions, school… | 04, 05, 38 | chief-architect | Laravel, MySQL, Pest arch tests | Append-only tests | Planned |
| 18.5 | SEC-01: Security — Encryption: TLS; encrypted backups; encryption at rest for DB volumes/backups and sensitive fields (identity d… | 04, 11, 38, 43 | chief-architect | Laravel, MySQL, Pest arch tests | Encrypted-cast tests | Planned |
| 18.5 | SEC-02: Security — Key management outside repo and backups; rotation schedule and on staff departure; named-role access | 11, 38 | infrastructure-dr-engineer | mysqldump/mysqlbinlog, restic or equivalent, monitoring stack | Gitleaks; key rotation runbook drill | Planned |
| 18.1, 18.4, 18.5, 18.6, 22 | SEC-03: Security — Rate limiting at platform edge and per API consumer; enumeration protection on public endpoints, login, passwo… | 06, 38 | identity-access-specialist | Laravel Fortify (or equivalent), TOTP library, Pest | Rate-limit tests | Planned |
| 18.1, 18.5 | SEC-04: Security — Security monitoring: failed logins, unusual exports, cross-tenant attempts, enumeration, privilege changes, ti… | 38, 39 | security-engineer | Gitleaks, Trivy, composer/npm audit | Alert trigger tests | Planned |
| 18.5 | SEC-05: Security — Written incident response plan (detection, containment, assessment, school notification, recovery, review), na… | 38 | security-engineer | Gitleaks, Trivy, composer/npm audit | Tabletop exercise | Planned |
| 18.5 | SEC-06: Security — Maker-checker list (D-60): tenant deletion; manual tenant export; identity merge/correction; subscription refu… | 07, 13, 14, 15, 16, 24, 26, 27, 34, 38 | identity-access-specialist | Laravel policies/gates, Pest | Maker-checker test per operation | Planned |
| 18.5 | SEC-07: Security — Vulnerability & dependency management: update cadence, automated checks, OS updates, annual external review be… | 03, 38, 42 | devops-container-engineer | GitHub Actions, Pest, Pint, Larastan, Gitleaks, Trivy, Playwright | Composer/npm audit, Trivy in CI | Planned |
| 18.4, 18.5 | SEC-08: API — API security: authenticated tenant-scoped APIs, CSRF, input validation, output encoding, no internal IDs/stack… | 04, 38 | chief-architect | Laravel, MySQL, Pest arch tests | API security tests | Planned |
| 30.3 | SEC-09: UI foundation — Friendly errors with reference number; details only in logs | 04, 09 | chief-architect | Laravel, MySQL, Pest arch tests | Error page test | Planned |
| 18.5, 24, 24.1 | SEC-10: Security — Privacy: data minimisation per feature, no personal data in URLs, retention jobs | 04, 38 | chief-architect | Laravel, MySQL, Pest arch tests | No-PII-in-URL test; retention tests | Planned |
| 10, 10.2, 29.A.3, 29.B | STU-01: Student Management; Parent/Guardian Management — Student Management core record (bio-data, guardians, academic history, documents) and Parent/Guardian Manageme… | 16 | laravel-backend-engineer | MySQL locking, Pest | CRUD + guardian many-to-many tests; tenant isolation test; base-set-always-active test; 33.6 low-bandwidth registration usability | Planned |
| 10.2.3, 10.4.13 | STU-02: Student Management — Student lifecycle per Table 28/Figure 7: Applicant → Registered (only when offer accepted) → Enrolled per year… | 16 | laravel-backend-engineer | MySQL locking, Pest | Lifecycle transition tests; withdrawn record read-only; re-entry ID tests (same school/different school); over-age not blocked | Planned |
| 10.2.1, 22, 21 | STU-03: Student Management; Admissions — Configurable application/student form fields: core fields relational (name, guardian linkage, DOB, class/enrol… | 16 | laravel-backend-engineer | MySQL locking, Pest | Custom-field definition/validation tests; no-new-column test; isolation test | Planned |
| 10.2, 10.2.3, 21, 29.A.3 | STU-04: Admissions — Applicant & Admissions Management (centrally activated): intake of prospective students, application review, o… | 16, 33 | laravel-backend-engineer | MySQL locking, Pest | Workflow tests; accepted-offer-creates-registration test; feature-state test | Planned |
| 10.2, 21, 10.3, 10.4.8 | STU-05: Enrollment Management — Enrollment Management: assign students to a class/section and subjects per academic year; over-age never block… | 17 | laravel-backend-engineer | Laravel, Livewire, Pest | Enrollment tests; over-age not blocked; one active enrollment per student/year | Planned |
| 10.2.2 A, D-08, D-52 | LID-01: Learner Identity Service — Central Learner Identity Service: ALT-YEAR-NNNNNNNN, one never-resetting network sequence in locked transactio… | 16 | laravel-backend-engineer | MySQL locking, Pest | Concurrency test; format tests; school cannot generate/modify Learner ID; registry schema has no excluded data | Planned |
| 10.2.2 C | LID-02: Learner Identity Service — Duplicate detection with matching fields only; masked minimal results; reuse only on positive verification; fl… | 16 | laravel-backend-engineer | MySQL locking, Pest | Never-auto-merge test | Planned |
| 10.2.2 B, D-52, 8.5 | LID-03: Student Management — School Student ID CC-DD-SSSS-YY-NNNN derived from codes at issue time (strings, leading zeros kept); YY = admi… | 16 | laravel-backend-engineer | MySQL locking, Pest | Derivation tests (06001001→06-01-0001-YY-, 04002001→04-02-0001-YY-); parallel issue no duplicates; width change affects new IDs only; redistricting leaves issued IDs | Planned |
| 10.2.2 D-G | LID-04: Learner Identity Service — Transfers keep Learner ID; external identifiers recorded manually; previous-school references; controlled corr… | 16 | laravel-backend-engineer | MySQL locking, Pest | Merge/unmerge tests; merged ID never reused; registrations re-linked; school records not moved between DBs; registration succeeds without external ID; transfer keeps Learner ID and issues new Student ID | Planned |
| 10.3 | CLS-01: Academic Structure & Scheduling — Class Management (class levels and sections per academic year, graduating-class flag, sponsors per 10.3.1), Su… | 17 | laravel-backend-engineer | Laravel, Livewire, Pest | CRUD tests; graduating flag; class-subject assignment feeds scope evaluator test | Planned |
| 10.3.1 | CLS-02: Class Sponsor Assignment — Exactly one Class Sponsor per class per year (assignment to a teaching staff member, not a role); a teacher ma… | 17 | laravel-backend-engineer | Laravel, Livewire, Pest | Sponsor permission matrix tests | Planned |
| 10.3, 21, 10.10 | CLS-03: Timetable Management — Timetable Management: weekly schedule by class/subject/teacher/room/period (school-defined slots); clash detec… | 17 | laravel-backend-engineer | Laravel, Livewire, Pest | Clash detection tests (teacher, room, class); views; workload count test | Planned |
| 10.1, 10.10, 29.B | HR-01: Human Resources (base) — Base staff records (base record set): profile, photo, contacts, emergency contact; school employee number (sch… | 17 | laravel-backend-engineer | Laravel, Livewire, Pest | Employee number concurrency/uniqueness and never-reused tests; pattern test; base-set-always-active test | Planned |
| 10.10 | HR-02: Human Resources — HR expansion: employment history, appointment letters and contracts from templates (10.4.10 engine), internal … | 25 | laravel-backend-engineer | Pest, PDF renderer | Contract generation from template; separation makes record read-only; history tests | Planned |
| 10.10, 22.1 | HR-03: Human Resources — Leave: school-configured leave types, requests, approval, balances where the school uses entitlements, leave c… | 25 | laravel-backend-engineer | Pest, PDF renderer | Request/approval tests; balance only when entitlements used | Planned |
| 10.10 | HR-04: Human Resources — Workload: periods per week from timetable, classes, subjects, students, sponsor duties; workload report by tea… | 25 | laravel-backend-engineer | Pest, PDF renderer | Workload calculation from timetable; threshold warning test | Planned |
| 10.10 | HR-05: Human Resources — Qualifications, certificates, teaching specialization with uploaded copies and verification record (verified b… | 25 | laravel-backend-engineer | Pest, PDF renderer | Verification status tests; file access tests | Planned |
| 10.10, 16.2 | HR-06: Human Resources — Restricted HR records: disciplinary records visible only to designated HR/Principal roles with every read audi… | 25, 36 | laravel-backend-engineer | Pest, PDF renderer | Read-audit test; denied for other roles; aggregation exclusion arch test | Planned |
| 10.5, 9.11.4, 9.11.6, 21 | ATT-01: Attendance — Student daily/period attendance per class, staff daily attendance, attendance reports (by student, class, staf… | 19 | laravel-backend-engineer | Laravel, Livewire, Pest | Attendance feature tests; structure-lock trigger test; feature-state test; 33.6 low-bandwidth/low-end Android usability test with real staff | Planned |
| 14.2, 14.5 | ATT-02: Attendance; PWA — Offline attendance with idempotency keys; conflicts flagged for authorized review (no last-write-wins) | 19, 30 | laravel-backend-engineer | Laravel, Livewire, Pest | Conflict flagging tests | Planned |
| 10.4, 10.4.1-10.4.2, 9.11.2, 9.11.7 | ASM-01: Grade Submission; Examinations — Two grade record types only: (A) one final subject grade per student per configured period, (B) semester final… | 20 | academic-rules-specialist | Expression parser, Pest | Model tests: exactly two record types; exam not a period; semester result not writable | Planned |
| 10.4.3 | ASM-02: Grading Management — School-configurable semester and annual formulas (not presets) configured at onboarding by school or AfroLandT… | 20 | academic-rules-specialist | Expression parser, Pest | Formula examples School A/B evaluated by engine; golden tests from fixtures (Table 36 averages are not golden data, N4); approval-before-activation test; lock test | Planned |
| 10.4.6 | ASM-03: Grade Workflow — Grade statuses Draft/Submitted/Reviewed/Finalized/Correction Requested/Authorized Correction; corrections reco… | 20 | academic-rules-specialist | Expression parser, Pest | Status machine tests | Planned |
| 10.4.11, D-50 | ASM-04: Assessment Components — Assessment Components (activatable): school defines components per level and subject group (max mark, weight, … | 20 | academic-rules-specialist | Expression parser, Pest | Component formula tests | Planned |
| 10.4.12, D-38 | ASM-05: Descriptive Assessment — Descriptive assessment per level: descriptor scales, domains, comments; descriptive report card template; prom… | 20 | academic-rules-specialist | Expression parser, Pest | Mixed numeric/descriptive school test | Planned |
| 10.4, 22, 10.4.8 | ASM-06: Grading Management — Grading Management scales: grade scales, grade boundaries and remark bands per level (school-configured, no Li… | 20 | academic-rules-specialist | Expression parser, Pest | Boundary mapping tests; per-level scale test | Planned |
| 10.4, 21 | ASM-07: Examination Management — Examination Management: schedule the Semester Final Examination per class/subject (uses timetable and class-su… | 20 | academic-rules-specialist | Expression parser, Pest | Exam schedule tests; exam entry linked to final_examinations entity | Planned |
| 10.4.4 | RES-01: Results & Grade Sheets — Exactly three grade sheets: Master (Year→Class→Subject, class-wide), Periodic (Year→Class, one cumulative per-… | 21 | academic-rules-specialist | PDF renderer, Pest | Golden data tests per sheet from fixtures (not Table 36 averages, N4); cumulative population test; no manual yearly average; arch test: three types | Planned |
| 10.3.1, 10.4.4, 21 | RES-02: Results & Grade Sheets — Grade-sheet access = role permission AND assignment scope: subject teacher own subjects (Master only); sponsor… | 21 | academic-rules-specialist | PDF renderer, Pest | Access matrix tests | Planned |
| 10.4.5 | RES-03: Results — Ranking: system-calculated, never manual; class scope by default on finalized results only; Periodic shows cur… | 21 | academic-rules-specialist | PDF renderer, Pest | Tie-handling tests | Planned |
| 10.4.9 | RES-04: Grade Change Alerts — Grade change records (append-only) and alerts for changes after Draft; fields per Table 40 incl. dependent rec… | 21 | academic-rules-specialist | PDF renderer, Pest | No-duplicate notification tests; failure-isolation tests | Planned |
| 10.4.8 | PRO-01: Promotion Rules — Configurable promotion rules per level/class and year (pass marks overridable by level/class/subject, core/opt… | 22 | academic-rules-specialist | Pest | Illustrative rule set test; first-match ordering | Planned |
| 10.4.8 | PRO-02: Promotion — Vacation school: separate auditable result type linked to the yearly subject result, never overwrites it; re-e… | 22 | academic-rules-specialist | Pest | Vacation school tests | Planned |
| 10.4.13 | PRO-03: Promotion Engine — Simulation (writes nothing), bulk approval, overrides with reason, configurable approval steps, history across… | 22 | academic-rules-specialist | Pest | Simulation no-write test | Planned |
| 10.4.8, 10.2 | PRO-04: Promotion — Approved outcomes (calculated proposals until class list approved by authorized role; overrides with mandatory… | 22 | academic-rules-specialist | Pest | Override retains calculated outcome; approved outcome creates next-year enrollment proposal | Planned |
| 10.4.10 | GRD-01: Graduation Management — Graduation: school designates graduating classes (e.g. K-II, Grade 12); requirements per class (Graduated outc… | 22 | academic-rules-specialist | Pest | Eligibility tests per requirement; override audit; roster/billing exclusion; K-II continuation | Planned |
| 12.1-12.4 | NOT-01: Notification Engine — Central Notification Engine (template resolution, channel selection, per-channel queues, delivery status track… | 18 | integrations-notification-engineer | Redis queues, Mailpit, fake SMS adapter | Engine contract tests; arch test: no direct Mail/SMS use in modules; failure-does-not-roll-back test | Planned |
| 12.3, 12.4, D-28 | NOT-02: Notification Engine; SMS adapter — SMS capabilities (individual, bulk, class, grade/level, parent/teacher/staff/school-wide, emergency (highest p… | 18, 29, 40 | integrations-notification-engineer | Redis queues, Mailpit, fake SMS adapter | Fake adapter + contract tests | Planned |
| 12.6 | NOT-03: Notification Engine — Version 1.3 notification additions: governance (received, returned, overdue, approved, rejected, consolidation… | 08, 16, 18, 26, 31, 32, 33, 34, 35 | laravel-backend-engineer | Laravel, Redis cache, Pest | Per-event notification tests in each owning prompt; governance SMS charged to platform allocation test | Planned |
| 12.5, D-29 | SMS-01: SMS Credit Allocation — Central append-only per-school SMS credit ledger (plan allocation automatic each billing cycle where the plan … | 18 | integrations-notification-engineer | Redis queues, Mailpit, fake SMS adapter | Ledger invariant tests; enum has no expiry type; append-only (update/delete refused) | Planned |
| 12.5 | SMS-02: SMS Credit Allocation — Before any SMS job is queued: cost = segments (160 GSM-7 / 70 Unicode) x recipients, reserved atomically so pa… | 18 | integrations-notification-engineer | Redis queues, Mailpit, fake SMS adapter | Parallel worker overspend test | Planned |
| 12.5, D-31 | SMS-03: SMS Credit Allocation — Emergency allowance 500 credits/school/academic term (central config set by platform admins; per-term limit re… | 18 | integrations-notification-engineer | Redis queues, Mailpit, fake SMS adapter | Recovery & carry-forward tests; allowance renews next term; non-emergency send blocked at balance <= 0; emergency beyond allowance refused | Planned |
| 12.5, D-30, D-32 | SMS-04: SMS Credit Allocation — Refund policy: auto for pre-acceptance failures; post-acceptance per Orange agreement (EV; manual goodwill mea… | 18, 40 | integrations-notification-engineer | Redis queues, Mailpit, fake SMS adapter | Refund classification tests | Planned |
| 12.5 | SMS-05: SMS Credit Allocation — Platform view: balances/consumption all schools filterable by county/district/module/date, low-balance & unusu… | 18, 37 | integrations-notification-engineer | Redis queues, Mailpit, fake SMS adapter | View scope tests | Planned |
| 10.6, 10.6.7 | FIN-01: School Finance — Fee structures/items (by class, term, one-off; per-item currency; per-period items reference academic periods)… | 23 | financial-integrity-specialist | Pest, bcmath/brick-money | Invoice/payment/receipt tests; money as integer/decimal never float; no Mobile Money for school fees | Planned |
| 10.6.1 | FIN-02: Financial Categories — Financial categories (starter list renamable/extendable) with per-item treatments (none, %, fixed, waiver, rep… | 23 | financial-integrity-specialist | Pest, bcmath/brick-money | Isolation test: no academic dependency | Planned |
| 10.6.2 | FIN-03: Currency & Exchange Rates — LRD/USD: operating currency, fee item currencies, accepted currencies, two dated non-editable rates (user, not… | 04, 23 | chief-architect | Laravel, MySQL, Pest arch tests | Rate immutability and conversion tests | Planned |
| 10.6.3, D-40 | FIN-04: Document Financial Holds — Document financial holds: per document type (5 types, all off), school compliance confirmation recorded, holds… | 27 | laravel-backend-engineer | PDF renderer, SHA-256, Pest | Gate tests; transfer-never-blocked test | Planned |
| 10.6.4, 11.10 | FIN-05: Budgeting — Budgets: annual, department and fund budgets with lines by expense category in a stated currency; Draft→Submit… | 24 | financial-integrity-specialist | Pest | Budget state machine; versioning; over-budget block/second-approval setting tests | Planned |
| 10.6.5 | FIN-06: Fund Management — School funds (general/designated/restricted) with source, amount/currency/date/account, restrictions/condition… | 24 | financial-integrity-specialist | Pest | Restricted fund tests | Planned |
| 10.6.6, D-56 | FIN-07: Accounting Foundation — Practical accounting (D-56): cash and bank accounts per currency, cashbook, receivables from billing, payables… | 24 | financial-integrity-specialist | Pest | Balanced posting invariant test | Planned |
| 10.6.8, D-71, 21.1, 33.7 | FIN-08: Accounting Foundation — Manual 'AfroLandTech Platform Subscription Payment' expenditure line: dedicated category, no income option, ev… | 24 | financial-integrity-specialist | Pest | No-income-category test; duplicate test; no-ledger-write test | Planned |
| 10.6.4, 11.10, 21.1 | FIN-09: Procurement — Procurement workflow: purchase request → approval → purchase order (commitment) → goods received → supplier bi… | 24 | financial-integrity-specialist | Pest | Workflow state tests; supplier detail visibility test | Planned |
| 10.6.4, 18.5, D-60 | FIN-10: Expenditure Management — Expenditure payment authorization: preparer and a different approver (maker-checker) above a school-configured… | 24 | financial-integrity-specialist | Pest | Threshold tests; same-user approval refused | Planned |
| 10.6.6, D-56, 20 | FIN-11: Accounting Foundation — Bank reconciliation against statements entered manually or imported as CSV (column mapping), matching to cashb… | 24 | financial-integrity-specialist | Pest | CSV import/matching tests; D-71 line appears in reconciliation | Planned |
| 11.8 | PAY-01: Staff Payroll — Payroll (activated): salary structures (scales or individual), allowance types, advances with repayment schedu… | 25 | laravel-backend-engineer | Pest, PDF renderer | Gross-to-net tests; lock tests; correction-in-later-period test; no auto attendance deduction | Planned |
| 11.8, 26.2 | PAY-02: Staff Payroll — School-configured deduction rules (name, fixed in currency or % of base, applies to staff/categories, effectiv… | 25 | laravel-backend-engineer | Pest, PDF renderer | Deduction calculation tests; wording test; audit test; locked period unchanged | Planned |
| 11.8, 16.2, D-61 | PAY-03: Staff Payroll — Payroll access: separate payroll permission set not included in Finance or School Admin roles unless granted; … | 25 | laravel-backend-engineer | Pest, PDF renderer | Permission matrix tests; own-payslip-only test; aggregation exclusion test | Planned |
| 13.1, 13.13, D-09 | SUB-01: Subscription Billing — Separate AfroLandTech subscription billing in the central ledger (D-09): separate DB structures, accounting lo… | 26 | financial-integrity-specialist | Pest, fake MoMo adapter | Architecture test: no school-account writes | Planned |
| 13.6, 13.12, D-67 | SUB-02: Subscription Billing — Billing-period snapshot of students Active on snapshot date (D-67) stored at start of each run; one charge per… | 26 | financial-integrity-specialist | Pest, fake MoMo adapter | Snapshot immutability tests | Planned |
| 13.5, 13.6, 26.0, D-34, D-35 | SUB-03: Subscription Billing — Centrally configurable rate, currency, frequency, billing period dates, eligibility, discounts, penalties, pla… | 26 | financial-integrity-specialist | Pest, fake MoMo adapter | No-rate-no-billing test | Planned |
| 13.7, D-68 | SUB-04: Allocation engine — Individual payment (student, parent/guardian or authorized school representative, tied to student/school/perio… | 26 | financial-integrity-specialist | Pest, fake MoMo adapter | Deterministic allocation property tests | Planned |
| 13.2, 13.3, 13.11, D-33 | SUB-05: Mobile Money Service — Payment statuses Pending/Successful/Failed/Reversed/Refunded/Partially Allocated; payment requests for outstan… | 26 | financial-integrity-specialist | Pest, fake MoMo adapter | Reference-alone-never-confirms test; second-approver-above-threshold test; duplicate provider reference rejected | Planned |
| 13.2, 13.4, 13.10, D-33 | SUB-06: Mobile Money Service — Provider-agnostic MobileMoney adapter (initiate, status, webhook, statement) for Orange Money, Lonestar Cell M… | 26, 40 | financial-integrity-specialist | Pest, fake MoMo adapter | Contract tests with fake adapter | Planned |
| 13.9, 13.13 | SUB-07: Subscription sync — 'AfroLandTech Platform Subscription' area separate from school fees/accounts: read-only synchronized copy in S… | 26, 29 | financial-integrity-specialist | Pest, fake MoMo adapter | Sync idempotency; parent scope tests | Planned |
| 13.5 | SUB-08: Subscription Control — Per-school subscription control independent of other schools: activate, suspend/restrict for non-payment per s… | 05, 26 | multi-tenancy-specialist | MySQL, Redis, Pest | Suspension scope tests | Planned |
| 13.2, 13.7, 13.8, 13.11, 33.7, D-68 | SUB-09: Subscription Billing — Unallocated and unmatched funds: excess or unmatched money held with own status, linked to payment, payer and … | 26 | financial-integrity-specialist | Pest, fake MoMo adapter | Excess -> unallocated property test; no auto-application; report lists all unallocated | Planned |
| 13.2, 13.11, 13.12, 18.5, D-60 | SUB-10: Subscription Billing — Refunds, reversals, adjustments and credits as controlled, audited operations: maker-checker for refunds and r… | 26, 38 | financial-integrity-specialist | Pest, fake MoMo adapter | Self-approval rejected; reversal creates contra record; originals unchanged | Planned |
| 13.2, 13.3, 13.10, 13.11 | SUB-11: Mobile Money Service — Receipts, settlement and reconciliation: AfroLandTech official receipt only after independent verification; do… | 26 | financial-integrity-specialist | Pest, fake MoMo adapter | Receipt blocked while Pending; statement import matching; settlement record test | Planned |
| 13.8, 9.10.4, 9.10.6, 26.2 | SUB-12: Subscription Billing — Central authoritative subscription records per school (billing info, periods/rates, snapshots, charges, totals… | 13, 26 | multi-tenancy-specialist | Scheduler, queues, encryption tooling, Pest | Per-school/per-student balance report; deletion of tenant leaves subscription records | Planned |
| 10.4.10 | DOC-01: Academic Documents — Document template engine: one or more versioned templates per document type (layout, logo/crest, colours, lett… | 27 | laravel-backend-engineer | PDF renderer, SHA-256, Pest | Template versioning tests; template version stored on issue | Planned |
| 10.4.10 | DOC-02: Issued Document Registry — Issued Document Registry: number, type, student, issue date, issuer and approver, template version, stored PDF… | 27 | laravel-backend-engineer | PDF renderer, SHA-256, Pest | Checksum/immutability tests | Planned |
| 10.4.10 | DOC-03: Academic Documents — Expanded document set per Table 41/42 with data source and default approval: report cards, transcript (finaliz… | 27 | laravel-backend-engineer | PDF renderer, SHA-256, Pest | Per-type generation from its data source; transcript only from finalized data; type activation per school | Planned |
| 10.4.10, 16.2 | DOC-04: Academic Documents — Signatories: titles and signature images per school with effective dates so documents carry the signatory in o… | 27 | laravel-backend-engineer | PDF renderer, SHA-256, Pest | Effective-date selection test; direct download denied test | Planned |
| 10.4.10 | DOC-05: Academic Documents — Document numbering: school-configured pattern per type (prefix, type code, year, running sequence), unique wit… | 27 | laravel-backend-engineer | PDF renderer, SHA-256, Pest | Numbering concurrency test; no offline assignment; void retained | Planned |
| 10.4.10, 18.5, D-60 | DOC-06: Academic Documents — Issuance approvals: authorized role for any formal document; default approvers per Table 42; maker-checker for… | 27 | laravel-backend-engineer | PDF renderer, SHA-256, Pest | Same-user approval refused; batch job tenant context test | Planned |
| 15.8, 9.2.1, 10.4.10, 9.10.6, D-51, D-26 | VER-01: Public Verification — Central document verification index (D-51): one-way hashes of verification code and document number, type, iss… | 27 | laravel-backend-engineer | PDF renderer, SHA-256, Pest | Schema test: index columns equal allowed list; survives tenant deletion | Planned |
| 15.4.2-15.4.3, D-43, D-44 | VER-02: Document Portal — Graduate/transferred document portal: eligibility Graduated or Transferred Out status, Issued documents of sch… | 27 | laravel-backend-engineer | PDF renderer, SHA-256, Pest | Sign-in with all factors; use limit/expiry/revoke; PIN never in SMS payload; brute-force lockout; hold blocks download only | Planned |
| 15.4, 15.4.1, 15.8, 9.10.6, D-26 | VER-03: Public Verification — Public verification pages: school-site page (tenant from domain/subdomain, reads only that school's Issued Doc… | 27 | laravel-backend-engineer | PDF renderer, SHA-256, Pest | Output field whitelist tests on both pages; offboarded school result; no download route | Planned |
| 15.4.3, 15.8, 18.6, 18.5 | VER-04: Public Verification; Security — Anti-guessing for verification and portal endpoints: verification codes >=16 chars from unambiguous alphabet, … | 27, 42 | laravel-backend-engineer | PDF renderer, SHA-256, Pest | Brute-force delay/lockout/challenge tests; identical-message test; enumeration alert test; entropy/format test | Planned |
| 10.9, 10.9.1 | TRF-01: Student Transfer Management — Transfer out: request (student, reason, on-platform destination from directory or named off-platform school), … | 28 | multi-tenancy-specialist | Pest | Workflow state tests; record read-only after transfer | Planned |
| 10.9.5 | TRF-02: Transfer Verification Service — Transfer Verification Service: code + DOB, hash lookup, checks valid/unexpired/not revoked/completed and conse… | 28 | multi-tenancy-specialist | Pest | Cross-tenant single-record tests | Planned |
| 10.9.6, 10.9.8 | TRF-03: Student Transfer Management — Off-platform: transfer out via certificate/transcript verifiable on public page; manual transfer-in record (sc… | 28 | multi-tenancy-specialist | Pest | Lifecycle tests | Planned |
| 15.9, D-57 | TRF-04: Public Services — Public transfer status: transfer reference + learner date of birth (D-57); status, school names and last updat… | 28 | multi-tenancy-specialist | Pest | Enumeration tests | Planned |
| 10.9.2, 11.12 | TRF-05: Student Transfer Management — Transfer packet (platform-standard contents): identification incl. guardian(s), admission/enrollment history, … | 28 | multi-tenancy-specialist | Pest | Packet content and exclusion tests; snapshot immutability test | Planned |
| 10.9.4 | TRF-06: Student Transfer Management — Consent: guardian for minors, student if adult (age from DOB on record; age-of-majority value see new question… | 28 | multi-tenancy-specialist | Pest | Minor/adult consent tests; withdrawal revokes code | Planned |
| 10.9.3, D-27 | TRF-07: Student Transfer Management — Transfer codes: unique random high-entropy with check character (e.g. TRF-xxxx-xxxx-xxxx), never derived from … | 28 | multi-tenancy-specialist | Pest | Entropy/check-char tests; expiry; reuse refused; renewal invalidates old | Planned |
| 10.9.7 | TRF-08: Student Transfer Management — Financial clearance checklist item recorded on every transfer (balance/status/confirmation into packet), never… | 28 | multi-tenancy-specialist | Pest | Outstanding balance does not block; permission matrix; report tests | Planned |
| 10.7 | COM-01: Notice Board — Notice Board: school-wide or class-specific posted notices (distinct from memos and chat), notifications on po… | 29 | livewire-frontend-engineer | Pest, Playwright | Audience scoping tests (class vs school-wide) | Planned |
| 10.7.1 | COM-02: Internal Memos — Internal memos: auto reference from school pattern (unique, never reused); From incl. 'on behalf of' Principal… | 29 | livewire-frontend-engineer | Pest, Playwright | Memo lifecycle tests | Planned |
| 10.7 | COM-03: Internal Chat — Internal Chat: direct and group messaging between staff; staff-parent messaging only where enabled; notificati… | 29 | livewire-frontend-engineer | Pest, Playwright | Membership/scope tests; staff-parent disabled by default | Planned |
| 10.7, 12 | COM-04: Communication — Notifications inbox (in-app/push, read/unread) and Email as supplementary channel through the Notification Eng… | 18, 29 | integrations-notification-engineer | Redis queues, Mailpit, fake SMS adapter | Inbox state tests; email via engine only | Planned |
| 10.7, 12.3, 12.5 | COM-05: Communication (SMS) — School SMS sending UI through the Notification Engine (individual, bulk, class, grade, parents, staff, school-… | 18, 29 | integrations-notification-engineer | Redis queues, Mailpit, fake SMS adapter | Send-time refusal on insufficient credits; feature-state test | Planned |
| 10.8 | POR-01: Portals — Teacher Portal (classes, marks entry, attendance, homework, memos, own payslips where Payroll enabled), Studen… | 29 | livewire-frontend-engineer | Pest, Playwright | Portal scope tests | Planned |
| 10.8 | POR-02: Homework — Homework: simple assignment register (creation, due date, submission tracking, optional marking) for schools w… | 29 | livewire-frontend-engineer | Pest, Playwright | Register tests; switch to OLL assignments when active | Planned |
| 14.1 | PWA-01: PWA platform — PWA: installable, service worker, app shell, offline fallback, caching, secure local storage, network detectio… | 30 | pwa-offline-specialist | Workbox or hand-written SW, IndexedDB + WebCrypto, Playwright | Lighthouse/PWA tests | Planned |
| 14.3, 14.3.1, 14.3.2, 14.3.3, 14.3.4 | PWA-02: Offline grade entry — Offline grade entry reference pattern: only for previously synced class/subject/student/period data; local sav… | 20, 30 | academic-rules-specialist | Expression parser, Pest | Conflict/idempotency tests | Planned |
| 14.4, 14.4.1, 14.4.2, 14.4.3, 14.4.4 | PWA-03: Offline registration — Offline student registration: 'register students offline' permission on registered non-blocked device; prior s… | 30 | pwa-offline-specialist | Workbox or hand-written SW, IndexedDB + WebCrypto, Playwright | Duplicate-hold and revoke tests | Planned |
| 14.2, 14.7 | PWA-04: PWA platform — Offline scope limited to 14.2/14.7 functions (attendance, period grades, registration, homework view/drafts, c… | 30, 31, 34, 35 | pwa-offline-specialist | Workbox or hand-written SW, IndexedDB + WebCrypto, Playwright | Online-only enforcement tests | Planned |
| 14.6, 14.6.1, 14.6.3, D-41, D-42 | DEV-01: Device Management — Device block/revoke: Blocked (temporary, sessions and sync credentials rejected, reversible) and Revoked (inst… | 30 | pwa-offline-specialist | Workbox or hand-written SW, IndexedDB + WebCrypto, Playwright | Block/revoke tests; anonymization job test | Planned |
| 14.6.2, 17 | DEV-02: Device Management — Platform installation statistics: installations and active devices (7/30 days) platform-wide and by school, co… | 30, 37 | pwa-offline-specialist | Workbox or hand-written SW, IndexedDB + WebCrypto, Playwright | Statistics computed from fixture registry; inactivity threshold test; no school data in payload | Planned |
| 10.11, 10.11.1, 10.11.3 | OLL-01: Online Learning — Lightweight learning (default mode): lessons by year/class/subject/topic/student group with draft, publish, sc… | 31 | laravel-backend-engineer | ClamAV, signed URLs, Pest | Lesson lifecycle tests; access by class membership; feature-state test | Planned |
| 10.11.4, D-63 | OLL-02: Online Learning; File storage — File rules: formats, validation, malware scan/quarantine, file storage not MySQL, signed short-lived URLs, quo… | 31 | laravel-backend-engineer | ClamAV, signed URLs, Pest | Upload validation & URL expiry tests | Planned |
| 10.11.13, 8.7 | OLL-03: Feature Management — Online Learning and Live Classroom separate catalog entries; Live depends on Online Learning; deactivation pre… | 31 | laravel-backend-engineer | ClamAV, signed URLs, Pest | Dependency test | Planned |
| 10.11.5, 10.4.11 | OLL-04: Online Learning — Assignments (instructions, materials, open/deadline dates, accepted formats, missing/late view, grade, feedbac… | 31 | laravel-backend-engineer | ClamAV, signed URLs, Pest | Duplicate submission test; time limit server-enforced; no automatic grade import | Planned |
| 10.11.6 | OLL-05: Online Learning — Text discussions with teacher moderation and content reporting; tracked activities (lesson opened/completed, r… | 31 | laravel-backend-engineer | ClamAV, signed URLs, Pest | Batched progress test; moderation tests | Planned |
| 10.11.3 | OLL-06: Online Learning — Teacher, student and school administrator dashboards per Table 57, reusing platform reports | 31 | laravel-backend-engineer | ClamAV, signed URLs, Pest | Dashboard content/scope tests | Planned |
| 10.11.11, 10.11.15, D-65 | OLL-07: Online Learning — Learning records (lessons, materials metadata, discussions, assignments, submissions, quizzes, attempts, live-… | 31 | laravel-backend-engineer | ClamAV, signed URLs, Pest | Isolation tests for files, URLs, tokens; schema placement test | Planned |
| 10.11.10, 14.7 | OLL-08: Online Learning; PWA — Low-bandwidth behaviour: audio-first, lazy loading, click-to-play, minimal background requests; authorized cac… | 30, 31 | pwa-offline-specialist | Workbox or hand-written SW, IndexedDB + WebCrypto, Playwright | Offline queue/sync tests; Playwright low-bandwidth profile | Planned |
| 10.11.14 | OLL-09: Online Learning; Infrastructure — Acceptance: lesson access, upload/download, playback, session authorization, concurrency, isolation, submissio… | 31, 32, 39 | laravel-backend-engineer | ClamAV, signed URLs, Pest | Combined load test (k6) with CPU/RAM/disk/DB/queue/response monitoring | Planned |
| 10.11.7-10.11.9, D-53, D-54 | LIV-01: Live Virtual Classroom — Jitsi Meet starting engine (D-53) self-hosted on separate server always (D-54) behind LiveMediaProvider (creat… | 32 | integrations-notification-engineer | Jitsi Meet (separate server), JWT, k6 | Provider boundary contract tests with fake adapter; config audit; never deployed on main VPS check | Planned |
| 10.11.12, D-55, 18.7 | LIV-02: Live Virtual Classroom — Recording policy: off by default, never public; school admin enables after recording policy/consent approach; … | 32 | integrations-notification-engineer | Jitsi Meet (separate server), JWT, k6 | Recording-disabled-in-production test | Planned |
| 10.11.9, 19.2 | LIV-03: Live Virtual Classroom — Capacity protection: hard cap on concurrent rooms/participants set from load test, automatic refusal above cap… | 32, 39 | integrations-notification-engineer | Jitsi Meet (separate server), JWT, k6 | Cap refusal test; trigger alerts wired | Planned |
| 10.11.8, 10.11.12 | LIV-04: Live Virtual Classroom — Session workflow: teacher schedules; Laravel validates school/teacher/class/subject/feature/permission; ungues… | 32 | integrations-notification-engineer | Jitsi Meet (separate server), JWT, k6 | Token scope/expiry tests; cross-school join refused; webhook attendance tests | Planned |
| 15.1-15.3 | PUB-01: School Public Website — School website builder (not a generic CMS): enable/disable, rename, reorder pages (Home always present), edit … | 33 | livewire-frontend-engineer | Lighthouse, Playwright | Page config tests | Planned |
| 15.5 | PUB-02: Central Public Website — Central public website: directory and search, school profiles, county/district listings, categories and levels… | 33 | livewire-frontend-engineer | Lighthouse, Playwright | Lighthouse low-bandwidth test | Planned |
| 15.6, 8.8.1 | PUB-03: Public Directory & Map — Public directory: search/filter by name, code, county, district, level, category; list view always available; … | 33 | livewire-frontend-engineer | Lighthouse, Playwright | Publication-store-only read test | Planned |
| 15.7 | PUB-04: Public Onboarding — Public onboarding: pages on how to join, required information/documents, AfroLandTech-defined requirements, pr… | 33 | livewire-frontend-engineer | Lighthouse, Playwright | Rate-limit and no-tenant tests | Planned |
| 27 Phase 0, 15.10 | PUB-05: Publication store — Publication store skeleton: public pages read only approved records | 04, 33 | chief-architect | Laravel, MySQL, Pest arch tests | Read-only path test | Planned |
| 15.2, 15.3 | PUB-06: School Public Website — Standard school-site pages per Table 82: Home (always present: hero, announcements, welcome, principal message… | 33 | livewire-frontend-engineer | Lighthouse, Playwright | Page set test: Home cannot be disabled; Verify Documents only when school issues documents | Planned |
| 15.6, 8.4.1, 29.C | PUB-07: Public Directory — Directory profile moderation: school edits a draft; AfroLandTech moderation approves, returns with comments or… | 33 | livewire-frontend-engineer | Lighthouse, Playwright | Moderation state tests; unapproved draft never rendered; unpublish test | Planned |
| 15.10, 18.6 | PUB-08: Publication store — Publication classes per Table 83: public information only once approved; school-private, student-private (exce… | 04, 33 | chief-architect | Laravel, MySQL, Pest arch tests | Arch test public controllers use PublicationReader only; class matrix test; publication audit test | Planned |
| 8.6.2 | RPT-01: Governance Reporting — Versioned report definitions (indicators with calculation rule and source module, period, due date, computed v… | 34 | reporting-governance-specialist | Pest, PDF/XLSX export | Definition versioning test | Planned |
| 8.6.3 | RPT-02: Governance Reporting — Report workflow, same model at every level: Draft (prepare permission) -> Submitted (Principal or delegate rec… | 34 | reporting-governance-specialist | Pest, PDF/XLSX export | Transition matrix test (who may set each status); mandatory reasons; no figure edit by reviewers; version linkage; overdue flag | Planned |
| 17.3, D-59 | RPT-03: Aggregation & Suppression — Tenant-scoped aggregation jobs per school (scheduled and on report preparation) compute only defined indicator… | 34, 37 | reporting-governance-specialist | Pest, PDF/XLSX export | Suppression property tests incl. subtraction/filter attacks | Planned |
| 8.6.6, D-58 | RPT-04: Governance privacy — Named-record grant register (D-58): approved by authorized AfroLandTech platform role at education authority's… | 34 | reporting-governance-specialist | Pest, PDF/XLSX export | Expiry auto-revoke test | Planned |
| 8.6.1, D-70 | RPT-05: Governance — Ministry-level accounts only with written authorization reference; demonstration data until then (EV) | 34 | reporting-governance-specialist | Pest, PDF/XLSX export | Account creation requires reference | Planned |
| 17.1, 8.6.1, 30.2 | RPT-06: Governance dashboards — Multi-level dashboards from snapshots: Principal reporting (own school compliance), DEO, County, Ministry/Nati… | 34 | reporting-governance-specialist | Pest, PDF/XLSX export | Scope tests per level; finance-above-school test | Planned |
| 17, 8.5 | RPT-07: Reporting service — Report catalogue per 17 Table 87 (school module reports incl. grade change, holds, promotion/vacation, graduat… | 18, 19, 21, 22, 23, 24, 25, 26, 27, 28, 29, 30, 35, 36, 37 | integrations-notification-engineer | Redis queues, Mailpit, fake SMS adapter | Report coverage checklist | Planned |
| 8.8.1, 11.13 | RPT-08: Governance; Inspection — Governance maps within scope; inspection & supervision module | 14, 34, 36 | laravel-backend-engineer | TileServer GL, MapLibre GL JS, Nginx, Trivy | Scope tests | Planned |
| 8.6.1, 8.6.3 | RPT-09: Governance Reporting — Consolidation: district and county consolidated reports built only from approved lower-level reports and keep … | 34 | reporting-governance-specialist | Pest, PDF/XLSX export | Consolidation uses only Approved reports; links preserved; source unchanged | Planned |
| 8.6.1, 8.4.1, 15.5, 17.2, 29.C | RPT-10: Governance; Public website — Statistics publication: Ministry-level users approve aggregated statistics for publication; AfroLandTech publi… | 33, 34 | livewire-frontend-engineer | Lighthouse, Playwright | Unapproved statistic never public; labels present; suppression on public page | Planned |
| 8.6.4, 8.6.1 | RPT-11: Governance Reporting — Reports keep the identity of the officer who acted after reassignment; unfilled assignments flagged to AfroLan… | 34 | reporting-governance-specialist | Pest, PDF/XLSX export | Reassignment keeps actor history; compliance counts | Planned |
| 17.2, 15.5 | RPT-12: Governance Reporting — Indicator definitions and data quality: each indicator has source module, calculation rule, reporting period, … | 34 | reporting-governance-specialist | Pest, PDF/XLSX export | Label computation tests; coverage statement present on every governance/public view | Planned |
| 17.4 | RPT-13: Reporting service — Report outputs: PDF, XLSX and print for reports; exports above school level aggregates only with D-59 suppress… | 04, 34, 37 | chief-architect | Laravel, MySQL, Pest arch tests | Export header tests; every 17.4 family in catalogue test | Planned |
| 11.1 | EXT-01: Library — Library: book catalog, members (enrolled students/active staff), borrow/return/renew, overdue tracking; option… | 35 | laravel-backend-engineer | Pest, PDF renderer | Loan workflow; overdue job; feature-state tests | Planned |
| 11.2 | EXT-02: Hostel — Hostel: room/bed inventory, allocation, occupancy, incident/log notes; optional visitor log, check-in/out; con… | 35 | laravel-backend-engineer | Pest, PDF renderer | Feature tests | Planned |
| 11.3 | EXT-03: Transportation — Transportation: vehicles, drivers, routes/stops, assignments with capacity, trips & offline boarding marks, fe… | 35 | laravel-backend-engineer | Pest, PDF renderer | Capacity & offline conflict tests | Planned |
| 11.4 | EXT-04: Inventory — Inventory: item catalog, stock in/out, basic asset register, low-stock indication and alert; optional deprecia… | 35 | laravel-backend-engineer | Pest, PDF renderer | Feature tests | Planned |
| 11.7 | EXT-05: Student ID Cards — Student ID cards: versioned designer with elements bound to record/custom fields, CR80 front/back PDF (separat… | 35 | laravel-backend-engineer | Pest, PDF renderer | PDF dimension tests | Planned |
| 11.12 | EXT-06: Student Welfare & Safeguarding — Student Welfare & Safeguarding: cases and referrals, counselling notes, safeguarding concerns, status/follow-u… | 36 | laravel-backend-engineer | Pest | Sensitive read audit tests | Planned |
| 11 intro, 11.9–11.17, 29.B | EXT-07: Feature Management; Extended operations — Extended modules are centrally activated per school with declared dependencies; a module not activated has zer… | 36 | laravel-backend-engineer | Pest | Zero-footprint test for inactive modules; dependency blocking test | Planned |
| 11.10, 21.1 | EXT-08: Procurement — Procurement as its own activatable module exposing the 10.6.4 workflow; dependencies Finance, Budgets, Invento… | 35 | laravel-backend-engineer | Pest, PDF renderer | Activation dependency tests; GRN updates stock | Planned |
| 11.5 | EXT-09: Discipline Management — Discipline: incident logging, category/severity, action, case status; optional escalation for repeats; school … | 36 | laravel-backend-engineer | Pest | Access denial tests; read audit | Planned |
| 11.6 | EXT-10: School Clinic / Health — Clinic/Health: health profile (allergies, conditions, emergency contact), visit/incident log, optional medicat… | 36 | laravel-backend-engineer | Pest | Access/read-audit tests; packet exclusion | Planned |
| 11.9 | EXT-11: School Infrastructure — Infrastructure & Facilities: buildings, classrooms (capacity, condition), labs/equipment, water, sanitation, e… | 36 | laravel-backend-engineer | Pest | Feature tests; aggregate-only export | Planned |
| 11.11 | EXT-12: School Feeding — School Feeding: feeding days, meals served, beneficiaries (restricted list), food stock in/used, feeding fund,… | 36 | laravel-backend-engineer | Pest | Restriction tests; stock/fund links | Planned |
| 11.13, 8.6 | EXT-13: School Inspection & Supervision — Inspection & Supervision: visits by governance users within geographic scope or internal supervisors; checklis… | 36 | laravel-backend-engineer | Pest | Scope tests; visibility tests | Planned |
| 11.14 | EXT-14: School Grants Management — Grants: applications, awards, conditions, tranches, budget, spending against grant, donor reports; restricted … | 36 | laravel-backend-engineer | Pest | Restricted spending tests | Planned |
| 11.15 | EXT-15: Alumni Management — Alumni: records from graduates and leavers with recorded contact consent; events, communications, contribution… | 36 | laravel-backend-engineer | Pest | No-consent-no-contact test | Planned |
| 11.16 | EXT-16: Extracurricular Activities — Extracurricular & Sports: clubs, teams, memberships, events, fixtures/results, achievements published only wit… | 36 | laravel-backend-engineer | Pest | Consent-gated publication test | Planned |
| 11.17 | EXT-17: Career & Guidance — Career & Guidance: sessions, career interests, subject-choice advice, post-school destinations; notes restrict… | 36 | laravel-backend-engineer | Pest | Access tests | Planned |
| 19.1, D-45, D-46, D-47 | EXP-01: Tenant Database Export — Tenant DB export pipeline: one school per export, optional files, queued, encrypted, checksummed, single-use s… | 11, 13 | infrastructure-dr-engineer | mysqldump/mysqlbinlog, restic or equivalent, monitoring stack | Single-tenant scope test; approval test | Planned |
| 19, 19.2.2, 19.3, D-36 | BAK-01: Backup & Recovery — Platform-run backups: nightly full logical per DB; binlogs off-server every 15 min; file storage nightly incre… | 11, 39, 43 | infrastructure-dr-engineer | mysqldump/mysqlbinlog, restic or equivalent, monitoring stack | Restore within RTO test | Planned |
| 19.3 | BAK-02: Backup & Recovery — Restore testing: monthly random school restore; quarterly full drill; recorded results; single-school restore … | 11, 39 | infrastructure-dr-engineer | mysqldump/mysqlbinlog, restic or equivalent, monitoring stack | Restore drills; other schools unaffected | Planned |
| 9.6, 19.2.1-19.2.2, D-05, D-54 | INF-01: Infrastructure — KVM 4 workload placement: Nginx/TLS, PHP-FPM, MySQL (central+schools), Redis, Supervisor queues (notifications… | 11, 43 | infrastructure-dr-engineer | mysqldump/mysqlbinlog, restic or equivalent, monitoring stack | Provisioning verification checklist | Planned |
| 19.2.3-19.2.5 | INF-02: Infrastructure — Storage allocation plan, disk alerts 70/85%, monitoring signals, separation triggers documented and alerting | 11, 39 | infrastructure-dr-engineer | mysqldump/mysqlbinlog, restic or equivalent, monitoring stack | Alert tests | Planned |
| 19.4, D-37 | INF-03: Operations — 99.5% monthly internal availability target; maintenance outside school hours | 39, 43 | infrastructure-dr-engineer | k6, monitoring stack, backup tooling | Uptime monitoring report | Planned |
| 19.2.4, 23, 24, 24.1 | INF-04: Performance — Performance targets benchmarked (page <3s, server <1s on 3G); dashboards from snapshots; heavy work queued; pr… | 39, 41 | infrastructure-dr-engineer | k6, monitoring stack, backup tooling | k6 load tests | Planned |
| 9.2.1, 18.3, 27 Phase 0, 29.A.6, 33.2 | FS-01: File storage — Storage abstraction for files (local disk to object storage) with tenant-scoped paths; files retrievable only … | 04, 05 | chief-architect | Laravel, MySQL, Pest arch tests | Storage isolation tests | Planned |
| 30.1, D-06, D-64 | UI-01: UI foundation — Blade + Livewire + Tailwind + bundled Alpine; Vite; SweetAlert2; Toastr; Lucide; MapLibre maps only; no Bootst… | 00, 03, 09 | devops-container-engineer | Docker Compose, PHP, Composer, Node/Vite, Git, Pest, Pint | Dependency audit check in CI | Planned |
| 30.1-30.2 | UI-02: UI foundation — AfroLandTech component library (navigation, cards, tables w/ search/sort/filter/bulk/responsive cards, forms, … | 09 | ux-accessibility-designer | Tailwind, Livewire, Alpine, Vite, Lucide, SweetAlert2, Toastr, axe-core | Component tests | Planned |
| 5, 24, 24.1, 30.3-30.5 | UI-03: UI foundation — Beginner-first design, guided setup, plain validation, in-app help and printable role guides, confirmations af… | 09, 41, 46 | ux-accessibility-designer | Tailwind, Livewire, Alpine, Vite, Lucide, SweetAlert2, Toastr, axe-core | axe-core + Playwright mobile viewport | Planned |
| 1, 6, 20, D-01 | INT-01: Integrations — Integration boundaries per 20 (SMS, mobile money, bank CSV, web push, SMTP, tiles, live media, malware, printe… | 40 | integrations-notification-engineer | Provider sandboxes (only with agreements), ClamAV, web push | Contract tests per adapter | Planned |
| 33.6 | OPS-01: Acceptance — Must-pass list before first school (isolation, domains, feature states, concurrency, duplicates, restore, MFA,… | 41, 44 | qa-automation-engineer | Pest, Playwright, axe-core, k6 | All listed tests | Planned |
| 18.5, 23, 25, 25.1, 27 Ongoing | OPS-02: Operations — Continuous: security hardening, audit, monitoring, backup/restore tests, capacity reviews, dependency updates,… | 03, 38, 39, 46 | devops-container-engineer | GitHub Actions, Pest, Pint, Larastan, Gitleaks, Trivy, Playwright | Recurring checks | Planned |
| 7.2, 9.8, 26.2, 28, 33.4, 33.5 | OPS-03: Governance of scope — Deferred items stay disabled: full GL, GPS, second SMS provider until trigger, automated MoMo until agreements… | 43, 45, 47 | infrastructure-dr-engineer | Nginx, TLS, Supervisor, deployment scripts | Feature catalog shows gated state | Planned |
| 21, 21.1, 29.D | OPS-04: Foundations — Module dependency rules enforced; academic modules never depend on financial categories or subscription status… | 04, 08, 41 | chief-architect | Laravel, MySQL, Pest arch tests | Pest arch dependency tests | Planned |
| 33.2, 33.3 | OPS-05: Governance of scope — Foundations not changed without written AfroLandTech decision | 02, 04, 47 | project-orchestrator | Claude Code, jq, Git | Architecture tests per foundation | Planned |
| 27 | OPS-06: Acceptance — Each phase ends with an evidenced exit check | 11, 17, 22, 26, 30, 31, 32, 34, 36 | infrastructure-dr-engineer | mysqldump/mysqlbinlog, restic or equivalent, monitoring stack | Phase exit scenario tests | Planned |
| 27 Phase 7, 28, D-28 | P7-01: Phase 7 — Phase 7 by demand: advanced analytics, predictive (justified), progression analysis, advanced learning, second… | 45 | chief-architect | As required | Per feature | Planned |
| 9.3 (IMPL-REC) | IR-01: Multi-Tenant DB — Per-tenant MySQL user with privileges limited to its own schema; central app user cannot read tenant schemas e… | 05 | multi-tenancy-specialist | MySQL, Redis, Pest | Privilege test | Planned |
| 10.4.3 (IMPL-REC) | IR-02: Grading — Formula engine uses a whitelisted expression parser (no eval) with variables bound to configured periods/exams | 20 | academic-rules-specialist | Expression parser, Pest | Fuzz tests | Planned |
| 13.7, 14.3.4 (IMPL-REC) | IR-03: Foundations — Generic idempotency-key store (client key + scope + response hash) used by sync, payments, notifications | 04 | chief-architect | Laravel, MySQL, Pest arch tests | Replay tests | Planned |
| 10.11.4, 20 (IMPL-REC) | IR-04: Integrations — ClamAV container (dev/test) and host service (prod) for malware scanning behind a Scanner interface | 31, 40 | laravel-backend-engineer | ClamAV, signed URLs, Pest | EICAR test file quarantined | Planned |
| 9.2, 24 (IMPL-REC) | IR-05: Foundations — Modular monolith layout (app/Modules/<Domain>) with explicit central vs tenant model base classes and connecti… | 04 | chief-architect | Laravel, MySQL, Pest arch tests | Architecture tests (Pest arch) | Planned |
| 12.5 (IMPL-REC) | IR-06: SMS Credit Allocation — Credit reservations held in a separate reservation table (or reservation/release ledger entries) settled to co… | 18 | integrations-notification-engineer | Redis queues, Mailpit, fake SMS adapter | Reservation settles exactly once | Planned |

## Appendix — every numbered architecture section and where it is addressed

Matching is by section number appearing in a requirement source or a prompt's review list; parent sections inherit from children. `All` prompts (01, 47) review every section.

| Section | Addressed by | Prompts |
|---|---|---|
| 1. Executive Summary | direct | 01, 40 |
| 1.1 Version 1.1 Integration Summary | direct | 01 |
| 1.2 Version 1.3 Integration Summary | direct | 01 |
| 1.3 Version 1.4 Integration Summary | direct | 01 |
| 2. Project Vision | direct | 44 |
| 3. Project Goals | direct | 01 |
| 4. Target Users | direct | 01 |
| 5. Liberian School Context | direct | 07, 09, 15, 41, 46 |
| 6. Design Principles | direct | 00, 05, 13, 14, 40, 41 |
| 7. Scope | direct | 01, 10, 43, 45, 47 |
| 7.1 In Scope for This Document | direct | 01 |
| 7.2 Out of Scope for This Document | direct | 01, 10, 43, 45, 47 |
| 8. AfroLandTech Platform Architecture | direct | 04, 05, 07, 08, 10, 12, 13, 14, 15, 16, 18, 19, 21, 22, 23, 24, 25, 26, 27, 28, 29, 30, 31, 33, 34, 35, 36, 37, 38, 43, 46, 47 |
| 8.1 High-Level Architecture | direct | 07 |
| 8.2 AfroLandTech Platform Administration Responsibilities | direct | 04, 05, 12, 38 |
| 8.3 School Administration Responsibilities | direct | 04, 15, 47 |
| 8.4 Platform vs School Boundary Table | direct | 05, 07, 10, 12, 13, 33, 34 |
| 8.4.1 Version 1.3 Boundary Additions | direct | 05, 07, 10, 12, 33, 34 |
| 8.5 School Onboarding Profile & Geographic Administration | direct | 05, 10, 12, 14, 15, 16, 18, 19, 21, 22, 23, 24, 25, 26, 27, 28, 29, 30, 35, 36, 37 |
| 8.6 Central Education Governance Hierarchy | direct | 07, 10, 14, 33, 34, 36 |
| 8.6.1 Governance Levels and Responsibilities | direct | 33, 34 |
| 8.6.2 Report Definitions and Reporting Calendar | direct | 34 |
| 8.6.3 Report Workflow and Status Management | direct | 34 |
| 8.6.4 Geographic and Organizational Assignment | direct | 07, 10, 14, 34 |
| 8.6.5 Separation from AfroLandTech Platform Administration | direct | 07 |
| 8.6.6 Access to Identifiable Records | direct | 34 |
| 8.7 Centralized Feature Activation and Deactivation | direct | 08, 18, 31, 37 |
| 8.7.1 Feature Catalog | direct | 08 |
| 8.7.2 Controls Available to AfroLandTech Platform Administrators | direct | 08, 37 |
| 8.7.3 Runtime Evaluation | direct | 08 |
| 8.7.4 Deactivation Safeguards | direct | 08, 18 |
| 8.8 Centralized School Network Mapping and Geospatial Services | direct | 10, 14, 33, 34, 36, 43, 46 |
| 8.8.1 Users and Capabilities | direct | 14, 33, 34, 36 |
| 8.8.2 Location Capture and Verification | direct | 14 |
| 8.8.3 Self-Hosted Mapping Architecture | direct | 14, 43 |
| 8.8.4 Application Integration and Performance | direct | 14 |
| 8.8.5 Licensing, Operations, and Acceptance | direct | 10, 14, 33, 46 |
| 9. Multi-Tenant Database Architecture Requirements | direct | 00, 04, 05, 11, 12, 13, 14, 15, 18, 19, 20, 21, 22, 26, 27, 28, 33, 39, 41, 43, 44, 45, 47 |
| 9.1 Tenancy Architecture Decision — Database-Per-School | direct | 04, 05 |
| 9.2 Central Platform Database & School Databases | direct | 04, 05, 12, 27 |
| 9.2.1 Version 1.3 Central and School Data Placement | direct | 04, 05, 27 |
| 9.3 Tenant Database Provisioning & Resolution | direct | 05 |
| 9.4 What Must Be Implemented Initially (A) | direct | 00, 05, 13, 14, 41 |
| 9.5 Local Development Environment | direct | 00, 05 |
| 9.6 Initial Production Infrastructure — Hostinger KVM 4 VPS | direct | 11, 43 |
| 9.7 What the Architecture Should Be Ready to Support Later (B) | direct | 05, 39 |
| 9.8 Explicitly Future / Not Needed Now (Future Enhancement) | direct | 04, 05, 43, 45, 47 |
| 9.9 Tenant Isolation & Data Provisioning | direct | 05, 12, 13, 14, 15, 18, 22, 41 |
| 9.10 Tenant Offboarding, Data Retention & Deletion | direct | 05, 13, 26, 27, 28, 33, 39, 44 |
| 9.10.1 Tenant Lifecycle | direct | 05, 13, 33 |
| 9.10.2 Default Timings — AfroLandTech-Confirmed Decision (D-20) | direct | 13 |
| 9.10.3 Suspension & Reactivation | direct | 13 |
| 9.10.4 Data Classification for Deletion | direct | 13, 26 |
| 9.10.5 Pre-Deletion Data Export & Backup | direct | 13 |
| 9.10.6 Resolution of Legal and Contractual Questions | direct | 13, 26, 27, 28, 33, 44 |
| 9.10.7 Configuration & Data Fields Required | direct | 05, 13 |
| 9.10.8 Authorized Deletion Approval | direct | 13 |
| 9.10.9 Database-Per-School Isolation in Offboarding & Deletion | direct | 05, 13, 39 |
| 9.11 Academic Calendar & Structure Architecture (Finalized) | direct | 15, 19, 20, 21, 22 |
| 9.11.1 Academic Year & Configurable Structure | direct | 15 |
| 9.11.2 Final Examinations Are Not Academic Periods | direct | 15, 20 |
| 9.11.3 Versioned, Historical Structure Per Academic Year | direct | 15 |
| 9.11.4 Structure Locking | direct | 15, 19, 20 |
| 9.11.5 Controlled Corrections to a Locked Structure | direct | 15 |
| 9.11.6 Cross-Module Reference Requirement | direct | 15, 19, 20, 21, 22 |
| 9.11.7 Conceptual Model — Separation of Concepts | direct | 15, 19, 20, 21, 22 |
| 10. Core School Modules | direct | 04, 06, 07, 15, 16, 17, 18, 19, 20, 21, 22, 23, 24, 25, 27, 28, 29, 30, 31, 32, 33, 36, 39, 40, 47 |
| 10.1 Foundation & Access | direct | 04, 06, 07, 15, 17, 47 |
| 10.2 Admissions, Students & Guardians | direct | 16, 17, 22, 33 |
| 10.2.1 Configurable Application/Student Form Fields | direct | 16 |
| 10.2.2 Student Identity and Identification Management | direct | 16 |
| 10.2.3 Student Lifecycle | direct | 16, 33 |
| 10.3 Academic Structure & Scheduling | direct | 07, 15, 17, 20, 21, 22 |
| 10.3.1 Class Sponsor & Assistant Sponsor Assignment | direct | 07, 17, 21 |
| 10.3.2 Academic Levels, Curriculum, and Structures | direct | 15, 20, 22 |
| 10.4 Assessment & Results | direct | 16, 17, 20, 21, 22, 27, 31 |
| 10.4.1 Core Grade Submission & Results Model | direct | 20 |
| 10.4.2 Academic Period Grade Submission | direct | 20 |
| 10.4.3 Grading Calculation — Configurable Formulas | direct | 20 |
| 10.4.4 Grade Sheets | direct | 21 |
| 10.4.5 Student Ranking | direct | 21 |
| 10.4.6 Grade Workflow & Corrections | direct | 20 |
| 10.4.7 Detailed Assessment (Superseded by Assessment Components) | direct | 20 |
| 10.4.8 Promotion & Final Results Pipeline | direct | 17, 20, 22 |
| 10.4.9 Grade Change Alerts | direct | 21 |
| 10.4.10 Academic Documents, Graduation & Issued Document Registry | direct | 22, 27 |
| 10.4.11 Configurable Assessment Components | direct | 20, 31 |
| 10.4.12 Descriptive Assessment for Early Childhood, Kindergarten, and Lower Primary | direct | 20 |
| 10.4.13 Promotion Engine Enhancements | direct | 16, 22 |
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
| 10.7 Communication | direct | 18, 29 |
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
| 10.10 Human Resources and Staff Management | direct | 17, 25, 36 |
| 10.11 Online Learning and Virtual Classroom (Deliverable 5A) | direct | 30, 31, 32, 39, 40 |
| 10.11.1 Lightweight Virtual Learning (Default Mode) | direct | 31 |
| 10.11.2 Live Virtual Classroom (Optional Mode) | direct | 31 |
| 10.11.3 Dashboards and Workflow | direct | 31 |
| 10.11.4 Files, Recorded Lessons, and Media Storage | direct | 31, 40 |
| 10.11.5 Assignments and Classroom Assessments | direct | 31 |
| 10.11.6 Discussions, Progress, and Notifications | direct | 31 |
| 10.11.7 Live Classroom Technology Evaluation | direct | 32 |
| 10.11.8 Live Session Workflow and Access Control | direct | 32 |
| 10.11.9 Deployment and Capacity Decision | direct | 32, 39 |
| 10.11.10 Low-Bandwidth, Liberia-First, and PWA Behavior | direct | 30, 31 |
| 10.11.11 Tenant Data Ownership and Database Design | direct | 31 |
| 10.11.12 Security, Privacy, and Safeguarding | direct | 32 |
| 10.11.13 Feature Activation, Storage, and Operations | direct | 31 |
| 10.11.14 Implementation Phases and Acceptance | direct | 31, 32, 39 |
| 10.11.15 Architectural Constraints | direct | 31 |
| 11. Extended School Modules (Centrally Activated) | direct | 04, 05, 14, 24, 25, 28, 34, 35, 36 |
| 11.1 Library Management | direct | 35 |
| 11.2 Hostel Management | direct | 35 |
| 11.3 Transportation Management | direct | 35 |
| 11.4 Inventory Management | direct | 35 |
| 11.5 Discipline Management | direct | 36 |
| 11.6 School Clinic / Health | direct | 36 |
| 11.7 Student Identification Cards | direct | 35 |
| 11.8 Staff Payroll Management | direct | 25 |
| 11.9–11.17 Additional School Operations (Version 1.3) | direct | 36 |
| 12. Communication & Notification Architecture | direct | 08, 16, 18, 26, 29, 31, 32, 33, 34, 35, 37, 40 |
| 12.1 Supported Channels (in priority order) | direct | 18 |
| 12.2 Notification Engine — Architecture | direct | 18 |
| 12.3 SMS Capabilities Required | direct | 18, 29, 40 |
| 12.4 Why Centralized, Not Per-Module | direct | 18, 29, 40 |
| 12.5 Centralized SMS Credit Allocation | direct | 18, 29, 37, 40 |
| 12.6 Version 1.3 Notification Additions | direct | 08, 16, 18, 26, 31, 32, 33, 34, 35 |
| 13. AfroLandTech Mobile Money, Subscription Billing & Payment Separation | direct | 04, 05, 13, 26, 29, 38, 40 |
| 13.1 Scope — What AfroLandTech Mobile Money and Subscription Billing Are | direct | 26 |
| 13.2 Required Capabilities | direct | 26, 38, 40 |
| 13.3 Architecture Diagram | direct | 26 |
| 13.4 Extensibility | direct | 26, 40 |
| 13.5 AfroLandTech Subscription Control | direct | 05, 13, 26 |
| 13.6 Per-Student Subscription Billing Model | direct | 26 |
| 13.7 Individual and Bulk Payments | direct | 04, 26 |
| 13.8 AfroLandTech Central Subscription and Payment Records | direct | 13, 26 |
| 13.9 Subscription Visibility on School Platforms | direct | 26, 29 |
| 13.10 Payment Channels and Settlement | direct | 26, 40 |
| 13.11 Verification, Reconciliation, and Financial Controls | direct | 26, 38 |
| 13.12 Billing Periods, Eligibility, and Historical Records | direct | 26, 38 |
| 13.13 Financial Ownership, Database Separation, and Reporting | direct | 26, 29 |
| 14. PWA & Offline Architecture | direct | 04, 06, 19, 20, 30, 31, 34, 35, 37 |
| 14.1 PWA Requirements | direct | 30 |
| 14.2 What Should Work Offline, and Why | direct | 19, 30, 31, 34, 35 |
| 14.3 Offline Grade Entry — Reference Architecture | direct | 04, 20, 30 |
| 14.3.1 Prerequisite: Prior Synchronization | direct | 20, 30 |
| 14.3.2 Offline Teacher Workflow | direct | 20, 30 |
| 14.3.3 Synchronization Flow | direct | 20, 30 |
| 14.3.4 Duplicate Prevention, Conflicts & Sync Status | direct | 04, 20, 30 |
| 14.4 Offline Student Registration | direct | 30 |
| 14.4.1 Prerequisites & Access | direct | 30 |
| 14.4.2 Local Validation & Provisional References | direct | 30 |
| 14.4.3 Duplicate Prevention & Conflict Handling | direct | 30 |
| 14.4.4 Sync Status & Secure Offline Storage | direct | 30 |
| 14.5 What the Architecture Should Be Ready to Support Later | direct | 19, 30 |
| 14.6 Device Registration & Centralized PWA Installation Management | direct | 06, 30, 37 |
| 14.6.1 Device Registration & Data Collected | direct | 06, 30 |
| 14.6.2 Platform Installation Statistics | direct | 30, 37 |
| 14.6.3 Blocking & Revoking a Device | direct | 30 |
| 14.7 Version 1.3 Offline and PWA Additions | direct | 30, 31, 34, 35 |
| 15. Public Education Website, School Directory & Public Services | direct | 04, 12, 13, 27, 28, 33, 34, 42 |
| 15.1 Website Configuration Capabilities | direct | 33 |
| 15.2 Standard Pages and Their Sections | direct | 33 |
| 15.3 Relationship to the Core System | direct | 33 |
| 15.4 Public Document Verification & Retrieval Portal | direct | 27, 42 |
| 15.4.1 Document Verification (Public) | direct | 27 |
| 15.4.2 Document Retrieval (Graduates & Transferred Students) | direct | 27 |
| 15.4.3 Protection Against Guessing & Manipulation | direct | 27, 42 |
| 15.5 Central Public Education Website | direct | 33, 34 |
| 15.6 Public School Directory and School Profiles | direct | 13, 33 |
| 15.7 Public School Onboarding Information and Applications | direct | 12, 33 |
| 15.8 Public Document Verification (Central Service) | direct | 27, 42 |
| 15.9 Public Student Transfer Status Checking | direct | 28 |
| 15.10 Public Privacy and Publishing Controls | direct | 04, 33 |
| 16. User Roles & Access | direct | 05, 06, 07, 08, 10, 12, 14, 17, 18, 25, 27, 34, 36 |
| 16.1 Baseline Roles | direct | 05, 07, 12 |
| 16.1.1 Version 1.3 Roles | direct | 07 |
| 16.2 Access Principles | direct | 05, 06, 07, 08, 12, 17, 18, 25, 27, 36 |
| 16.3 Authorization Domains | direct | 07 |
| 16.4 Geographic Scope Enforcement | direct | 07, 10, 14, 34 |
| 17. Reporting & Analytics | direct | 04, 18, 19, 21, 22, 23, 24, 25, 26, 27, 28, 29, 30, 33, 34, 35, 36, 37 |
| 17.1 Multi-Level Education Reporting | direct | 34 |
| 17.2 Indicator Definitions and Data Quality | direct | 33, 34 |
| 17.3 Aggregation Architecture | direct | 34, 37 |
| 17.4 Report Outputs | direct | 04, 34, 37 |
| 18. Security Requirements | direct | 02, 03, 04, 05, 06, 07, 08, 11, 12, 13, 14, 15, 16, 18, 24, 26, 27, 32, 33, 34, 38, 39, 41, 42, 43, 46 |
| 18.1 Platform-Level | direct | 04, 05, 06, 07, 12, 13, 14, 38, 39, 41 |
| 18.2 School-Level | direct | 04, 05, 38 |
| 18.3 User-Level | direct | 04, 05, 06, 13, 14, 41 |
| 18.4 API Security | direct | 04, 06, 07, 38 |
| 18.5 Version 1.3 Strengthened Controls | direct | 03, 04, 05, 06, 07, 08, 11, 13, 14, 15, 16, 18, 24, 26, 27, 34, 38, 39, 42, 43, 46 |
| 18.6 Public Service Protections | direct | 04, 06, 27, 33, 38, 42 |
| 18.7 Online Learning Security and Safeguarding | direct | 32 |
| 18.8 Map Service Security | direct | 14, 43 |
| 19. Backup & Disaster Recovery | direct | 05, 11, 13, 14, 32, 39, 41, 43 |
| 19.1 Centralized Tenant Database Export | direct | 11, 13 |
| 19.2 Infrastructure Architecture on Hostinger KVM 4 (Deliverable 5B) | direct | 05, 11, 14, 32, 39, 41, 43 |
| 19.2.1 Confirmed Specification | direct | 11, 43 |
| 19.2.2 Workload Placement | direct | 11, 14, 39, 43 |
| 19.2.3 Storage Strategy (200 GB NVMe) | direct | 11, 39 |
| 19.2.4 Monitoring and Capacity Signals | direct | 39, 41 |
| 19.2.5 Separation Triggers | direct | 05, 11, 39 |
| 19.3 Backup Frequency, RPO, RTO and Retention (Confirmed Targets) | direct | 11, 39, 43 |
| 19.4 Availability Target | direct | 39, 43 |
| 20. System Integrations | direct | 13, 24, 31, 40 |
| 21. Cross-Module Dependencies | direct | 04, 08, 12, 13, 15, 16, 17, 18, 19, 20, 21, 22, 24, 33, 35, 41, 47 |
| 21.1 Version 1.3 Dependencies | direct | 04, 08, 24, 35, 41, 47 |
| 22. Configuration Requirements | direct | 04, 05, 06, 07, 10, 12, 13, 15, 16, 18, 20, 22, 25, 33, 38, 47 |
| 22.1 Version 1.3 Configuration Additions | direct | 04, 06, 10, 15, 18, 20, 22, 25, 47 |
| 23. Scalability Requirements | direct | 03, 05, 13, 38, 39, 41, 44, 46 |
| 24. Non-Functional Requirements | direct | 03, 04, 05, 09, 13, 14, 27, 28, 38, 39, 41, 44, 46 |
| 24.1 Version 1.3 Non-Functional Requirements | direct | 04, 09, 38, 39, 41, 46 |
| 25. Potential Risks | direct | 03, 13, 27, 28, 38, 39, 44, 46, 47 |
| 25.1 Version 1.3 Risks | direct | 03, 38, 39, 46, 47 |
| 26.0 Decisions Required from AfroLandTech — Version 1.4 Resolution | direct | 01, 13, 26, 33, 47 |
| 26.1 Decisions Confirmed By AfroLandTech | direct | 01 |
| 26.2 External Validation Register | direct | 01, 13, 14, 25, 26, 33, 40, 43, 45, 46, 47 |
| 27. Recommended Development Phases (Deliverable 5) | direct | 03, 04, 05, 11, 13, 17, 22, 26, 27, 28, 30, 31, 32, 33, 34, 36, 38, 39, 44, 45, 46 |
| 28. Future Expansion | direct | 10, 18, 29, 40, 43, 45, 47 |
| 29. Final Module Inventory & Summary Matrices (Deliverable 4) | direct | 04, 05, 07, 08, 12, 16, 17, 18, 33, 34, 36, 37, 41, 47 |
| 30. UI/UX and Frontend Architecture | direct | 00, 03, 04, 09, 12, 18, 34, 40, 41, 46 |
| 30.1 Confirmed Frontend Technology | direct | 00, 03, 09 |
| 30.2 Dashboard Design and Role-Based Layouts | direct | 09, 34 |
| 30.3 Beginner-Friendly Interaction Design | direct | 04, 09, 12, 41, 46 |
| 30.4 Modals, Confirmations, and Notifications | direct | 09, 41, 46 |
| 30.5 Accessibility, Responsiveness, and Usability | direct | 09, 41, 46 |
| 31. Change Logs (Deliverable 2) | direct | 01, 18 |
| 31.1 Version 1.3 to Version 1.4 Change Log | direct | 01 |
| 31.2 Version 1.2 to Version 1.3 Change Log (retained) | direct | 01 |
| 32. Final Architectural Decision Register (Deliverable 3) | direct | 01, 18, 40, 47 |
| 33. Developer Handoff Notes (Deliverable 6) | direct | 00, 01, 02, 04, 05, 06, 10, 13, 14, 18, 24, 26, 40, 41, 43, 44, 45, 46, 47 |
| 33.1 Build First | direct | 00 |
| 33.2 Foundations Not to Change Casually | direct | 02, 04, 05, 47 |
| 33.3 Fixed Decisions | direct | 01, 02, 04, 47 |
| 33.4 External Validations Still Required | direct | 01, 43, 45, 47 |
| 33.5 Intentionally Deferred | direct | 43, 45, 47 |
| 33.6 Must Pass Before the First School Is Onboarded | direct | 05, 06, 10, 13, 14, 18, 41, 43, 44, 47 |
| 33.7 Version 1.4 Notes and Items for AfroLandTech Review | direct | 01, 24, 26, 47 |

Sections addressed by implementation prompts: 256 of 256. Review-only sections (context, history, change logs): 0.
