# PROMPT 45 — Phase 7 advanced intelligence and expansion (trigger-driven)

## 1. Purpose
Deliver Phase 7 items **only when their trigger or approval exists**:
- advanced education analytics
- trend analysis, and predictive reporting where justified
- advanced progression analysis
- advanced learning features
- the second SMS provider (D-28 triggers)
- approved integrations
- larger-scale infrastructure separation
- advanced automation

Items without a trigger are documented as deferred, never built speculatively (§6 "Practical over sophisticated").

## 2. Architecture sections to review
§27 Phase 7, §28 (future expansion), §9.8, §10.11.14 (advanced learning), §12.4 and §26.0 issue 3 (D-28), §17 (Phase 7 analytics), §19.2.5, §20 (future integrations), §25 (feature sprawl risk).

## 3. Implementation objectives
Every Phase 7 candidate has a recorded trigger or approval before work starts, and each delivered item respects all §33.2 foundations.

## 4. Detailed tasks
1. **Trigger register** (`docs/decisions/phase7-triggers.md`): each §27 Phase 7 and §28 item with its trigger (e.g. D-28: delivery success below 95% over a month or an outage above 24 h; AfroLandTech approval for predictive analytics with a data quality and governance review), current status and evidence.
2. **For each triggered item:**
   - a mini design (ADR) with § references
   - an architecture review by chief-architect
   - implementation following the standard protocol
   - tests, isolation and docs
3. **Second SMS provider (if triggered).** A new `SmsProvider` adapter after a provider agreement, routing rules (failover or by sender ID), ledger impact (none beyond consumption), and delivery-rate monitoring per provider.
4. **Advanced analytics (if approved).** Built only on aggregated snapshots with D-59 suppression. Predictive features need a written governance approval and a data quality assessment, and must never expose individuals above school level.
5. **Advanced learning (by demand).** Richer quizzes, recorded live sessions (only after EV-03 and EV-14), and richer offline sync, within the Online Learning module boundary.
6. **Infrastructure separation (on trigger).** Execute the Prompt 39 playbooks (queue server, object storage, DB server moves, tile server) when the alerts fire, with a capacity review.
7. **Items still out of scope** stay deferred unless AfroLandTech issues a new decision: a complete General Ledger, GPS tracking, automatic exchange-rate feeds, direct card printer integration, digital PDF signatures, Ministry interoperability. A new decision needs a written architecture decision approved by AfroLandTech and an updated decision record (§32, §33.2).

## 5. Required Claude Code agents
chief-architect (lead), reporting-governance-specialist, integrations-notification-engineer, infrastructure-dr-engineer, project-orchestrator.

## 6. Required skills
alt-architecture-compliance, reporting-suppression, notifications-sms, backup-disaster-recovery, release-management.

## 7. Required external tools
As required by the triggered items.

## 8. Expected files and deliverables
Trigger register, ADRs per item, and the implementations for triggered items only.

## 9. Database changes
Per item, documented in its ADR.

## 10. Security requirements
Each item gets a security review. Analytics keep the suppression and the exclusions.

## 11. Tenant isolation requirements
Each item extends the isolation suite.

## 12. Automated tests
Per item, plus a regression run of the full suite.

## 13. Manual verification
AfroLandTech approves each triggered item before work starts.

## 14. Acceptance criteria
- AC1: The trigger register is complete for all §27 Phase 7 and §28 items.
- AC2: Only triggered or approved items are implemented, each with an ADR, tests and docs.
- AC3: Non-triggered items are documented as deferred (§33.5).

## 15. Dependencies on previous prompts
44 Passed (pilot complete). Triggers arise during operation. Exception: the D-28 second SMS provider may start earlier when its trigger fires (delivery success below 95% over a month or an outage above 24 h, §26.0 Issue 3).

## 16. Conditions before proceeding
A trigger or approval per item.

## 17. Documentation updates
Trigger register, ADRs, CHANGELOG and the register.

## 18. Final report requirements
Protocol section D, plus a table of items with trigger status and outcome.
