# Master Implementation Prompt Index

Execute strictly in order. Each prompt lists its own entry conditions; do not start a prompt until the previous prompt's acceptance criteria are recorded as passed in `IMPLEMENTATION_PROMPT_EXECUTION_REGISTER.md`.

| # | File | Title | Phase (§27) | Primary agents | Architecture sections |
|---|---|---|---|---|---|
| 00 | `prompts/PROMPT_00_CREATE_LARAVEL_PROJECT.md` | Create the Laravel project sms2.0 and Docker development environment | Foundation | devops-container-engineer, laravel-backend-engineer | 6, 9.5, 30.1, 33.1 |
| 01 | `prompts/PROMPT_01_ARCHITECTURE_REVIEW.md` | Thorough architecture review and implementation blueprint | 0 | chief-architect, requirements-traceability-analyst | All (1–33): 1.1, 1.2, 1.3, 7.1, 7.2, 26.0, 26.1, 26.2, 31.1, 31.2, 32, 33.3, 33.4, 33.7 |
| 02 | `prompts/PROMPT_02_CLAUDE_CODE_FRAMEWORK.md` | Claude Code development framework: agents, skills, commands, rules, hooks, MCP | 0 | project-orchestrator, chief-architect, security-engineer | 33.2, 18 |
| 03 | `prompts/PROMPT_03_QUALITY_GATES_AND_CI.md` | Quality gates, test environment and CI pipeline | 0 | devops-container-engineer, qa-automation-engineer | 18.5, 24, 27 Ongoing |
| 04 | `prompts/PROMPT_04_APPLICATION_FOUNDATION.md` | Application foundation: modular structure, audit log, storage, idempotency, money, errors, exports | 0 | chief-architect, laravel-backend-engineer, database-architect | 9.2, 10.6.2, 15.10, 18, 24, 27 Phase 0, 30.3 |
| 05 | `prompts/PROMPT_05_MULTI_TENANCY.md` | Database-per-school multi-tenancy, resolver, provisioning, tenant-aware queues and isolation suite | 0 | multi-tenancy-specialist, database-architect, security-engineer | 9.1–9.9, 18.1, 33.6 |
| 06 | `prompts/PROMPT_06_AUTHENTICATION_MFA.md` | Authentication, mandatory MFA, sessions and device registration | 0 | identity-access-specialist, security-engineer | 14.6.1, 16.2, 18.3, 18.5, D-61 |
| 07 | `prompts/PROMPT_07_AUTHORIZATION_DOMAINS.md` | Four authorization domains, permission catalogs, assignment and geographic scope | 0 | identity-access-specialist, security-engineer, code-reviewer | 8.4, 8.6.5, 16, 18.4 |
| 08 | `prompts/PROMPT_08_FEATURE_ACTIVATION.md` | Central feature catalog and activation framework | 0 | laravel-backend-engineer, chief-architect | 8.7, 29.B, D-04, D-49, D-66 |
| 09 | `prompts/PROMPT_09_DESIGN_SYSTEM_UI.md` | AfroLandTech design system, component library and dashboard layouts | 0 | ux-accessibility-designer, livewire-frontend-engineer | 30, 24.1 |
| 10 | `prompts/PROMPT_10_GEOGRAPHIC_REGISTRIES.md` | County/district/school registries, permanent codes and governance assignments | 0 | database-architect, laravel-backend-engineer | 8.5, 8.6.4, D-39, D-52 |
| 11 | `prompts/PROMPT_11_BACKUP_MONITORING_BASELINE.md` | Backup, restore, monitoring and KVM 4 provisioning baseline (Phase 0 exit) | 0 | infrastructure-dr-engineer, devops-container-engineer | 9.6, 19, 19.2, 19.3, 27 Phase 0 exit |
| 12 | `prompts/PROMPT_12_PLATFORM_ONBOARDING.md` | Central Platform administration, school onboarding and provisioning | 1 | laravel-backend-engineer, multi-tenancy-specialist | 8.2–8.5, 9.9, 15.7, 30.3 |
| 13 | `prompts/PROMPT_13_TENANT_LIFECYCLE_EXPORT.md` | Tenant lifecycle, offboarding, retention, deletion approval and tenant DB export | 0–1 | multi-tenancy-specialist, infrastructure-dr-engineer, security-engineer | 9.10, 19.1, D-20–D-27, D-45–D-47 |
| 14 | `prompts/PROMPT_14_SCHOOL_NETWORK_MAP.md` | School location verification and self-hosted School Network Map | 1 | laravel-backend-engineer, devops-container-engineer, security-engineer | 8.8, 18.8, D-07, D-62 |
| 15 | `prompts/PROMPT_15_ACADEMIC_STRUCTURE.md` | School configuration, academic years, versioned/lockable structure, levels and curriculum | 1 | academic-rules-specialist, laravel-backend-engineer | 9.11, 10.3, 10.3.2 |
| 16 | `prompts/PROMPT_16_LEARNER_IDENTITY_STUDENTS.md` | Learner Identity Service, Student IDs, students, guardians, admissions | 1 | laravel-backend-engineer, database-architect, multi-tenancy-specialist | 10.2, D-08, D-52 |
| 17 | `prompts/PROMPT_17_CLASSES_TIMETABLE_STAFF.md` | Classes, subjects, timetable, Class Sponsors and base staff records (Phase 1 exit) | 1 | laravel-backend-engineer, academic-rules-specialist | 10.1, 10.3, 10.3.1, 10.10 |
| 18 | `prompts/PROMPT_18_NOTIFICATION_ENGINE_SMS.md` | Notification Engine and central SMS credit ledger | 2 | integrations-notification-engineer, financial-integrity-specialist | 12, D-28–D-32 |
| 19 | `prompts/PROMPT_19_ATTENDANCE.md` | Student and staff attendance | 2 | laravel-backend-engineer, livewire-frontend-engineer | 10.5, 14.5 |
| 20 | `prompts/PROMPT_20_ASSESSMENT.md` | Grade submission, examinations, formulas, components and descriptive assessment | 2 | academic-rules-specialist, laravel-backend-engineer | 10.4.1–10.4.3, 10.4.6, 10.4.7, 10.4.11, 10.4.12 |
| 21 | `prompts/PROMPT_21_RESULTS_GRADE_SHEETS.md` | Results, the three grade sheets, ranking and grade change alerts | 2 | academic-rules-specialist, livewire-frontend-engineer | 10.4.4, 10.4.5, 10.4.9 |
| 22 | `prompts/PROMPT_22_PROMOTION_GRADUATION.md` | Promotion engine, simulation, vacation school and graduation (Phase 2 exit) | 2 | academic-rules-specialist, qa-automation-engineer | 10.4.8, 10.4.10 (graduation), 10.4.13 |
| 23 | `prompts/PROMPT_23_SCHOOL_FINANCE.md` | School fees, billing, payments, financial categories and dual currency | 3 | financial-integrity-specialist, laravel-backend-engineer | 10.6, 10.6.1, 10.6.2, 10.6.7 |
| 24 | `prompts/PROMPT_24_FUNDS_BUDGETS_ACCOUNTING.md` | Funds, budgets, procurement, accounting foundation and the D-71 line | 3 | financial-integrity-specialist, laravel-backend-engineer | 10.6.4–10.6.6, 10.6.8, 11.10 |
| 25 | `prompts/PROMPT_25_HR_PAYROLL.md` | Human Resources expansion and Staff Payroll | 3 | laravel-backend-engineer, financial-integrity-specialist | 10.10, 11.8 |
| 26 | `prompts/PROMPT_26_SUBSCRIPTION_BILLING.md` | Per-student subscription billing and Mobile Money service (Phase 3 exit) | 3 | financial-integrity-specialist, integrations-notification-engineer | 13, D-33–D-35, D-67, D-68 |
| 27 | `prompts/PROMPT_27_ACADEMIC_DOCUMENTS.md` | Academic documents, issued registry, verification index, document portal, holds | 4 | laravel-backend-engineer, security-engineer | 10.4.10, 10.6.3, 15.4, 15.8, D-40, D-43, D-44, D-51 |
| 28 | `prompts/PROMPT_28_STUDENT_TRANSFERS.md` | Student transfers and the Transfer Verification Service | 4 | multi-tenancy-specialist, security-engineer | 10.9, 15.9, D-27, D-57 |
| 29 | `prompts/PROMPT_29_COMMUNICATION_PORTALS.md` | Communication modules, memos and portals | 4 | livewire-frontend-engineer, integrations-notification-engineer | 10.7, 10.7.1, 10.8 |
| 30 | `prompts/PROMPT_30_PWA_OFFLINE.md` | PWA shell, offline workflows and device console (Phase 4 exit) | 4 | pwa-offline-specialist, security-engineer | 14, D-41, D-42 |
| 31 | `prompts/PROMPT_31_ONLINE_LEARNING.md` | Lightweight Online Learning (Phase 4A) | 4A | laravel-backend-engineer, livewire-frontend-engineer | 10.11.1–10.11.6, 10.11.10–10.11.15 |
| 32 | `prompts/PROMPT_32_LIVE_CLASSROOM.md` | Live Virtual Classroom with Jitsi Meet (Phase 4B) | 4B | integrations-notification-engineer, infrastructure-dr-engineer, security-engineer | 10.11.7–10.11.9, 10.11.12, D-53–D-55 |
| 33 | `prompts/PROMPT_33_PUBLIC_WEBSITES.md` | School websites, central public website, directory, public map and onboarding applications | 5 | livewire-frontend-engineer, ux-accessibility-designer | 15.1–15.3, 15.5–15.7, 15.10, D-22 |
| 34 | `prompts/PROMPT_34_EDUCATION_GOVERNANCE.md` | Education governance reporting, aggregation, suppression and grants (Phase 5 exit) | 5 | reporting-governance-specialist, security-engineer | 8.6, 17, D-58, D-59, D-69, D-70 |
| 35 | `prompts/PROMPT_35_EXTENDED_OPERATIONS_A.md` | Transportation, library, hostel, inventory, procurement activation, student ID cards | 6 | laravel-backend-engineer, pwa-offline-specialist | 11.1–11.4, 11.7, 11.10 |
| 36 | `prompts/PROMPT_36_EXTENDED_OPERATIONS_B.md` | Discipline, clinic, welfare, infrastructure, feeding, inspection, grants, alumni, activities, guidance (Phase 6 exit) | 6 | laravel-backend-engineer, security-engineer | 11.5, 11.6, 11.9–11.17, 11.9, 11.11–11.17 |
| 37 | `prompts/PROMPT_37_REPORTING_ANALYTICS.md` | Reporting service consolidation and platform analytics | 2–5 | reporting-governance-specialist | 17, 17.4, 29.A |
| 38 | `prompts/PROMPT_38_SECURITY_PRIVACY_HARDENING.md` | Security and privacy hardening | Continuous | security-engineer, identity-access-specialist | 18, 24, D-60 |
| 39 | `prompts/PROMPT_39_INFRASTRUCTURE_DR_CAPACITY.md` | Infrastructure, disaster recovery drills and capacity testing | Continuous | infrastructure-dr-engineer, performance-engineer | 19, 19.2–19.4, 23, 24.1 |
| 40 | `prompts/PROMPT_40_EXTERNAL_INTEGRATIONS.md` | External integration readiness and production adapters | Continuous | integrations-notification-engineer, security-engineer | 20, 12.4, 13.4, 26.2 |
| 41 | `prompts/PROMPT_41_SYSTEM_WIDE_TESTING.md` | System-wide testing and Section 33.6 must-pass suite | Pre-pilot | qa-automation-engineer, ux-accessibility-designer | 33.6, 24, 30.5 |
| 42 | `prompts/PROMPT_42_SECURITY_AUDIT_PENTEST.md` | Independent security audit and authorized penetration test | Pre-pilot | penetration-tester, security-engineer, code-reviewer | 18, 15.4.3, 18.6 |
| 43 | `prompts/PROMPT_43_PRODUCTION_DEPLOYMENT.md` | Production deployment on the Hostinger KVM 4 VPS (explicit authorization required) | Pre-pilot | infrastructure-dr-engineer, devops-container-engineer | 9.6, 19.2, 33.6 |
| 44 | `prompts/PROMPT_44_PILOT_ROLLOUT.md` | Pilot school rollout | Pilot | project-orchestrator, ux-accessibility-designer, infrastructure-dr-engineer | 2, 23, 27, 33.6 |
| 45 | `prompts/PROMPT_45_PHASE7_EXPANSION.md` | Phase 7 advanced intelligence and expansion (trigger-driven) | 7 | chief-architect, reporting-governance-specialist | 27 Phase 7, 28, D-28 |
| 46 | `prompts/PROMPT_46_DOCUMENTATION_HANDOVER.md` | Documentation and handover | Handover | documentation-engineer | 30.3, 33 |
| 47 | `prompts/PROMPT_47_FINAL_SYSTEM_ACCEPTANCE.md` | Final system acceptance and production readiness | Acceptance | chief-architect, requirements-traceability-analyst, qa-automation-engineer | All: 21.1, 22.1, 25.1, 26.0, 29, 32, 33, 33.3, 33.4, 33.6, 33.7 |
