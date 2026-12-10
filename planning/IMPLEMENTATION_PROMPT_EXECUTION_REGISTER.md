# Implementation Prompt Execution Register

Claude Code updates one row at the end of every prompt (status, dates, commit, evidence path). Allowed statuses: `Not started`, `In progress`, `Blocked (reason)`, `Passed`, `Passed with recorded deferrals`.
A prompt may be marked `Passed` only when every acceptance criterion has evidence under `docs/evidence/PROMPT_NN/`.

| # | Title | Status | Started | Completed | Commit / tag | Evidence | Open deferrals / external blockers |
|---|---|---|---|---|---|---|---|
| 00 | Create the Laravel project sms2.0 and Docker development environment | Passed | 2026-11-25 | 2026-11-25 | fca470e | docs/evidence/PROMPT_00/REPORT.md | None EV-gated; questions Q-001 to Q-004 |
| 01 | Thorough architecture review and implementation blueprint | Passed with recorded deferrals | 2026-11-25 | 2026-11-26 | prompt/01-architecture-review (merged to main) | docs/evidence/PROMPT_01/REPORT.md | AC7 "in CI" deferred to Prompt 03 (Q-087, accepted 2026-11-26); not EV-gated. Open questions acknowledged; see docs/decisions/2026-11-26-prompt-01-closure.md |
| 02 | Claude Code development framework: agents, skills, commands, rules, hooks, MCP | Passed | 2026-11-26 | 2026-11-26 | prompt/02-claude-code-framework (merged to main 2026-11-26) | docs/evidence/PROMPT_02/REPORT.md | None EV-gated. Follow-ups P02-F1–F11 (docs/decisions/2026-11-26-prompt-02-decisions.md); Q-094 raised |
| 03 | Quality gates, test environment and CI pipeline | Passed | 2026-11-26 | 2026-11-26 | prompt/03-quality-gates-ci, PR #1 (https://github.com/Michaelsuah/sms2.0/pull/1), merged to main 2026-11-26 | docs/evidence/PROMPT_03/REPORT.md | None EV-gated. Q-095 answered (0 reviews, checks bind admins). Follow-ups P03-F1–F10 (F9 closed) (docs/decisions/2026-11-26-prompt-03-decisions.md). Closes Q-087 |
| 04 | Application foundation: modular structure, audit log, storage, idempotency, money, errors, exports | Passed | 2026-11-26 | 2026-11-27 | prompt/04-application-foundation, PR #3 (https://github.com/Michaelsuah/sms2.0/pull/3), merged to main 2026-11-27 | docs/evidence/PROMPT_04/REPORT.md | AC1–AC8 pass; CI green (run 45956834111). None EV-gated. Q-096 answered (D4-1). Follow-ups P04-F1–F17 (docs/decisions/2026-11-26-prompt-04-decisions.md); school-file download partial until Prompt 05 |
| 05 | Database-per-school multi-tenancy, resolver, provisioning, tenant-aware queues and isolation suite | Passed | 2026-11-27 | 2026-11-27 | prompt/05-multi-tenancy, PR #4 (https://github.com/Michaelsuah/sms2.0/pull/4), merged to main 2026-11-27 | docs/evidence/PROMPT_05/REPORT.md | AC1–AC6 pass; isolation 57/57; CI green (run 45971609130). None EV-gated. D5-1 and D5-2 (Q-099) answered and confirmed by PR approval; Q-097, Q-098 open with safe defaults. Follow-ups P05-F1–F14 (docs/decisions/2026-11-27-prompt-05-decisions.md) |
| 06 | Authentication, mandatory MFA, sessions and device registration | Passed | 2026-11-27 | 2026-11-27 | prompt/06-authentication-mfa (code 8aa2d94), PR #6 (https://github.com/Michaelsuah/sms2.0/pull/6), merged to main (confirmed from origin/main on 2026-12-09) | docs/evidence/PROMPT_06/REPORT.md | AC1–AC6 pass; isolation 68/68; E2E 17/17. Partial requirements: AUT-02 SMS delivery gated by EV-10 (fake gateway, SMS hidden outside local/testing); AUT-04 console in Prompt 30. Decisions D6-1–D6-5 answered in session; follow-ups P06-F1–F17 (docs/decisions/2026-11-27-prompt-06-decisions.md). Manual authenticator-app check (§13) for a person |
| 07 | Four authorization domains, permission catalogs, assignment and geographic scope | Passed | 2026-11-27 | 2026-12-01 | prompt/07-authorization-domains (code d9a154a), PR #7 (https://github.com/Michaelsuah/sms2.0/pull/7), merged to main (confirmed from origin/main on 2026-12-09) | docs/evidence/PROMPT_07/REPORT.md | AC1–AC6 pass; matrix 32 roles × 61 routes = 1,952 cells; isolation 72/72; E2E 17/17. Partial requirements with named owners: AUZ-03 (16/15/17), AUZ-04 (10/14/34), AUZ-05 (12), SEC-06 (D-60 wiring in 13–34). Fail-closed stubs wired in 08/10/16. Questions Q-100–Q-104 (Q-104 needs a decision); Q-075/Q-077 safe defaults applied. Follow-ups P07-F1–F10. Manual §13 check for a person |
| 08 | Central feature catalog and activation framework | Passed with recorded deferrals | 2026-12-01 | 2026-12-01 | prompt/08-feature-activation (code e19dc29), PR #8 (https://github.com/Michaelsuah/sms2.0/pull/8), merged to main 2026-12-01 (dfcda52); CI green (9/9 checks) | docs/evidence/PROMPT_08/REPORT.md | AC1–AC5 pass; 81 catalog entries (B 13, C 50, P 18); Pest 754, isolation 80/80, E2E 17/17; reviews: architecture, code and security approved after re-verification. Recorded deferrals: notice delivery (P08-F1, Prompt 18), manual §13 check (P08-F8). Questions Q-105–Q-111. Follow-ups P08-F1–F8 |
| 09 | AfroLandTech design system, component library and dashboard layouts | Passed with recorded deferrals | 2026-12-01 | 2026-12-01 | prompt/09-design-system-ui (code 89b14db), PR #10 (https://github.com/Michaelsuah/sms2.0/pull/10), merged to main 2026-12-01 (7112a82) | docs/evidence/PROMPT_09/REPORT.md | AC1–AC6 pass; Pest 912, isolation 85/85, E2E 51/51, scans clean; reviews (code, security) resolved. Decisions D9-1 (Dashboard pilot, P08 AC1 amended), D9-2 (own Toastr-style toast). Questions Q-112–Q-114. Follow-ups P09-F1–F7 (placeholders replaced by owning prompts; CSP header in 38). Manual §13 phone check for a person (P09-F6) |
| 10 | County/district/school registries, permanent codes and governance assignments | Passed with recorded deferrals | 2026-12-01 | 2026-12-02 | prompt/10-geographic-registries (code 53aa5e8, tests 19c8b83), PR #11 (https://github.com/Michaelsuah/sms2.0/pull/11), merged to main (confirmed from origin/main on 2026-12-09) | docs/evidence/PROMPT_10/REPORT.md | AC1–AC5 pass; Pest 989, isolation 91, E2E 51/51, scans clean; concurrency 50/50 unique (schools, districts); reviews (code, security) approve with changes, all resolved. Gated-EV: EV-05 (official county order/lists; interim: import in AfroLandTech's order, "AfroLandTech-maintained" label), EV-06/D-70 (reference required now; gating in 34). Questions Q-115–Q-119. Follow-ups P10-F1–F11. Manual §13 check for a person (P10-F9) |
| 11 | Backup, restore, monitoring and KVM 4 provisioning baseline (Phase 0 exit) | Passed with recorded deferrals | 2026-12-02 | 2026-12-02 | prompt/11-backup-monitoring (code db9b1f4, tests 5d416b3), PR #12 (https://github.com/Michaelsuah/sms2.0/pull/12), merged to main (confirmed from origin/main on 2026-12-09) | docs/evidence/PROMPT_11/REPORT.md | AC1–AC5 pass; Phase 0 exit signed off (docs/evidence/PHASE_0_EXIT.md, with conditions). Backup suite 68/68, alerts 32/64 cases, live alert drill 3/3, infra 31/31, isolation 97; restore drill 11 s / 27 s vs 4 h RTO, 5 s measured loss vs 1 h RPO. Reviews: code (approve with nits, fixed), security (pass, non-blocking), architecture (pass with A-1–A-4; A-3 done). Gated-EV: EV-20/EV-21 (no VPS; Q-084 (a), D11-1 → Prompt 43). Manual §13 restore by a person open (D11-2). Questions Q-120–Q-122. Follow-ups P11-F1–F12 (P11-F10 before the first real provisioning run) |
| 12 | Central Platform administration, school onboarding and provisioning | Passed with recorded deferrals | 2026-12-02 | 2026-12-02 | prompt/12-platform-onboarding (code 371624d, tests d124b05, review fixes 7b84a28), PR #14 (https://github.com/Michaelsuah/sms2.0/pull/14), merged to main (confirmed from origin/main on 2026-12-09) | docs/evidence/PROMPT_12/REPORT.md | AC1–AC5 pass; Pest 1,123, isolation 104, E2E 55/55 (onboarding journey on desktop and mobile), scans clean; reviews: code (request changes → resolved), security (pass with changes → resolved). Decisions D12-1–D12-4 (docs/decisions/2026-12-02-prompt-12-decisions.md); Q-123–Q-127. Deferrals: applicant notices (P12-F2, 18), initial SMS allocation (P12-F3, 18), academic structure (P12-F4, 15), placeholders (P12-F5). Manual §13 check for a person (P12-F1). Follow-ups P12-F1–F10 |
| 13 | Tenant lifecycle, offboarding, retention, deletion approval and tenant DB export | Passed with recorded deferrals | 2026-12-02 | 2026-12-03 | prompt/13-tenant-lifecycle (code 11a2d62, tests 81edfab, docs 2746cbe; answers: code ff418c4, tests eec0703, docs 05d27e2), PR #15 (https://github.com/Michaelsuah/sms2.0/pull/15), merged to main (confirmed from origin/main on 2026-12-09) | docs/evidence/PROMPT_13/REPORT.md | AC1–AC5 pass; Pest 1,197, isolation 112, E2E 59/59, backup suite 86/86, scans clean; reviews: code (request changes → resolved), security (changes required → resolved), architecture (pass with conditions → met). Decisions D13-1–D13-4 (docs/decisions/2026-12-02-prompt-13-decisions.md); Q-128–Q-134 answered 3 Dec 2026 (docs/decisions/2026-12-03-prompt-13-answers.md: verified-retention flag, EV-01 evidence package, school reactivation request; P13-F8 closed); deferrals P13-F1–P13-F13 except P13-F8 (P13-F13 manual §13 check by a person) |
| 14 | School location verification and self-hosted School Network Map | Passed with recorded deferrals | 2026-12-03 | 2026-12-08 | prompt/14-school-network-map, rebased onto main after PRs #16 and #17 (start 24b89a3, code 67c18bb + 5348651, tests 1d55b27, docs ecc705c, evidence b07f44c), PR #18 (https://github.com/Michaelsuah/sms2.0/pull/18), merged to main (confirmed from origin/main on 2026-12-09) | docs/evidence/PROMPT_14/REPORT.md | AC1–AC4 pass; Pest 1,315, isolation 119, E2E 61/61, maps-test 28/28, infra 31/31, backup 86/86, monitoring tests pass, scans clean (sms20-tiles 0 HIGH/CRITICAL, D14-5); reviews: code (nothing blocking → resolved), security (nothing blocking → resolved), architecture (approve with conditions → met). Deferrals: §13 manual phone check open (MANUAL_CHECK.md); MAP-02 KVM 4 deployment (43, P14-F3); MAP-03 public map (33, EV-12); MAP-05 licence verification EV-12 and capacity review (46); P14-F1–F9. Questions Q-135–Q-140 (safe defaults applied). Decisions D14-1–D14-5 (docs/decisions/2026-12-03-prompt-14-decisions.md) |
| 15 | School configuration, academic years, versioned/lockable structure, levels and curriculum | Passed with recorded deferrals | 2026-12-08 | 2026-12-08 | prompt/15-academic-structure (code 17f8960, tests 0f4e714 + bbd4d85, docs f224eaf, review fixes 04811d5), PR #20 (https://github.com/Michaelsuah/sms2.0/pull/20), merged to main (confirmed from origin/main on 2026-12-09) | docs/evidence/PROMPT_15/REPORT.md | AC1–AC4 pass; Pest 1,379, isolation 127, E2E 63/63 (builder journey on desktop and mobile), scans clean; reviews: code (request changes → resolved), security (no critical/high; S15-1 fixed, S15-2 interim + Q-144), architecture (approve with conditions → met). Decisions D15-1–D15-3; Q-141–Q-147. D-60 row 10 wired; P12-F4 closed. Deferrals: real lock triggers (P15-F2/F3, 19/20), subjects (P15-F4, 17), rules (P15-F5, 22), SMS templates and channel preferences (P15-F1, 18). Manual §13 check for a person (P15-F8). Follow-ups P15-F1–F12 |
| 16 | Learner Identity Service, Student IDs, students, guardians, admissions | Passed with recorded deferrals | 2026-12-08 | 2026-12-09 | prompt/16-learner-identity-students (code a855893, tests 48dcd87, docs a2c7bcc, evidence 2379947), PR #21 (https://github.com/Michaelsuah/sms2.0/pull/21), merged to main (confirmed from origin/main on 2026-12-09) | docs/evidence/PROMPT_16/REPORT.md | AC1–AC5 pass; Pest 1,468, isolation 138, E2E 65/65 (registrar journey on desktop and mobile), scans clean; 100-process concurrency test: ALT-2026-00000001…00000100, per-school Student IDs gap-free (34/33/33). Reviews: code (request changes → 3 blocking fixed), security (no critical/high; S16-2 fixed, S16-1 fixed, rule confirmed D16-1), architecture (approve with conditions → met). D-60 row 3 wired (one transaction). Decisions D16-1 (Q-150: identifier alone reveals no learner) and D16-2 (Q-151: Teacher sees no student records until Prompt 17). Open questions Q-148 (consequence added), Q-149, Q-152–Q-154. Deferrals: previous-school documents (P16-F4), notifier channels (P16-F2, 18), workflow statuses (22/28). Manual §13 check for a person (P16-F9). Follow-ups P16-F1–P16-F21 |
| 17 | Classes, subjects, timetable, Class Sponsors and base staff records (Phase 1 exit) | In progress | 2026-12-09 | | prompt/17-classes-timetable-staff | docs/evidence/PROMPT_17/ | Decisions D17-1–D17-4 answered in session (docs/decisions/2026-12-09-prompt-17-decisions.md) |
| 18 | Notification Engine and central SMS credit ledger | Not started | | | | docs/evidence/PROMPT_18/ | |
| 19 | Student and staff attendance | Not started | | | | docs/evidence/PROMPT_19/ | |
| 20 | Grade submission, examinations, formulas, components and descriptive assessment | Not started | | | | docs/evidence/PROMPT_20/ | |
| 21 | Results, the three grade sheets, ranking and grade change alerts | Not started | | | | docs/evidence/PROMPT_21/ | |
| 22 | Promotion engine, simulation, vacation school and graduation (Phase 2 exit) | Not started | | | | docs/evidence/PROMPT_22/ | |
| 23 | School fees, billing, payments, financial categories and dual currency | Not started | | | | docs/evidence/PROMPT_23/ | |
| 24 | Funds, budgets, procurement, accounting foundation and the D-71 line | Not started | | | | docs/evidence/PROMPT_24/ | |
| 25 | Human Resources expansion and Staff Payroll | Not started | | | | docs/evidence/PROMPT_25/ | |
| 26 | Per-student subscription billing and Mobile Money service (Phase 3 exit) | Not started | | | | docs/evidence/PROMPT_26/ | |
| 27 | Academic documents, issued registry, verification index, document portal, holds | Not started | | | | docs/evidence/PROMPT_27/ | |
| 28 | Student transfers and the Transfer Verification Service | Not started | | | | docs/evidence/PROMPT_28/ | |
| 29 | Communication modules, memos and portals | Not started | | | | docs/evidence/PROMPT_29/ | |
| 30 | PWA shell, offline workflows and device console (Phase 4 exit) | Not started | | | | docs/evidence/PROMPT_30/ | |
| 31 | Lightweight Online Learning (Phase 4A) | Not started | | | | docs/evidence/PROMPT_31/ | |
| 32 | Live Virtual Classroom with Jitsi Meet (Phase 4B) | Not started | | | | docs/evidence/PROMPT_32/ | |
| 33 | School websites, central public website, directory, public map and onboarding applications | Not started | | | | docs/evidence/PROMPT_33/ | |
| 34 | Education governance reporting, aggregation, suppression and grants (Phase 5 exit) | Not started | | | | docs/evidence/PROMPT_34/ | |
| 35 | Transportation, library, hostel, inventory, procurement activation, student ID cards | Not started | | | | docs/evidence/PROMPT_35/ | |
| 36 | Discipline, clinic, welfare, infrastructure, feeding, inspection, grants, alumni, activities, guidance (Phase 6 exit) | Not started | | | | docs/evidence/PROMPT_36/ | |
| 37 | Reporting service consolidation and platform analytics | Not started | | | | docs/evidence/PROMPT_37/ | |
| 38 | Security and privacy hardening | Not started | | | | docs/evidence/PROMPT_38/ | |
| 39 | Infrastructure, disaster recovery drills and capacity testing | Not started | | | | docs/evidence/PROMPT_39/ | |
| 40 | External integration readiness and production adapters | Not started | | | | docs/evidence/PROMPT_40/ | |
| 41 | System-wide testing and Section 33.6 must-pass suite | Not started | | | | docs/evidence/PROMPT_41/ | |
| 42 | Independent security audit and authorized penetration test | Not started | | | | docs/evidence/PROMPT_42/ | |
| 43 | Production deployment on the Hostinger KVM 4 VPS (explicit authorization required) | Not started | | | | docs/evidence/PROMPT_43/ | |
| 44 | Pilot school rollout | Not started | | | | docs/evidence/PROMPT_44/ | |
| 45 | Phase 7 advanced intelligence and expansion (trigger-driven) | Not started | | | | docs/evidence/PROMPT_45/ | |
| 46 | Documentation and handover | Not started | | | | docs/evidence/PROMPT_46/ | |
| 47 | Final system acceptance and production readiness | Not started | | | | docs/evidence/PROMPT_47/ | |

## D-60 maker-checker wiring

Prompt 07 (AC5) built the reusable framework: `App\Modules\Authorization\Approvals\ApprovalService`, `ApprovalOperation`, central `central_approval_requests` and per-school `approval_requests` (ADR 0010 §7). The requester can never approve; the approver holds the approver permission at approval time; the request is bound to its exact payload, expires, and is used once; no configured threshold means two people always. Each owning prompt wires its operation to its module and adds its own requester ≠ approver test (security plan §5.4). Status is updated by the owning prompt.

| # | Operation (§18.5, D-60) | Key | Owning prompt | Default approver permission | Status |
|---|---|---|---|---|---|
| 1 | Tenant deletion | `tenant_deletion` | 13 | platform `tenant.approve_deletion` (with a Super Administrator, D-21) | **Wired in 13 ✔** — `DeletionWorkflow` with the append-only `deletion_approvals` table (two capacities, which the one-permission framework cannot express; same rules: no self-approval, refusal audited outside the transaction + security alert, one decision per person). ADR 0018 §8 |
| 2 | Manual tenant export | `manual_tenant_export` | 13 | platform `tenant.export_approve` | **Wired in 13 ✔** — `ManualExports` through `ApprovalService` (`ManualTenantExport`); the agent still refuses a manual job without a distinct approver |
| 3 | Learner identity merge/correction | `learner_identity_change` | 16 | platform `learner_identity.manage` | **Wired in 16 ✔** — `IdentityChanges` through `ApprovalService` (`LearnerIdentityChange`): a reviewer proposes a merge, correction or unmerge (payload-bound), a different holder of `learner_identity.manage` approves after re-confirming, then the decision, `consume` and the change are one central transaction (review C16-1: a failed execution rolls the approval back and the change stays decidable; expiry and withdrawal close it, C16-2); the proposer, review-only, school and governance accounts are refused (`Ac3MatchingMergeTest`). ADR 0021 §8 |
| 4 | Subscription refunds, reversals and manual payment verification above a threshold | `subscription_payment_control` | 26 | platform `billing.refund` (verification: `billing.verify`) | Framework ready; wiring in 26 |
| 5 | Restricted-fund transfers | `restricted_fund_transfer` | 24 | school `finance.fund_transfer` | Framework ready; wiring in 24 |
| 6 | School payments above a threshold | `school_payment` | 24 | school `finance.expenditure_approve` | Framework ready; wiring in 24 |
| 7 | Transcript, diploma and transfer-certificate issuance and reissue | `academic_document_issuance` | 27 | school `documents.approve` | Framework ready; wiring in 27 |
| 8 | Location verification (capturer cannot verify) | `location_verification` | 14 | platform `location.verify` | **Wired in 14 ✔** — `SchoolLocations` through `ApprovalService`: the maker and every contributor (onboarding creator, editors, provisioner) are refused, audited outside the transaction and alerted; makers may be platform (`onboarding.manage`) or school (`location.propose_correction`) through `ApprovalOperation::requesterDomains()`; requests wait 90 days through the new `open(..., ttlHours:)` argument (framework default unchanged). ADR 0019 §3 |
| 9 | Grants of identifiable-record access to governance users | `identifiable_record_grant` | 34 | platform `governance.grant_records` | Framework ready; wiring in 34 |
| 10 | Changes to locked academic structures | `locked_structure_change` | 15 | school `academic.structure_correction_approve` | **Wired in 15 ✔** — `StructureCorrections` through `ApprovalService` (`LockedStructureChange`): the requester is refused by the framework outside our transaction (audited, alert); decision, consumption and the in-place change commit in one transaction; payload bound to the base version and the new configuration |

## Prompt 07 fail-closed stubs ("wired in NN")

These are deliberate fail-closed defaults, not finished features. Each is replaced by its owning prompt.

| Stub | Behaviour now | Wired in |
|---|---|---|
| ~~`FailClosedFeatureGate`~~ (`ModulePolicy::featureAllows`) | **Replaced in Prompt 08** by `RuntimeFeatureGate` (ADR 0011); the stub and its test allow-list are removed | 08 ✔ |
| ~~`NoGeoAssignments`~~ (`GeoScope::for`) | **Replaced in Prompt 10** by `RegistryGeoAssignments` (ADR 0013): scope comes from the central governance assignment records; the stub is removed | 10 ✔ |
| `NoGuardianLinks` (parent "own linked students" scope) | Links nobody → parents see no student record | 16 |
| ~~Assignment class/subject/year references~~ | **Replaced in Prompt 17** by `class_subject_assignments` and `class_sponsor_assignments` with foreign keys to years, classes, subjects and staff, read through `SchoolAssignments` (ADR 0022 §4); the `assignments` table is dropped | 17 ✔ |

## Prompt 07 follow-ups (architecture review C-4 and later reviews)

| ID | Follow-up | Prompt |
|---|---|---|
| P07-F1 | Public domain (§16.3 domain 4) route group with its own domain check and a test; AC1 checks the three signed-in domains and the unauthenticated public pages only | 33 |
| P07-F2 | School-facing view of the support-access history (AUZ-05) and the role/grant screens with `identity.recent` (Q-078, P06-F3/F4) | 12 |
| P07-F3 | D-21 tenant deletion: a Super Administrator plus a different holder of `tenant.approve_deletion`; `ApprovalService` needs per-approver qualification (architecture review R-4) | 13 ✔ (two capacities in `deletion_approvals`, ADR 0018 §8) |
| P07-F4 | Feature-aware route permission check, or an arch rule that module routes also go through a policy (architecture review R-5) | 08 ✔ done: `authz.permission` checks the permission's feature state |
| P07-F5 | Strengthen the governance geo-scope arch test to every query method once real repositories exist (architecture review R-2) | 14 ✔ (`tests/Arch/GovernanceGeoScopeTest.php`: every public method of a `GeoScopedRepository` applies `scoped()` itself or through a method of its class; covers `GovernanceSchoolGeo`, `ScopedSchools` and the fixture); 34 adds its repositories under the same test |
| P07-F6 | Reconcile catalog feature keys with the Prompt 08 feature catalog | 08 ✔ done: permission catalog v2; sync refuses unknown feature keys |
| P07-F7 | Memoise `ScopeEvaluator::covers()` per request (or batch scope queries) before list pages run a policy per row; index `PermissionCatalog` lookups by key (code review N1, N2) | 17 ✔ (assignments memoised per school, user and day; list pages narrow one query, ADR 0022 §4) |
| P07-F8 | Restrict who may build a `GeoScope` directly (`GeoScope::of()`), with an arch rule, once governance repositories exist (security review S7-9, code review N5) | 34 |
| P07-F9 | Approver routes add MFA and `identity.recent`; each owning prompt checks the requester's own permission before `ApprovalService::open()` (security review S7-11, code review N8) | 13–34 |
| P07-F10 | Decide Q-104 (segregation per person); if (a), add the operation to the maker-checker framework | 12/38 |

## Prompt 08 follow-ups (docs/decisions/2026-12-01-prompt-08-decisions.md)

| ID | Follow-up | Prompt |
|---|---|---|
| P08-F1 | Bind the Notification Engine as `FeatureNoticeChannel` (in-app first; SMS by configuration, §12.6) and resolve the school administrators as recipients. Until then feature notices are only logged (**recorded deferral: no notice reaches a person**); also notice idempotency (code N4), grant-expiry warning (arch R-3), reason wording (SEC8-N2/N6) | 18 |
| P08-F2 | Modules implement `PendingItemsProvider`: scheduled SMS (18), unposted payroll runs (25), scheduled live classes (32), open purchase requests (35) | 18, 25, 32, 35 |
| P08-F3 | Each module prompt moves its catalog entry to Pilot, declares `feature:<key>,<mode>` on its routes, `featureKey()` on its Livewire components and `FeatureAwareJob` on its jobs | 09–36 |
| P08-F4 | Export on request for Inactive modules uses `FeatureAction::ArchiveExport` | 13 ✔ (`StructuredExports::generate`) |
| P08-F5 | Usage reports beyond adoption counts (§8.7.2 "usage and adoption reports") | 37 |
| P08-F6 | Restyle the feature screens with the component library; add them to the Playwright + axe suite; compute the resolver context once per render (code N5) | 09 |
| P08-F7 | Governance requests that concern a specific school evaluate that school's state (D8-3) | 34 |
| P08-F8 | Manual §13 check (demo1/demo2) by a person: `docs/evidence/PROMPT_08/MANUAL_CHECK.md` | AfroLandTech |

## Prompt 10 follow-ups (docs/decisions/2026-12-01-prompt-10-decisions.md)

| ID | Follow-up | Prompt |
|---|---|---|
| P10-F1 | Onboarding creates the school record and the tenant together; `tenants.school_code` → `schools.code` foreign key; onboarding profile (category, levels, location, enrolment estimate, Principal history, photos) | 12 |
| P10-F2 | Deliver code-limit warnings and vacancy flags to people through the Notification Engine | 18 |
| P10-F3 | D-70 in full: Ministry dashboards on demonstration data until the authorization exists (EV-06) | 34 |
| P10-F4 | Governance repositories map district/county to `CurrentDistrict::asOf()` (D-39); build scope from user + date like `ScopedSchools` | 14 ✔ (`GovernanceSchoolGeo`: `GeoScope::for($user, $on)` and `CurrentDistrict::asOf($on)` on the same date, ADR 0019 §4); 34 |
| P10-F5 | Student ID generator uses `StudentIdPrefix::fromSchoolCode()` with the code at issue time | 16 |
| P10-F6 | Platform search by category, level, tenant and subscription status; GEO-05 aggregates | 12, 37 |
| P10-F7 | Counters after a restore never move behind issued codes (Q-023) | 11 |
| P10-F8 | Show the Principal's governance assignment with the school-side governance identity link | 12 |
| P10-F9 | Manual §13 check by a person (`docs/evidence/PROMPT_10/MANUAL_CHECK.md`) | AfroLandTech |
| P10-F10 | Database triggers refusing any change to registry codes, sequences and parents | 38 |
| P10-F11 | Make `tests/Arch/ViewsAndComponentsTest.php` independent of test order | 41 |

## Prompt 17 closures and moves (docs/decisions/2026-12-09-prompt-17-decisions.md, D17-4)

| ID | Outcome |
|---|---|
| P07-F7, Prompt 07 assignment references | Done in Prompt 17 (see above) |
| P15-F4, P15-F9, P15-F10 (Q-147 (a)), P15-F11 | Done in Prompt 17 |
| P16-F1, P16-F16, P16-F18, P16-F21 (D17-1) | Done in Prompt 17 |
| P16-F12, P16-F15, P16-F17, P16-F19, P16-F20 | **Moved to Prompt 41** by AfroLandTech decision D17-4 (9 December 2026): smaller non-security points, done with the Prompt 41 hardening |
| P17-F1 – P17-F6 | New follow-ups: Prompt 18 (contact from the limited learner record), Prompt 22 (promotion ends enrolments), Prompt 41 (retention of the new tables), Prompt 20 (optional subjects per learner, STU-05 remainder), Prompt 19 (module boundaries: shared kernel and an Enrollment Api), Prompt 18 (test-stack school databases are never dropped; interim fix: file-per-table off in the test MySQL) |
