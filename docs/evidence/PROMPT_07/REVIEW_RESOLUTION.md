# Prompt 07 — Review resolution

Three independent reviews of `prompt/07-authorization-domains` (protocol step 13; governance rule 9):

| Review | Report | Verdict |
|---|---|---|
| Architecture (chief-architect) | `docs/reviews/prompt-07-architecture-review.md` | Approve with conditions C-1–C-5 |
| Code (code-reviewer) | `docs/reviews/prompt-07-code-review.md` | Pass with conditions; nothing blocking |
| Security (security-engineer) | `docs/reviews/prompt-07-security-review.md` | No blocking finding; 5 Medium, 5 Low, 4 Info |

Fixes are in commit **d9a154a**. Each fix has a test in `tests/Feature/Authorization/ReviewFixesTest.php` unless another test is named. Status: **Fixed** (code + test), **Recorded** (open question or follow-up with an owner), **Accepted** (documented, no change).

## Architecture review

| ID | Finding | Status | Resolution |
|---|---|---|---|
| C-1 (blocks merge) | Class Sponsor access does not work with the seeded roles: the Teacher template lacked Periodic/Final permissions | **Fixed** | The Teacher template holds all 12 grade-sheet permissions, and the active assignment decides the reach (§10.3.1 "an assignment, not a separate role"). AC3 now uses only seeded templates and checks that a teacher with no assignment sees nothing class-wide |
| C-2 | No `docs/evidence/PROMPT_07/` although the matrix marks rows Done | **Fixed** | This folder: `ACCEPTANCE_CHECKLIST.md`, `test-output/`, `requirement-verification.md`, this file, `REPORT.md` |
| C-3 | Q-100 should name the template choices that go beyond the text | **Recorded** | Q-100 lists export/holds segregation versus §8.4, holds MFA-flagged, Teacher grade sheets, and the §29.C gaps |
| C-4 | Register rows: Public domain route group, support history view, D-21 approver qualification | **Recorded** | P07-F1 (33), P07-F2 (12), P07-F3 (13) |
| C-5 | Who prepares governance reports, and in which domain | **Recorded** | Q-103 (owner AfroLandTech, Prompt 34); safe default: a school-catalog prepare permission |
| R-1 | A revoked link leaves `principal_reporting` working | **Fixed** | School-reporting permissions count only while the link is verified (`Permissions`); AC1 revokes and checks |
| R-2 | The geo-scope arch test is string-based | **Recorded** | P07-F5 (14/34) |
| R-3 | Map MFA-flagged permissions to the D-61 categories | **Fixed** | ADR 0010 §5 table |
| R-4 | D-21 needs per-approver qualification | **Partly fixed / Recorded** | Minimum of 2 approvers for tenant deletion (S7-10); the Super-Administrator-plus-holder qualification is P07-F3 (13) |
| R-5 | `authz.permission` does not check feature state | **Recorded** | P07-F4 (08) |
| R-6 | Minor §29.C gaps | **Partly fixed / Recorded** | Student gets `subscription.initiate` (§29.C ST = I); the rest are listed in Q-100 for their modules |

## Code review

| ID | Finding | Status | Resolution |
|---|---|---|---|
| S1 | A sponsor overlapping a future-dated sponsor; an end before the start | **Fixed** | Overlap check on any running assignment; end ≥ start |
| S2 | Parents and students could be given staff roles; target school not checked | **Fixed** | `Permissions::USER_TYPE_PERMISSIONS` at grant and at check time; a target outside the resolved school is refused (also in `CreateUserCommand`) |
| S3 | Self-granting D-60 approver permissions or support access | **Fixed** (safe default; Q-102) | `RoleManager::isSelfGrantRestricted()`: segregated, every D-60 approver permission, `billing.verify`, `support.access` |
| S4 | Approvals never expire once approved | **Fixed** | Execution window `alt.authorization.approval_execute_within_hours` |
| S5 | Approver permission not validated | **Fixed** | It must exist in the operation's catalog (AC5) |
| S6 | Parent template holds `subscription.initiate` | **Accepted** | §29.C "Subscription payment initiation" PG = I; the template now cites it |
| S7 | `DomainMenu` keeps a request's permissions | **Fixed** | Permissions resolved per call |
| S8 | Console bypasses the grant rules | **Fixed** | `identity:create-user` refuses school-reporting roles without a link and portal violations, and audits each role |
| N1, N2 | Catalog rebuilds; scope not memoised | **Recorded** | P07-F7 (17/21) |
| N3 | A retired key that returns re-grants | **Accepted** | Keys are never reused (catalog rule, documented in `PermissionCatalog`) |
| N4 | Role MFA flag stale after a catalog flip | **Accepted** | `MfaRequirement` checks the permissions directly (ADR 0010 §5); MFA is never lost |
| N5 | `GeoScope::of()` unrestricted | **Recorded** | P07-F8 (34) |
| N6 | Sessions of two domains lock both | **Accepted** | Unreachable without misuse: sign-in pages of another domain are refused, and the Principal's switch signs the source out |
| N7 | Fixture changes a shared template's level | **Accepted** | Test-only; documented as N7-2 |
| N8 | Requester and executor checks | **Fixed / Recorded** | `consume()` checks the executor's domain (S7-1); the requester's own permission is the owning module's job (P07-F9, ADR 0010 §8) |
| N9 | Revoked link | **Fixed** | As R-1 |

## Security review

| ID | Severity | Status | Resolution |
|---|---|---|---|
| S7-1 | Medium | **Fixed** | Envelope hash (operation + subject + payload); `consume()` checks operation, subject, executor domain, suspension and execution window (AC5) |
| S7-2 | Medium | **Fixed** | The link rule applies to the school-reporting permissions, at grant and at check time |
| S7-3 | Medium | **Recorded** (AfroLandTech decision) | Q-104; interim: security alert on every segregated grant, no self-grant; follow-up P07-F10 |
| S7-4 | Medium | **Fixed** | As code S1 |
| S7-5 | Medium | **Partly fixed / Recorded** | Test that `EnsureDomain` and `RequirePermission` are Livewire persistent middleware. A full replay of a signed platform snapshot under a governance session is for the Prompt 42 penetration test |
| S7-6 | Low | **Fixed** | As code S2 |
| S7-7 | Low | **Fixed** | School-side device revocation needs an admin level at least the owner's |
| S7-8 | Low | **Fixed** | As code S7 |
| S7-9 | Low | **Recorded** | P07-F5, P07-F8 |
| S7-10 | Low | **Fixed** | Per-operation minimum approvers; approver permission validated |
| S7-11 | Info | **Recorded** | P07-F9: approver routes add MFA and `identity.recent` in each owning prompt |
| S7-12 | Low | **Addressed** | The reviewers' "cold" failures were concurrent runs on the shared test database. The evidence run (`make test-fast`, which starts and removes its own test stack) is green: 666 + 72 |
| S7-13 | Info | **Accepted** | No remember-me on any guard (ADR 0009 A6) |
| S7-14 | Info | — | Nothing found |

## Open questions raised or updated

Q-100 (templates), Q-101 (governance account administration), Q-102 (self-escalation), Q-103 (report preparation), Q-104 (segregation per person). Q-075 and Q-077 have their safe defaults applied; they are not marked answered.
