# Architecture Reference — AfroLandTech SMS 2.0 (v1.4 digest)

This is a working digest for engineers and Claude Code agents. **It does not replace the authoritative document.** When the two differ, the document wins (see `SOURCE_DOCUMENT_VERIFICATION.md`). Section numbers (§) refer to v1.4.

## 1. The ecosystem (§1, §8, Figure 1)
- **AfroLandTech Central Platform.** It has two strictly separated responsibilities:
  - (A) **Platform Administration**: tenants, subscriptions, feature activation, SMS and Mobile Money, infrastructure, backups (§8.2).
  - (B) **Education Governance & Reporting**: Principal → DEO → County Education Officer → Ministry level (§8.6).
- **School tenants.** Each school has one dedicated MySQL database holding its operational records (§9).
- **Public layer.** The central public website, the directory and map, school microsites, document verification and transfer status. It reads only from the publication store or the verification indexes (§15).
- **Separate services.** The map tile container runs on the main VPS but is isolated. The live media server (Jitsi Meet) **always runs on a separate server** (D-54).
- **Independence (D-01).** No core workflow depends on a Ministry EMIS, API, authentication service or national ID system. "Ministry level" is a role inside AfroLandTech's own platform.

## 2. Authorization domains (§16.3, Figure 3)
| Domain | Users | Never reachable from it |
|---|---|---|
| 1 Platform Administration | AfroLandTech staff (granular operator permissions; Super Admin; Finance & Billing; Identity Reviewer) | School data without audited support access; governance review actions |
| 2 Education Governance | Principal (reporting), DEO, County Education Officer, Ministry-level | Any Domain 1 function; identifiable records without an expiring grant (D-58) |
| 3 School Tenant Operations | School staff, students, parents | Other schools; Domains 1–2 (except the Principal's reporting functions) |
| 4 Public Services | Anyone | Any authenticated function |

**Every request is checked on the server** (§8.7.3): the feature is released, the school is entitled to it, the activation state permits the action, the role holds the permission, and the assignment or geographic scope covers the record. Hiding a menu item is never the control.

## 3. Data placement (§9.2, §9.2.1)
**Central DB (CDB):**
- tenant registry and lifecycle fields
- subscription ledger, snapshots and allocations
- feature catalog, entitlements and activation history
- county, district and school registries, code counters, current-district history
- onboarding profiles, coordinates and verification history
- governance assignments, report definitions, submissions and reviews
- aggregated reporting snapshots (suppressed)
- Learner Identity Registry (matching fields only)
- document verification index (hashes and minimal metadata)
- transfer verification index and public status records
- SMS credit ledger (quantities only)
- device registry
- tenant export history
- publication store
- online learning service allocation and quota metadata

**School DB (SDB):** every operational record. That includes students, guardians, academics, attendance, grades, documents and the issued-PDF registry, school finance and accounting, HR, payroll, communications, website content, online learning records, extended modules, and a read-only copy of the school's subscription charges.

**File storage (FS):** every binary file (photos, signatures, issued PDFs, materials, recordings). Binary files are never stored in MySQL.

**Cross-tenant read paths in normal operation (exactly four, §9.2.1):**
1. Transfer Verification Service (one packet per valid code)
2. Learner Identity Service (matching fields only)
3. Reporting aggregation jobs (defined indicators only)
4. Subscription synchronization (subscription records only)

## 4. Identifiers (§8.5, §10.2.2, D-08, D-39, D-52)
- **County codes** have 2 digits ("06"). **District codes** have 5 digits (county + 3, e.g. "06001"). **School codes** have 8 digits (district + 3, e.g. "06001001").
- Codes are strings, auto-generated from per-parent counters inside locked transactions. They are permanent and never reused.
- A county may have at most **99 districts**. Creating a 100th is refused.
- **Learner ID** `ALT-YEAR-NNNNNNNN` comes from one network-wide sequence that never resets. Only the central service creates it, after duplicate detection, and it is never auto-merged.
- **Student ID** `CC-DD-SSSS-YY-NNNN`:
  - CC = county code
  - DD = last 3 digits of the district code, written as 2 digits
  - SSSS = last 3 digits of the school code, left-padded to 4
  - YY = admission year
  - NNNN = per-school, per-year sequence (width configurable for new IDs)

  The codes in force at issue time are used, and the ID never changes on redistricting. Example: school 06001001 issues IDs beginning `06-01-0001-26-`.

## 5. Academic core (§9.11, §10.4)
- Each school configures its own structure per academic year: labels, depth and counts. The structure is versioned per year and locked once data exists. Changes after locking go through the maker-checker correction workflow.
- **Final examinations are not periods.**
- The pipeline is: period grade + semester final exam → semester result → annual result → promotion → Final Yearly report card. The formulas are school-defined and approved, then locked once results exist.
- There are **exactly three grade sheets**: Master (Year → Class → Subject), Periodic (cumulative, per student) and Final Yearly (per student).
- Grade sheet access needs **both** a role permission **and** an active assignment (§10.3.1).
- Grade statuses run Draft → Submitted → Reviewed → Finalized → Correction Requested → Authorized Correction. Every non-draft change raises an alert. Changes to finalized grades notify parents (idempotent, and a notification failure never blocks the change).
- Promotion rules are school-configured and ordered, with outcomes and vacation school as a separate result type. Simulation writes nothing; approval is in bulk with overrides. Descriptive assessment for early grades (D-38). Assessment Components feed the period grade (D-50).

## 6. Finance separation (§10.6, §13, D-09, D-71)
- **School finance** lives in the school DB: fees, billing, categories, LRD/USD with dated immutable rates, funds (restricted), budgets, procurement, and practical accounting (cashbook, bank reconciliation, hidden balanced postings; the full General Ledger is deferred under D-56).
- **AfroLandTech subscription billing** lives in the central DB:
  - per-student charges from snapshots (Active on the snapshot date, D-67)
  - USD default with USD/LRD payments (D-35)
  - bulk allocation in selection order with unallocated excess (D-68)
  - manual verification; never confirmed by a reference alone
  - provider adapters only after signed agreements (D-33)
  - no billing until a rate is entered (D-34)
- **The only bridge is D-71.** A school may record one manual expenditure line, "AfroLandTech Platform Subscription Payment". It has no income alternative, carries a duplicate check, and never writes to the central ledger.

## 7. Platform services and safety rules
- **Feature activation (§8.7).** States are Active, Scheduled, Read-only and Inactive. Every deactivation shows an impact preview and never deletes data. The base school record set is always active (D-49). The foundations cannot be deactivated.
- **Notification Engine (§12).** It is SMS-first, queued and adapter-based (Orange first). The central credit ledger is append-only. Sending reserves credits atomically. Credits never expire (D-29). Each school has a 500-credit emergency allowance per term, with negative-balance recovery and carry-forward (D-31).
- **Offboarding (§9.10).**
  - Timeline: 30-day grace + 90-day retention = deletion on day 120, with the warning on day 106 (D-20).
  - At Cancelled status, the website goes offline and the directory shows the school as Inactive (D-22).
  - Deletion needs two-person approval (D-21). Category 2 data is never deleted until legal review.
- **Backups (§19).**
  - Nightly full backups plus binlogs every 15 minutes, all off-server and encrypted.
  - Targets: database RPO 1 h; RTO 4 h for one school and 8 h for the platform; file RPO 24 h (D-36).
  - A restore test must pass before the first school goes live.
  - Availability target: 99.5% (D-37), internal only.
- **Governance privacy.** Snapshots only. Counts of 1–4 are suppressed with complementary suppression on every output path (D-59). Named-record grants always carry an expiry (D-58). MFA is mandatory for privileged roles (D-61).
- **Public services.** Codes and credentials are high-entropy and stored only as hashes. Responses disclose the minimum, use identical failure messages, are rate-limited with lockout and bot challenges, and are monitored for enumeration.

## 8. Infrastructure (§9.6, §19.2)
- **Hostinger KVM 4** (4 vCPU, 16 GB RAM, 200 GB NVMe, Ubuntu Server) runs: Nginx/TLS, PHP-FPM, MySQL (central + every school), Redis, Supervisor queues (notifications, reports/PDF, sync, aggregation, billing), the scheduler, the tile container, quota-managed local files and the monitoring agent.
- **Storage plan:** OS 25 GB / MySQL 60 GB / backup staging 30 GB / maps 5 GB / files 50 GB / headroom ≥30 GB. Disk alerts at 70% and 85%.
- **Separation triggers** are listed in §19.2.5. No capacity claim is made without load-test evidence.

## 9. Frontend (§30, D-06, D-64)
- Blade + Livewire + Tailwind + the Alpine that ships with Livewire, built with Vite.
- SweetAlert2 for irreversible actions, Toastr for routine messages, Lucide icons, MapLibre for maps only.
- No Bootstrap or jQuery by default. No React, Vue or Inertia without approval.
- A custom AfroLandTech component library, role dashboards for 12 user groups, beginner-first design with a guided setup checklist, and accessibility and low-bandwidth targets.

## 10. Production prerequisites (§26.2, §33.4)
Each item below has a confirmed safe interim behaviour. None of them blocks development.
- legal retention periods (Category 2 deletion)
- legality of financial holds (D-40)
- consent for recording minors (D-55)
- age of majority for transfer consent
- official county and district lists
- Ministry authorization (D-70)
- national learner identifiers
- statutory payroll rules
- Mobile Money agreements (D-33)
- Orange SMS terms (D-30)
- prices (D-32, D-34)
- map data licences and boundary data
- Jitsi pilot results (D-53)
- measured KVM 4 capacity
- raw export contract terms (D-47)
- accounting retention for subscription records

See `planning/risk-register/RISK_AND_EXTERNAL_DEPENDENCY_REGISTER.md`.

## 11. Foundations not to change casually (§33.2)
- database-per-school tenancy
- Learner IDs generated centrally only
- permanent codes and IDs
- immutable issued documents; append-only grade changes, ledgers and audit
- exactly three grade sheets
- authorization on the server, never by hiding UI
- separate authorization domains
- subscription records separate from school finance (D-71 is the only school-side entry)
- no live media through PHP or MySQL, and never on the main VPS
- no binary files in MySQL
- snapshots instead of centralized student records
- feature deactivation never deletes data

Changing any of these requires a written architecture decision approved by AfroLandTech.
