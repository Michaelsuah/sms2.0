# AfroLandTech SMS 2.0 — Claude Code project instructions

**Product:** AfroLandTech School Management System 2.0. This is a commercial, multi-tenant (database-per-school) Laravel SaaS for Liberian schools, plus the AfroLandTech Central Platform (platform administration + education governance) and public education services.

**Source of truth:** `docs/architecture/AfroLandTech_SMS_2.0_Requirements_Architecture_v1.4.docx`. It is read-only. SHA-256: `4a06202efd2c90adc70da8dc81bfac152a1c45da65228b60d37ffd868cf062e3`. Digest: `planning/architecture-review/ARCHITECTURE_REFERENCE.md`.

## How work is organised
- The work follows the numbered prompts in `planning/prompts/`, executed in order. The index is `planning/MASTER_IMPLEMENTATION_PROMPT_INDEX.md`. Status is tracked in `planning/IMPLEMENTATION_PROMPT_EXECUTION_REGISTER.md`.
- Every prompt follows `planning/prompts/_EXECUTION_PROTOCOL.md`.
- Requirements and their IDs: `planning/requirements-analysis/REQUIREMENTS_CATALOGUE.md` (generated from `requirements_data.py`).
- External prerequisites that must never be invented: `planning/risk-register/RISK_AND_EXTERNAL_DEPENDENCY_REGISTER.md`.
- Agents live in `.claude/agents/`, skills in `.claude/skills/`, commands in `.claude/commands/` and rules in `.claude/rules/` (governance rules always apply).

## Stack (D-06, D-11)
- Laravel 13, PHP ≥ 8.3 (8.4 in Docker), Livewire 4, Tailwind, the Alpine bundled with Livewire, Vite.
- MySQL 8.4 with one central DB plus one DB per school. Redis for queues and cache.
- Docker Compose for development and tests (`compose.yaml` + `compose.dev.yaml` / `compose.test.yaml`).
- Pest, Pint, Larastan, Playwright.
- Production target: Hostinger KVM 4 (D-05). Live media (Jitsi) runs only on a separate server (D-54).

## Commands (run in Docker)
- `make up` / `make down`: start or stop the development stack.
- `make test`: every gate except the scanners (`make test-fast`: hooks, Gitleaks, Pint, PHPStan, Pest with coverage and the isolation group; then `make e2e`: Playwright + axe). `make scan`: Gitleaks, Trivy, composer/npm audit. `make isolation`: isolation group only.
- `make shell`: shell in the app container. `make artisan cmd="…"`.
- Slash commands: `/implement-module`, `/run-tests`, `/tenant-isolation-test`, `/code-review`, `/security-audit`, `/verify-requirements`, `/arch-review`, `/deploy-readiness`.

## Non-negotiables (details in `.claude/rules/`)
1. Never edit the architecture document. Never silently change a confirmed decision.
2. Tenant isolation: tenant data only through the resolver. Add an isolation test for every new path.
3. Authorize on the server: role + permission + assignment/geographic scope + feature state. Never rely on hiding UI.
4. Keep AfroLandTech subscription billing (central) separate from school finance (tenant). The D-71 line is the only bridge.
5. No binary files in MySQL. Never use floats for money. Codes and IDs are permanent strings.
6. Never invent prices, provider terms, legal answers, approvals or capacity numbers.
7. No placeholder is ever reported as complete. A prompt is done only when its acceptance tests pass and evidence is stored.
8. No production deployment without an AfroLandTech authorization record in `docs/decisions/deployments/`.
