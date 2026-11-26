# PROMPT 43 — Production deployment on the Hostinger KVM 4 VPS (explicit authorization required)

## 1. Purpose
Deploy AfroLandTech SMS 2.0 to the production Hostinger KVM 4 VPS (D-05), using the provisioning runbook, hardened configuration, backups, monitoring and a rehearsed rollback.

**Claude Code must not run any production command unless `docs/decisions/deployments/<date>-AUTHORIZED-<version>.md` exists, written by AfroLandTech, naming the version, scope, server, window and approver.** The hooks enforce this. If the file is absent, Claude Code prepares everything and stops.

## 2. Architecture sections to review
§9.6, §19.2 (workload placement, storage strategy, monitoring), §19.3 (backup before deployment), §19.4, §8.8.3 (tile container behind Nginx; exact configuration prescribed after inspecting the deployment), §18.5 (TLS, keys), §33.6, D-05, D-36, D-37, D-54.

## 3. Implementation objectives
- A production environment matching the placement table, with backups and monitoring live and the restore drill repeated on production infrastructure.
- Smoke tests pass and rollback is rehearsed.
- Live media is **not** on this VPS.

## 4. Detailed tasks
1. **Pre-flight (no production access needed).**
   - `/deploy-readiness production` gives GO on: CI green on the release tag, Prompts 41 and 42 passed, runbooks current, secrets inventory ready, domain, DNS and TLS plan, and off-server backup destination contract (EV-20).
2. **Production architecture ADR (`0022-production-topology`).**
   - Decide option A (native Nginx, PHP-FPM, MySQL, Redis and Supervisor; tiles as the only container) vs option B (production compose), based on inspecting the actual VPS (§8.8.3). Default recommendation: option A.
   - Hostnames: app, public site, maps, and the school subdomain wildcard, with custom domain handling.
3. **Authorization check.** Verify the authorization record. If it is missing, stop and output the exact request AfroLandTech must sign.
4. **Provision (with authorization).** Run the Prompt 11 runbook on the VPS:
   - OS hardening; UFW 22/80/443 (plus nothing else); SSH keys only; fail2ban; unattended security updates.
   - Nginx + certbot TLS (HSTS); PHP-FPM; MySQL 8.4 (buffer pool from the Prompt 39 measurements; binlogs on; per-tenant users); Redis bound to localhost.
   - Supervisor programs per queue; scheduler; log rotation.
   - Monitoring agent and alert routing; backup timers and binlog shipping to the off-server destination; storage directories and quotas.
   - The tile container (pinned, hardened) behind Nginx on the maps hostname.
   - Production `.env` and secrets created **by an AfroLandTech operator** from the secrets inventory. Claude Code never sees the values.
5. **Release.** Build assets in CI and produce a release artefact. Deploy steps:
   - central DB backup
   - migrate central
   - deploy code
   - `tenants:migrate` (none at first launch; resumable batches later)
   - cache config, routes and views
   - graceful worker restart
   - smoke tests
6. **Post-deploy verification.**
   - Health checks.
   - TLS grade.
   - Security headers.
   - The first backup completes and is restored to an isolated target on separate infrastructure (repeat the D-36 drill in production conditions).
   - Every alert tested.
   - The tile service is reachable only via Nginx.
   - No media services present.
7. **Rollback.** A rehearsed procedure (code rollback plus DB restore point). Rehearse on staging, or on production before any school data exists.
8. **Production feature gates.** Confirm the production config for every EV gate in the risk register: holds unavailable, recordings disabled, live classroom pilot-only, public map off unless EV-12 is closed, Ministry demo-only, no subscription billing without a rate, manual MoMo verification, Orange or Fake per EV-10, no Category 2 deletion, district-level public statistics unpublished (EV-05), "statutory" payroll wording blocked (EV-08), boundary checks limited to format/range plus human verification (EV-13), raw exports disabled (EV-16), subscription history never deleted (EV-17), verification index rows never purged (EV-18).
9. **Operations handover.** Register the on-call contacts, the maintenance window outside school hours, and the availability reporting (D-37).

## 5. Required Claude Code agents
infrastructure-dr-engineer (lead), devops-container-engineer, security-engineer, chief-architect (GO decision), project-orchestrator.

## 6. Required skills
production-deployment, backup-disaster-recovery, monitoring-observability, docker-compose-containers, laravel-security.

## 7. Required external tools
SSH (authorized), Nginx, certbot, Supervisor, MySQL, Redis, the monitoring stack, backup tooling, TileServer GL.

## 8. Expected files and deliverables
ADR 0022, production configuration templates (no secrets), deployment log, post-deploy evidence, rollback rehearsal evidence, and the operations calendar.

## 9. Database changes
Production central DB created and migrated. No school DBs until onboarding in Prompt 44.

## 10. Security requirements
- Authorization record required.
- Secrets handled only by AfroLandTech operators.
- Firewall minimal.
- TLS everywhere.
- Backups encrypted off-server.
- No media on the main VPS.
- No debug mode.
- No phpMyAdmin exposed.

## 11. Tenant isolation requirements
Run the isolation suite against the production-like configuration in staging. In production, provision a disposable test tenant, run isolation smoke tests, then offboard and delete it through the governed process (two-person approval; the §9.10 D-20 timings apply, and shorter per-tenant periods need D-25 written agreement approved by a Platform Super Administrator).

## 12. Automated tests
Smoke suite against production (read-only and test-tenant only), the post-deploy alert drill, and backup and restore verification.

## 13. Manual verification
AfroLandTech confirms the GO/NO-GO and observes the deployment.

## 14. Acceptance criteria
- AC1: An authorization record exists, and the deployment matches it.
- AC2: The placement table, hardening, TLS, monitoring and backups are live, and a production-condition restore is within the RTO.
- AC3: Smoke and isolation tests pass. Rollback rehearsed.
- AC4: All EV gates are in their safe interim state in production config.
- AC5: Nothing related to live media runs on the main VPS.

## 15. Dependencies on previous prompts
41, 42 Passed.

## 16. Conditions before proceeding
EV-20 and EV-21 provided by AfroLandTech.

## 17. Documentation updates
Runbooks updated with the actual values (non-secret), CHANGELOG, a release tag `v1.0.0` (or as decided), and the register.

## 18. Final report requirements
Protocol section D, plus the deployment log and the authorization reference.
