# AC2: section coverage

Every numbered section of v1.4 (planning/architecture-review/section_list.txt, 256 entries) mapped to the catalogue rows that implement it, after the Prompt 01 verification. Mapping by the three requirements-traceability-analyst partitions (A: §1–9, 16, 18–25, 27–30, 33; B: §10–11; C: §12–15, 17, 26, 31–32), merged and checked by the lead.

Implementable sections: 240. Context-only sections (nothing to build; reason given): 16. Sections without a row: 0.

| Section | Type | Rows | Note |
|---|---|---|---|
| 1. Executive Summary | context | OPS-03 | Summary of later sections; no own requirement |
| 1.1 Version 1.1 Integration Summary | context | — | History table; phases superseded by 27 |
| 1.2 Version 1.3 Integration Summary | context | — | History table |
| 1.3 Version 1.4 Integration Summary | context | — | Decision index; decisions traced via DECISION_TRACE |
| 2. Project Vision | context | — | Vision |
| 3. Project Goals | context | — | Goals realised by module rows |
| 4. Target Users | context | AUZ-02, UI-02 | User groups realised as roles/dashboards |
| 5. Liberian School Context | implementable | ACS-01, AUZ-02, UI-03 | Terminology, governance pattern, low-end devices |
| 6. Design Principles | implementable | TEN-06, INT-01, FEA-04 | Principles map to foundations |
| 7. Scope | context | OPS-03 | Scope |
| 7.1 In Scope for This Document | context | — | Scope list |
| 7.2 Out of Scope for This Document | implementable | OPS-03, GEO-06 | Out-of-scope items must stay absent |
| 8. AfroLandTech Platform Architecture | implementable | AUZ-01 | Layer separation |
| 8.1 High-Level Architecture | implementable | AUZ-01, PUB-05 |  |
| 8.2 AfroLandTech Platform Administration Responsibilities | implementable | PLT-01, TEN-04 |  |
| 8.3 School Administration Responsibilities | implementable | PLT-04, PLT-03 | School responsibilities mapped across module rows |
| 8.4 Platform vs School Boundary Table | implementable | AUZ-05, PLT-01, OFF-05 |  |
| 8.4.1 Version 1.3 Boundary Additions | implementable | AUZ-01, GOV-01, FEA-02, GOV-03 |  |
| 8.5 School Onboarding Profile & Geographic Administration | implementable | GEO-01, GEO-02, GEO-03, GEO-04, GEO-05, PLT-02, PLT-03 | N18, N19 |
| 8.6 Central Education Governance Hierarchy | implementable | GOV-01 | D-02 |
| 8.6.1 Governance Levels and Responsibilities | implementable | GOV-02, GOV-03, RPT-05, RPT-06 |  |
| 8.6.2 Report Definitions and Reporting Calendar | implementable | RPT-01 | Partition B |
| 8.6.3 Report Workflow and Status Management | implementable | RPT-02 | Partition B; F2 |
| 8.6.4 Geographic and Organizational Assignment | implementable | GOV-01, AUZ-04 |  |
| 8.6.5 Separation from AfroLandTech Platform Administration | implementable | AUZ-01 |  |
| 8.6.6 Access to Identifiable Records | implementable | RPT-04 | Partition B |
| 8.7 Centralized Feature Activation and Deactivation | implementable | FEA-01 |  |
| 8.7.1 Feature Catalog | implementable | FEA-01 |  |
| 8.7.2 Controls Available to AfroLandTech Platform Administrators | implementable | FEA-02 |  |
| 8.7.3 Runtime Evaluation | implementable | FEA-03 |  |
| 8.7.4 Deactivation Safeguards | implementable | FEA-04, FEA-05, FEA-06 | N20 |
| 8.8 Centralized School Network Mapping and Geospatial Services | implementable | MAP-02 |  |
| 8.8.1 Users and Capabilities | implementable | MAP-03, RPT-08 |  |
| 8.8.2 Location Capture and Verification | implementable | MAP-01 |  |
| 8.8.3 Self-Hosted Mapping Architecture | implementable | MAP-02 |  |
| 8.8.4 Application Integration and Performance | implementable | MAP-03, MAP-04 |  |
| 8.8.5 Licensing, Operations, and Acceptance | implementable | MAP-05, GEO-06 |  |
| 9. Multi-Tenant Database Architecture Requirements | implementable | TEN-01 |  |
| 9.1 Tenancy Architecture Decision — Database-Per-School | implementable | TEN-01, TEN-03 |  |
| 9.2 Central Platform Database & School Databases | implementable | TEN-01, TEN-02 |  |
| 9.2.1 Version 1.3 Central and School Data Placement | implementable | TEN-01, TEN-11 | N5, F9 |
| 9.3 Tenant Database Provisioning & Resolution | implementable | TEN-02, TEN-03, TEN-04, IR-01 |  |
| 9.4 What Must Be Implemented Initially (A) | implementable | TEN-03, TEN-04, TEN-05, TEN-06, TEN-08 |  |
| 9.5 Local Development Environment | implementable | TEN-07 |  |
| 9.6 Initial Production Infrastructure — Hostinger KVM 4 VPS | implementable | INF-01 | Q-A4 |
| 9.7 What the Architecture Should Be Ready to Support Later (B) | implementable | TEN-10 |  |
| 9.8 Explicitly Future / Not Needed Now (Future Enhancement) | implementable | OPS-03 | Must stay absent |
| 9.9 Tenant Isolation & Data Provisioning | implementable | TEN-06, TEN-09 |  |
| 9.10 Tenant Offboarding, Data Retention & Deletion | implementable | OFF-01 |  |
| 9.10.1 Tenant Lifecycle | implementable | OFF-01 | N1, N2 |
| 9.10.2 Default Timings — AfroLandTech-Confirmed Decision (D-20) | implementable | OFF-02 |  |
| 9.10.3 Suspension & Reactivation | implementable | OFF-03 |  |
| 9.10.4 Data Classification for Deletion | implementable | OFF-04 | N6 |
| 9.10.5 Pre-Deletion Data Export & Backup | implementable | OFF-05 | N26, N31 |
| 9.10.6 Resolution of Legal and Contractual Questions | implementable | OFF-07, OFF-08 | N34, Q-A1 |
| 9.10.7 Configuration & Data Fields Required | implementable | OFF-01 |  |
| 9.10.8 Authorized Deletion Approval | implementable | OFF-06 | Q-A3 |
| 9.10.9 Database-Per-School Isolation in Offboarding & Deletion | implementable | OFF-06, TEN-10 |  |
| 9.11 Academic Calendar & Structure Architecture (Finalized) | implementable | ACS-01 |  |
| 9.11.1 Academic Year & Configurable Structure | implementable | ACS-01 |  |
| 9.11.2 Final Examinations Are Not Academic Periods | implementable | ACS-02 | N9 |
| 9.11.3 Versioned, Historical Structure Per Academic Year | implementable | ACS-03 |  |
| 9.11.4 Structure Locking | implementable | ACS-04 |  |
| 9.11.5 Controlled Corrections to a Locked Structure | implementable | ACS-05 |  |
| 9.11.6 Cross-Module Reference Requirement | implementable | ACS-06 |  |
| 9.11.7 Conceptual Model — Separation of Concepts | implementable | ACS-06 |  |
| 10. Core School Modules | implementable | FEA-05, STU-01, CLS-01, HR-01 | Base record set always active; others centrally activated |
| 10.1 Foundation & Access | implementable | UI-02, AUT-01, AUZ-02, PLT-01, HR-01 | Dashboard, auth, roles, admin mgmt (covered by AUZ-02/PLT-01), staff |
| 10.2 Admissions, Students & Guardians | implementable | STU-01, STU-04, STU-05 |  |
| 10.2.1 Configurable Application/Student Form Fields | implementable | STU-03 |  |
| 10.2.2 Student Identity and Identification Management | implementable | LID-01, LID-02, LID-03, LID-04 |  |
| 10.2.3 Student Lifecycle | implementable | STU-02 |  |
| 10.3 Academic Structure & Scheduling | implementable | ACS-01, CLS-01, CLS-03 |  |
| 10.3.1 Class Sponsor & Assistant Sponsor Assignment | implementable | CLS-02, RES-02, AUZ-03 |  |
| 10.3.2 Academic Levels, Curriculum, and Structures | implementable | ACS-07 | Owned by another group |
| 10.4 Assessment & Results | implementable | ASM-01, ASM-06, ASM-07, RES-01, DOC-03, GRD-01 |  |
| 10.4.1 Core Grade Submission & Results Model | implementable | ASM-01 |  |
| 10.4.2 Academic Period Grade Submission | implementable | ASM-01 |  |
| 10.4.3 Grading Calculation — Configurable Formulas | implementable | ASM-02, IR-02 |  |
| 10.4.4 Grade Sheets | implementable | RES-01, RES-02 |  |
| 10.4.5 Student Ranking | implementable | RES-03 |  |
| 10.4.6 Grade Workflow & Corrections | implementable | ASM-03 |  |
| 10.4.7 Detailed Assessment (Superseded by Assessment Components) | context | ASM-04 | Superseded pointer; requirement lives in 10.4.11 (ASM-04) |
| 10.4.8 Promotion & Final Results Pipeline | implementable | PRO-01, PRO-02, PRO-04 |  |
| 10.4.9 Grade Change Alerts | implementable | RES-04 |  |
| 10.4.10 Academic Documents, Graduation & Issued Document Registry | implementable | DOC-01, DOC-02, DOC-03, DOC-04, DOC-05, DOC-06, GRD-01 |  |
| 10.4.11 Configurable Assessment Components | implementable | ASM-04 |  |
| 10.4.12 Descriptive Assessment for Early Childhood, Kindergarten, and Lower Primary | implementable | ASM-05 |  |
| 10.4.13 Promotion Engine Enhancements | implementable | PRO-03, PRO-04, STU-02 |  |
| 10.5 Attendance | implementable | ATT-01, ATT-02 |  |
| 10.6 Finance | implementable | FIN-01 |  |
| 10.6.1 Student Financial Categories | implementable | FIN-02 |  |
| 10.6.2 Dual Currency (LRD/USD) & Exchange Rates | implementable | FIN-03 |  |
| 10.6.3 Document Financial Holds (Optional, School-Controlled) | implementable | FIN-04 |  |
| 10.6.4 Budgeting and Financial Control | implementable | FIN-05, FIN-09, FIN-10 |  |
| 10.6.5 School Fund Management | implementable | FIN-06 |  |
| 10.6.6 Accounting Foundation (Practical Scope) | implementable | FIN-07, FIN-11 |  |
| 10.6.7 Student Billing and Collections (Version 1.3 Completeness) | implementable | FIN-01 |  |
| 10.6.8 Separation from AfroLandTech Subscription Billing | implementable | FIN-08, SUB-01 |  |
| 10.7 Communication | implementable | COM-01, COM-03, COM-04, COM-05 |  |
| 10.7.1 Internal Memo Workflow | implementable | COM-02 |  |
| 10.8 Portals & Learning | implementable | POR-01, POR-02 |  |
| 10.9 Student Transfer Management | implementable | TRF-01 |  |
| 10.9.1 Transfer Out (Sending School) | implementable | TRF-01 |  |
| 10.9.2 Transfer Packet | implementable | TRF-05 |  |
| 10.9.3 Transfer Verification Code | implementable | TRF-07 |  |
| 10.9.4 Parent/Guardian or Student Consent | implementable | TRF-06 |  |
| 10.9.5 Platform-Mediated Verification (Schools on the Platform) | implementable | TRF-02 |  |
| 10.9.6 Transfers Involving Schools Outside the Platform | implementable | TRF-03 |  |
| 10.9.7 Financial Clearance, Permissions & Audit | implementable | TRF-08 |  |
| 10.9.8 Complete Transfer Lifecycle (Version 1.3) | implementable | TRF-03, TRF-04 |  |
| 10.10 Human Resources and Staff Management | implementable | HR-01, HR-02, HR-03, HR-04, HR-05, HR-06 |  |
| 10.11 Online Learning and Virtual Classroom (Deliverable 5A) | implementable | OLL-01, LIV-01 |  |
| 10.11.1 Lightweight Virtual Learning (Default Mode) | implementable | OLL-01 |  |
| 10.11.2 Live Virtual Classroom (Optional Mode) | implementable | LIV-01, LIV-04 |  |
| 10.11.3 Dashboards and Workflow | implementable | OLL-06, OLL-01 |  |
| 10.11.4 Files, Recorded Lessons, and Media Storage | implementable | OLL-02, IR-04 |  |
| 10.11.5 Assignments and Classroom Assessments | implementable | OLL-04 |  |
| 10.11.6 Discussions, Progress, and Notifications | implementable | OLL-05 |  |
| 10.11.7 Live Classroom Technology Evaluation | implementable | LIV-01 | Evaluation table is context; D-53 decision and EV re-verification implementable |
| 10.11.8 Live Session Workflow and Access Control | implementable | LIV-04 |  |
| 10.11.9 Deployment and Capacity Decision | implementable | LIV-03, LIV-01 |  |
| 10.11.10 Low-Bandwidth, Liberia-First, and PWA Behavior | implementable | OLL-08 |  |
| 10.11.11 Tenant Data Ownership and Database Design | implementable | OLL-07 |  |
| 10.11.12 Security, Privacy, and Safeguarding | implementable | LIV-02, LIV-04, OLL-07 |  |
| 10.11.13 Feature Activation, Storage, and Operations | implementable | OLL-03 |  |
| 10.11.14 Implementation Phases and Acceptance | implementable | OLL-09 |  |
| 10.11.15 Architectural Constraints | implementable | OLL-07 | Constraints become arch tests |
| 11. Extended School Modules (Centrally Activated) | implementable | EXT-07 |  |
| 11.1 Library Management | implementable | EXT-01 |  |
| 11.2 Hostel Management | implementable | EXT-02 |  |
| 11.3 Transportation Management | implementable | EXT-03 |  |
| 11.4 Inventory Management | implementable | EXT-04 |  |
| 11.5 Discipline Management | implementable | EXT-09 |  |
| 11.6 School Clinic / Health | implementable | EXT-10 |  |
| 11.7 Student Identification Cards | implementable | EXT-05 |  |
| 11.8 Staff Payroll Management | implementable | PAY-01, PAY-02, PAY-03 |  |
| 11.9–11.17 Additional School Operations (Version 1.3) | implementable | EXT-06, EXT-08, EXT-11, EXT-12, EXT-13, EXT-14, EXT-15, EXT-16, EXT-17, EXT-07 |  |
| 12. Communication & Notification Architecture | implementable | NOT-01, NOT-02, NOT-03, SMS-01 |  |
| 12.1 Supported Channels (in priority order) | implementable | NOT-01 |  |
| 12.2 Notification Engine — Architecture | implementable | NOT-01 |  |
| 12.3 SMS Capabilities Required | implementable | NOT-02, SMS-01 |  |
| 12.4 Why Centralized, Not Per-Module | implementable | NOT-01, NOT-02, P7-01 |  |
| 12.5 Centralized SMS Credit Allocation | implementable | SMS-01, SMS-02, SMS-03, SMS-04, SMS-05, IR-06 |  |
| 12.6 Version 1.3 Notification Additions | implementable | NOT-03 |  |
| 13. AfroLandTech Mobile Money, Subscription Billing & Payment Separation | implementable | SUB-01 |  |
| 13.1 Scope — What AfroLandTech Mobile Money and Subscription Billing Are | implementable | SUB-01, FIN-08 |  |
| 13.2 Required Capabilities | implementable | SUB-04, SUB-05, SUB-06, SUB-09, SUB-10, SUB-11 |  |
| 13.3 Architecture Diagram | implementable | SUB-02, SUB-04, SUB-05, SUB-07, SUB-11 |  |
| 13.4 Extensibility | implementable | SUB-06 |  |
| 13.5 AfroLandTech Subscription Control | implementable | SUB-03, SUB-08 |  |
| 13.6 Per-Student Subscription Billing Model | implementable | SUB-02, SUB-03 |  |
| 13.7 Individual and Bulk Payments | implementable | SUB-04, SUB-09 |  |
| 13.8 AfroLandTech Central Subscription and Payment Records | implementable | SUB-12 |  |
| 13.9 Subscription Visibility on School Platforms | implementable | SUB-07, POR-01, FIN-08 |  |
| 13.10 Payment Channels and Settlement | implementable | SUB-06, SUB-11 |  |
| 13.11 Verification, Reconciliation, and Financial Controls | implementable | SUB-05, SUB-09, SUB-10, SUB-11 |  |
| 13.12 Billing Periods, Eligibility, and Historical Records | implementable | SUB-02, SUB-10 |  |
| 13.13 Financial Ownership, Database Separation, and Reporting | implementable | SUB-01, SUB-07, FIN-08 |  |
| 14. PWA & Offline Architecture | implementable | PWA-01, PWA-04 |  |
| 14.1 PWA Requirements | implementable | PWA-01 |  |
| 14.2 What Should Work Offline, and Why | implementable | PWA-04, ATT-02 |  |
| 14.3 Offline Grade Entry — Reference Architecture | implementable | PWA-02 |  |
| 14.3.1 Prerequisite: Prior Synchronization | implementable | PWA-02 |  |
| 14.3.2 Offline Teacher Workflow | implementable | PWA-02 |  |
| 14.3.3 Synchronization Flow | implementable | PWA-02 |  |
| 14.3.4 Duplicate Prevention, Conflicts & Sync Status | implementable | PWA-02, IR-03 |  |
| 14.4 Offline Student Registration | implementable | PWA-03 |  |
| 14.4.1 Prerequisites & Access | implementable | PWA-03 |  |
| 14.4.2 Local Validation & Provisional References | implementable | PWA-03 |  |
| 14.4.3 Duplicate Prevention & Conflict Handling | implementable | PWA-03 |  |
| 14.4.4 Sync Status & Secure Offline Storage | implementable | PWA-03 |  |
| 14.5 What the Architecture Should Be Ready to Support Later | implementable | ATT-02, PWA-04 | Contains the confirmed attendance conflict rule (implementable); the two 'later' bullets are readiness only |
| 14.6 Device Registration & Centralized PWA Installation Management | implementable | DEV-01, DEV-02, AUT-04 |  |
| 14.6.1 Device Registration & Data Collected | implementable | AUT-04, DEV-01 |  |
| 14.6.2 Platform Installation Statistics | implementable | DEV-02 |  |
| 14.6.3 Blocking & Revoking a Device | implementable | DEV-01 |  |
| 14.7 Version 1.3 Offline and PWA Additions | implementable | PWA-04, EXT-03, OLL-01 |  |
| 15. Public Education Website, School Directory & Public Services | implementable | PUB-01, PUB-02, PUB-03 |  |
| 15.1 Website Configuration Capabilities | implementable | PUB-01 |  |
| 15.2 Standard Pages and Their Sections | implementable | PUB-06 |  |
| 15.3 Relationship to the Core System | implementable | PUB-01, PUB-06 |  |
| 15.4 Public Document Verification & Retrieval Portal | implementable | VER-02, VER-03 |  |
| 15.4.1 Document Verification (Public) | implementable | VER-03 |  |
| 15.4.2 Document Retrieval (Graduates & Transferred Students) | implementable | VER-02 |  |
| 15.4.3 Protection Against Guessing & Manipulation | implementable | VER-04, VER-02 |  |
| 15.5 Central Public Education Website | implementable | PUB-02, RPT-10 |  |
| 15.6 Public School Directory and School Profiles | implementable | PUB-03, PUB-07, OFF-07 |  |
| 15.7 Public School Onboarding Information and Applications | implementable | PUB-04, PLT-02 |  |
| 15.8 Public Document Verification (Central Service) | implementable | VER-01, VER-03, VER-04 |  |
| 15.9 Public Student Transfer Status Checking | implementable | TRF-04 |  |
| 15.10 Public Privacy and Publishing Controls | implementable | PUB-08, PUB-05 |  |
| 16. User Roles & Access | implementable | AUZ-02 |  |
| 16.1 Baseline Roles | implementable | AUZ-02, AUZ-06 | N21 |
| 16.1.1 Version 1.3 Roles | implementable | AUZ-02 |  |
| 16.2 Access Principles | implementable | AUZ-02, AUZ-03, AUZ-06, AUT-02, FEA-03 |  |
| 16.3 Authorization Domains | implementable | AUZ-01 | N30 |
| 16.4 Geographic Scope Enforcement | implementable | AUZ-04, GOV-01 |  |
| 17. Reporting & Analytics | implementable | RPT-07 |  |
| 17.1 Multi-Level Education Reporting | implementable | RPT-06 |  |
| 17.2 Indicator Definitions and Data Quality | implementable | RPT-12 |  |
| 17.3 Aggregation Architecture | implementable | RPT-03 |  |
| 17.4 Report Outputs | implementable | RPT-13, RPT-06 |  |
| 18. Security Requirements | implementable | SEC-01 |  |
| 18.1 Platform-Level | implementable | TEN-03, TEN-06, TEN-11, AUD-01, SEC-04 |  |
| 18.2 School-Level | implementable | AUZ-03, AUD-01 | Module items in partition B rows |
| 18.3 User-Level | implementable | AUT-01, AUT-03, FS-01 |  |
| 18.4 API Security | implementable | SEC-08, SEC-03 |  |
| 18.5 Version 1.3 Strengthened Controls | implementable | AUT-02, SEC-01, SEC-02, SEC-03, SEC-04, SEC-05, SEC-06, SEC-07, SEC-10, AUD-01 |  |
| 18.6 Public Service Protections | implementable | SEC-03 | Also VER/TRF rows |
| 18.7 Online Learning Security and Safeguarding | implementable | OLL-02, LIV-02 | Partition B |
| 18.8 Map Service Security | implementable | MAP-02 |  |
| 19. Backup & Disaster Recovery | implementable | BAK-01 |  |
| 19.1 Centralized Tenant Database Export | implementable | EXP-01 |  |
| 19.2 Infrastructure Architecture on Hostinger KVM 4 (Deliverable 5B) | implementable | INF-01 |  |
| 19.2.1 Confirmed Specification | implementable | INF-01 |  |
| 19.2.2 Workload Placement | implementable | INF-01 |  |
| 19.2.3 Storage Strategy (200 GB NVMe) | implementable | INF-02 |  |
| 19.2.4 Monitoring and Capacity Signals | implementable | INF-02, INF-04 |  |
| 19.2.5 Separation Triggers | implementable | INF-02, TEN-10 |  |
| 19.3 Backup Frequency, RPO, RTO and Retention (Confirmed Targets) | implementable | BAK-01, BAK-02 | N26 |
| 19.4 Availability Target | implementable | INF-03 |  |
| 20. System Integrations | implementable | INT-01 |  |
| 21. Cross-Module Dependencies | implementable | OPS-04, FEA-01 |  |
| 21.1 Version 1.3 Dependencies | implementable | OPS-04, FEA-01 |  |
| 22. Configuration Requirements | implementable | PLT-04 |  |
| 22.1 Version 1.3 Configuration Additions | implementable | PLT-04 |  |
| 23. Scalability Requirements | implementable | INF-04, TEN-10 |  |
| 24. Non-Functional Requirements | implementable | INF-04, SEC-10, UI-03 |  |
| 24.1 Version 1.3 Non-Functional Requirements | implementable | INF-04, UI-03, SEC-10 |  |
| 25. Potential Risks | implementable | OPS-02 | Mitigations in owning rows |
| 25.1 Version 1.3 Risks | implementable | OPS-02 |  |
| 26.0 Decisions Required from AfroLandTech — Version 1.4 Resolution | implementable | OFF-02, OFF-07, SUB-02, SUB-03, SUB-04, SMS-01, SMS-03, BAK-01, INF-03, VER-01, LID-03, GEO-02, LIV-01, ASM-05, FIN-07, FIN-08, RPT-03, RPT-04, AUT-02, OPS-03 | Decision records carry implementation implications (e.g. no-rate-no-billing, Expiry type removal) traced in DECISION_TRACE.md |
| 26.1 Decisions Confirmed By AfroLandTech | implementable | GEO-01, CLS-02, PRO-01, RES-04, FIN-04, TRF-01, PAY-01, NOT-02, SUB-08, BAK-01 | Restates confirmed v1.2/1.3/1.4 decisions; each maps to rows (D-12 list) |
| 26.2 External Validation Register | implementable | OPS-03, FIN-04, LIV-02, RPT-05, MAP-05, SUB-06, SMS-04, SUB-12, INF-04 | Each EV item needs a gate with safe interim behaviour (risk register EV-01..EV-22) |
| 27. Recommended Development Phases (Deliverable 5) | implementable | OPS-06 | N25, N33 |
| 28. Future Expansion | implementable | OPS-03, P7-01 |  |
| 29. Final Module Inventory & Summary Matrices (Deliverable 4) | implementable | FEA-01, AUZ-02 | 29.A/B/C; N21, N22, N43 |
| 30. UI/UX and Frontend Architecture | implementable | UI-01 |  |
| 30.1 Confirmed Frontend Technology | implementable | UI-01 |  |
| 30.2 Dashboard Design and Role-Based Layouts | implementable | UI-02 |  |
| 30.3 Beginner-Friendly Interaction Design | implementable | UI-03, SEC-09 |  |
| 30.4 Modals, Confirmations, and Notifications | implementable | UI-03 |  |
| 30.5 Accessibility, Responsiveness, and Usability | implementable | UI-03 |  |
| 31. Change Logs (Deliverable 2) | context | — | Change history; every change is specified in the referenced section and covered there |
| 31.1 Version 1.3 to Version 1.4 Change Log | context | — | Each row points to a section/decision already mapped (D-20, D-22, D-29/31, D-35, D-51-D-54, D-56, D-58/59, D-61, D-67/68, D-71); supersession checks done in decisions task |
| 31.2 Version 1.2 to Version 1.3 Change Log (retained) | context | — | Historical record; content lives in referenced sections |
| 32. Final Architectural Decision Register (Deliverable 3) | implementable | OPS-03, SEC-06, AUT-02, OFF-02, SMS-01, SUB-04, FIN-08 | Traced decision by decision via programme_data.DECISIONS / DECISION_TRACE.md; see 'decisions' |
| 33. Developer Handoff Notes (Deliverable 6) | implementable | OPS-05 |  |
| 33.1 Build First | context | OPS-06 | Build order; reflected in programme |
| 33.2 Foundations Not to Change Casually | implementable | OPS-05 |  |
| 33.3 Fixed Decisions | context | OPS-05 | Decision list |
| 33.4 External Validations Still Required | implementable | OPS-03 |  |
| 33.5 Intentionally Deferred | implementable | OPS-03 |  |
| 33.6 Must Pass Before the First School Is Onboarded | implementable | OPS-01 | N24 |
| 33.7 Version 1.4 Notes and Items for AfroLandTech Review | context | OPS-03 | Notes; owning rows |
