# Prompt 08 — Review resolution

Three independent reviews of `prompt/08-feature-activation` (protocol step 13; governance rule 9, authorization is a critical component):

| Review | Report | First verdict | Re-verification |
|---|---|---|---|
| Architecture (chief-architect) | `docs/reviews/prompt-08-architecture-review.md` | Approve with conditions C-1–C-6 | At e7358eb: C-1, C-3, C-4, C-5, R-2 met; C-2a must fix before merge; C-6 before Passed |
| Code (code-reviewer) | `docs/reviews/prompt-08-code-review.md` | Changes requested (B1 blocking; S1–S8) | At e7358eb: **approved for merge with conditions**; new R1–R4 resolved below |
| Security (security-engineer) | `docs/reviews/prompt-08-security-review.md` | Approve with changes (SEC8-S1–S6) | At e7358eb: **approved**; residual Low gaps closed after it (below) |

Fixes are in commits **c72ce9e** (code review), **e7358eb** (architecture and security review) and the final review-fix commit on this branch (C-2a, R-9, the security and code re-verifications). Status: **Fixed** (code + test), **Recorded** (open question or follow-up with an owner), **Accepted** (documented, no change), **Open (nit)**.

## Architecture review

| ID | Finding | Status | Resolution |
|---|---|---|---|
| C-1 | Governance records cited but missing | **Fixed** | ADR 0011 (every undecided choice marked [IMPL-REC]); `docs/decisions/2026-12-01-prompt-08-decisions.md` (D8-1–D8-4, N8-1–N8-10, P08-F1–F7); Q-105–Q-111 in `open-questions.md` |
| C-2 | Catalog and entitlement changes cut access outside the D-66 safeguards | **Fixed** | `UsageGuard` refuses un-releasing a used C entry, a withhold override, removing a used feature from a plan, deactivating a plan, a plan change that loses a used feature, and a dependency that is not Active where used. A released base entry is never un-released (D-49, Q-110). Tests: `ActivationRulesTest`, AC2 |
| C-2a | `revokeOverride` of a Grant still cut access | **Fixed** | `EntitlementService::revokeOverride` refuses while the school uses the feature and neither its active plan nor another grant in force covers it. Test: AC2 condition 2 |
| C-3 | Bulk deactivation without impact preview | **Fixed** | One preview per school, shown combined; `deactivateMany` checks each preview's feature and target. Test: `ReviewFixesTest` S7/C-3 |
| C-4 | Module labels persisted centrally | **Fixed** | Central history keeps item references, actions and the administrator's reasons only; labels live only in the short-lived tenant-prefixed preview |
| C-5 | Admissions ↔ Website direction conflict | **Recorded** | Q-109; §29.A.3 used as the interim reading |
| C-6 | Evidence, full gates, register, manual check | **Fixed / Recorded** | This folder, full `make test-fast` + `make e2e` (test-output/), register row. The demo1/demo2 manual check needs a person: `MANUAL_CHECK.md` |
| R-1 | `plans.manage` description mentions pricing | **Accepted** | Remapped to `platform.features` (IMPL-REC); pricing stays Prompt 26 (D-34, EV-11) |
| R-2 | `ArchiveExport` fails open on unknown keys | **Fixed** | `RuntimeFeatureGate::permits` refuses unknown keys first |
| R-3 | Grant expiry is silent | **Recorded** | P08-F1 (Prompt 18 notices); history row on expiry with the notice work |
| R-4 | Label derived dependencies | **Accepted** | ADR 0011 §2 names the derivations |
| R-5 | Built P modules still "In development" | **Fixed** | `platform.features` and `platform.tenant_export` no longer depend on `platform.tenancy` (the tenancy *foundation* is meant) |
| R-6 | Transfers/Transport → Finance | **Accepted** | Literal §21/§21.1; to tell AfroLandTech when plans are defined |
| R-7 | "Bulk SMS" capability | **Recorded** | Prompt 18 if AfroLandTech wants it separately activated |
| R-8 | Prompt 07 AC3 test change | **Accepted** | Equivalent assertion against the real gate (N8-1); not a weakening |
| R-9 | `platform.tenant_export` → `platform.tenancy` | **Fixed** | Removed, same reasoning as R-5 |
| Stray file | `docs/evidence/PROMPT_16/` committed by mistake | **Fixed** | Removed from the branch; the file is left on disk untouched |

## Code review

| ID | Finding | Status | Resolution |
|---|---|---|---|
| B1 | Scheduled deactivation lost beside a scheduled activation | **Fixed** | One pending schedule per feature and school. Test: `ReviewFixesTest` B1 |
| S1 | Due schedules not re-checked under the lock | **Fixed** | Claimed under the row lock. Test: `ReviewFixesTest` S1 |
| S2 | Stale snapshot re-cached after invalidation | **Fixed** | Key taken before compute; generation counter. Test: `ReviewFixesTest` S2 |
| S3 | Tenant status change does not invalidate | **Fixed** | `Tenant::updated` listener after commit. Test: `ReviewFixesTest` S3 |
| S4 | `ApplyDeactivation` not atomic/idempotent | **Fixed** | State re-check; failure recorded and rethrown. Test: `ReviewFixesTest` S4 |
| S5 | No-school gate ignores requirements' release | **Fixed** | `releasedWithRequirements`. Test: AC2 no-school |
| S6 | Catalog changes degrade schools silently | **Fixed** | `UsageGuard` (with C-2) |
| S7 | State-machine test gaps | **Fixed** | `ReviewFixesTest`, `ActivationRulesTest` |
| S8 | Docs and records incomplete | **Fixed** | ADR 0011, decision record, CHANGELOG, module doc prose, skill update, register stub row |
| N1, N3, N6, N8 | Pending notices on rollback; reason length; preview target; P dependencies | **Fixed** | `locked()` resets notices; reasons required everywhere; target compared; P = most restrictive of its requirements |
| R1 (re-verification) | An immediate deactivation silently wiped a scheduled one | **Fixed** | Single and bulk immediate deactivations are refused while a change is scheduled (as B1); a schedule made after an immediate change was queued is recorded `schedule_cancelled` when it applies. Tests: `ReviewFixesTest` R1 (two) |
| R2 (re-verification) | Taking a platform service back from release switches off school modules that need it | **Fixed** | `CatalogAdministration::setReleaseStatus` refuses while a school uses any centrally activated feature that requires it, directly or transitively. Test: `ReviewFixesTest` R2 (`platform.sms` → `sms`) |
| R3 (re-verification) | AC2 assertion changed without a record | **Recorded** | N8-11 in the Prompt 08 decision record: tests written in this prompt, unmerged; nothing loosened |
| R4 (re-verification) | `docs/evidence/PROMPT_16/` committed on this branch | **Fixed** | Removed from the branch (file kept on disk) |
| N2, N4, N5, N7, N9 | Stale schedule columns; notice idempotency; render query count; affected-user upper bound; Livewire GET replay | **Open (nit)** | N4 with P08-F1 (Prompt 18); N5 with P08-F6 (Prompt 09); others non-functional |

## Security review

| ID | Finding | Status | Resolution |
|---|---|---|---|
| SEC8-S1 | Production gate open outside `production` | **Fixed** | Open only in local/testing or with a closed EV. Tests: AC2, `ReviewFixesTest` SEC8-S1 (staging) |
| SEC8-S2 | Preview read inside a school not audited | **Fixed** | `features.impact_preview_requested` (platform) and `features.impact_preview_built` (school log). Test: `ReviewFixesTest` SEC8-S2 |
| SEC8-S3 | Livewire write check opt-in | **Fixed** | `tests/Arch/FeatureGatedComponentsTest.php` |
| SEC8-S4 | Release/entitlement changes bypass safeguards | **Fixed** | `UsageGuard`; residual gaps from the re-verification closed: grant revocation (C-2a) and moving onto an inactive plan (`assignPlan` counts only an active plan). Test: `ReviewFixesTest` SEC8-S4 |
| SEC8-S5 | Stale state after change | **Fixed / Accepted** | Generation key + listener. Mass updates of tenant status/plan bypass the listener; none exist in `app/` (accepted deferral, reviewer agrees) |
| SEC8-S6 | Missing isolation and tampering tests | **Fixed** | `FeatureStateIsolationTest` |
| SEC8-N1 | Bad date → "now" | **Fixed** | `PlatformScreen::moment()` throws |
| SEC8-N10 | Scheduled changes fire as system | **Accepted** | Stated in ADR 0011 §6 |
| SEC8-N11 | Env leak on failing assertion | **Fixed** | `try/finally` in AC2 |
| SEC8-N2–N9 | Reason shown verbatim; request text in audit; job payload text; label rule; `notice_sent` audit; `$guarded`; naming; duplicate open requests | **Open (nit)** | N2/N6 with P08-F1 (Prompt 18); others non-blocking |

## Questions for AfroLandTech

Q-105–Q-111 in `docs/decisions/open-questions.md`, notably Q-109 (Admissions ↔ Website), Q-110 (can a released base entry be taken back; code refuses) and Q-111 (does D8-3 cover dependencies; code uses the stricter reading).
