---
name: docker-compose-containers
description: "Maintain the sms20 Docker images and Compose stacks (base/dev/test) securely; one app image for php-fpm/queue/scheduler; one MySQL server with many databases."
---

# docker-compose-containers

Covers: Docker/Compose + container security. Applies to AfroLandTech SMS 2.0 (architecture v1.4, `docs/architecture/`).

## Workflow
1. Edit compose.yaml (shared), compose.dev.yaml, compose.test.yaml; validate with docker compose config -q.
2. Pin image tags; rebuild; run health checks.
3. Scan with Trivy (image + config); fix HIGH/CRITICAL or document exception.
4. Never mount docker.sock; non-root; no-new-privileges; cap_drop where compatible; internal networks for data services.

## Checklist
- [ ] MySQL/Redis not published beyond 127.0.0.1 in dev
- [ ] Secrets not in images or compose literals
- [ ] Tile container read-only, no DB network
- [ ] No Jitsi services in this repo

## Quality bar
`make up` from clean clone works; Trivy clean or exceptions recorded.

## Always
- Inspect existing code first; preserve valid work.
- Cite requirement IDs and § numbers.
- Never present placeholders as complete; never invent prices, agreements, legal answers or approvals.
