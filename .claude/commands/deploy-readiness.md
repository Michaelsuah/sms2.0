---
description: "Check readiness to deploy (does not deploy)"
argument-hint: "<environment>"
disable-model-invocation: true
---
Check: CI green on the release tag; /security-audit and /container-scan clean or exceptions approved; migrations tested on a staging copy; backup + restore drill within RTO in last 30 days; monitoring alerts tested; runbook current; for production — an authorization record in docs/decisions/deployments/ naming version, scope, approver. Output GO/NO-GO with reasons. This command never deploys.
