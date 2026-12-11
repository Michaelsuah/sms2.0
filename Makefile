# AfroLandTech SMS 2.0 — developer commands. Everything runs in Docker.
SHELL := /bin/bash
export UID := $(shell id -u)
export GID := $(shell id -g)

DEV  := docker compose -f compose.yaml -f compose.dev.yaml
TEST := docker compose -f compose.yaml -f compose.test.yaml
APP  := $(DEV) exec app
NPM  := $(DEV) run --rm --no-deps vite npm
# Test and scanner output (git-ignored); scripts/evidence.sh copies the summaries into docs/evidence/PROMPT_NN/.
LATEST := docs/evidence/latest
# Quality gates (Prompt 03). Each is also a target of its own, so CI runs them as separate jobs and steps.
PINT       := vendor/bin/pint --test
PHPSTAN    := vendor/bin/phpstan analyse --memory-limit=1G --no-progress
PEST_MAIN  := php artisan test --parallel --exclude-group=isolation --coverage-clover $(LATEST)/coverage/clover.xml --log-junit $(LATEST)/pest/junit.xml \
	&& php scripts/coverage-gate.php $(LATEST)/coverage/clover.xml && php scripts/school-schema-gate.php
# The isolation group runs on its own so its result is visible separately (TEN-06; populated from Prompt 05).
PEST_ISO   := php artisan test --group=isolation --log-junit $(LATEST)/pest/isolation-junit.xml && php scripts/school-schema-gate.php
# Prompt 14: the small generated tile release for the browser tests (synthetic tiles, no network, no real map data).
MAPS_FIXTURE := rm -rf storage/maps/e2e-fixture && docker run --rm --user $$(id -u):$$(id -g) -v "$(CURDIR)/infra/maps:/s:ro" \
	-v "$(CURDIR)/storage/maps:/out" python:3.12-slim python3 -I /s/make-fixture-release.py /out/e2e-fixture >/dev/null
DOCS_CHECK := vendor/bin/pest tests/Unit/Planning/ArchitectureDocumentIntegrityTest.php
DEPS_CHECK := vendor/bin/pest tests/Unit/Engineering/ForbiddenFrontendDependenciesTest.php
# CI builds the image once and loads it in every job: NO_BUILD=1 skips the build step here.
# The single-gate targets below (lint, stan, pest, …) expect vendor/ and node_modules/: run make deps first on a fresh clone.
IMAGE      := $(if $(filter 1 true yes,$(NO_BUILD)),true,$(TEST) build -q app)
IN_STACK   := trap '$(TEST) down >/dev/null 2>&1' EXIT; $(TEST) run --rm
OFFLINE    := $(TEST) run --rm --no-deps

.DEFAULT_GOAL := help
.PHONY: help init check-init deps up down build ps logs shell artisan composer npm npm-build migrate tenancy-accounts test test-fast lint stan pest isolation e2e-update-snapshots icons docs-integrity deps-policy test-hooks test-hooks-live e2e scan git-hooks evidence verify tools fresh-dev backup-accounts backup-test monitoring-test monitoring-up monitoring-down monitoring-drill monitoring-alerts infra-test maps-test

help: ## List targets
	@grep -hE '^[a-z0-9-]+:.*## ' $(MAKEFILE_LIST) | awk -F':.*## ' '{printf "  %-11s %s\n", $$1, $$2}'

init: ## Create local secret files and .env (never overwrites)
	@bin/init-local.sh

check-init:
	@test -s .env && test -s docker/secrets/mysql_root_password.txt && test -s docker/secrets/mysql_app_password.txt \
		&& test -s docker/secrets/mysql_provisioner_password.txt && test -s docker/secrets/mysql_backup_password.txt \
		&& test -s docker/secrets/mysql_restore_password.txt && test -s docker/secrets/mysql_monitor_password.txt \
		&& test -s docker/secrets/restic_password.txt && test -s docker/secrets/mysql_monitor.cnf \
		|| { echo "Local secrets are missing. Run: make init"; exit 1; }
	@for f in docker/secrets/mysql_root_password.txt docker/secrets/mysql_app_password.txt docker/secrets/mysql_provisioner_password.txt \
		docker/secrets/mysql_backup_password.txt docker/secrets/mysql_restore_password.txt docker/secrets/mysql_monitor_password.txt \
		docker/secrets/restic_password.txt; do \
		[[ "$$(< $$f)" =~ ^[A-Za-z0-9._-]+$$ ]] || { echo "$$f may only contain letters, digits, dot, underscore and hyphen on one line. Correct it by hand."; exit 1; }; \
	done

# PHP packages and built assets, so a clean clone works. Both are quick when nothing changed.
deps:
	@$(DEV) run --rm --no-deps app composer install --no-interaction --no-progress --quiet
	@$(DEV) run --rm --no-deps vite sh -c 'bin/npm-ensure.sh && npm run build --silent'

up: check-init ## Start the development stack and wait until it is healthy
	$(DEV) build app
	@$(MAKE) --no-print-directory deps
	$(DEV) up -d --wait --wait-timeout 300

down: ## Stop the development stack (data volumes are kept)
	$(DEV) down

build: ## Rebuild the application image
	$(DEV) build app

ps: ## Show service status
	$(DEV) ps

logs: ## Follow logs (s=service)
	$(DEV) logs -f --tail=100 $(s)

shell: ## Shell in the app container
	$(APP) bash

artisan: ## make artisan cmd="route:list"
	$(APP) php artisan $(cmd)

composer: ## make composer cmd="show"
	$(APP) composer $(cmd)

npm: ## make npm cmd="run build"
	$(NPM) $(cmd)

npm-build: ## Build production assets
	$(DEV) run --rm --no-deps vite sh -c 'bin/npm-ensure.sh && npm run build'

migrate: ## Run central migrations on alt_central
	$(APP) php artisan migrate

# Prompt 05 (ADR 0008): an existing development volume was initialized before the provisioning account existed.
# This recreates the mysql container (data kept) so it mounts the new secret, then runs the idempotent account script.
tenancy-accounts: check-init ## Create the provisioning account and remove alt_app's school-DB rights (existing dev volume)
	$(DEV) up -d --wait mysql
	$(DEV) exec -T mysql bash /docker-entrypoint-initdb.d/05-provisioner-user.sh
	@echo "Done. Restart the app containers so they pick up DB_PROVISIONER_PASSWORD: make up"

test: test-fast e2e ## All quality gates except Trivy and the audits (make scan): test-fast, then the browser tests

test-fast: check-init ## Hook tests, Gitleaks, Pint, PHPStan, Pest (all groups, coverage gate); no browser
	@# Hooks run on the host in Claude Code, so their tests run on the host too (bash + jq), not in Docker.
	@tests/hooks/run.sh && tests/hooks/self-test.sh
	@scripts/scan.sh gitleaks
	@$(IMAGE)
	@$(MAKE) --no-print-directory deps
	@mkdir -p $(LATEST)/pest $(LATEST)/coverage
	@$(IN_STACK) app sh -c '$(PINT) && $(PHPSTAN) && XDEBUG_MODE=coverage $(PEST_MAIN) && $(PEST_ISO)'

lint: check-init ## Pint check only
	@$(IMAGE)
	@$(OFFLINE) app $(PINT)

stan: check-init ## PHPStan only
	@$(IMAGE)
	@$(OFFLINE) app $(PHPSTAN)

pest: check-init ## Pest without the isolation group, with coverage, JUnit and the coverage gate
	@$(IMAGE)
	@mkdir -p $(LATEST)/pest $(LATEST)/coverage
	@$(IN_STACK) app sh -c 'XDEBUG_MODE=coverage $(PEST_MAIN)'

isolation: check-init ## Tenant isolation group only (--group=isolation)
	@$(IMAGE)
	@mkdir -p $(LATEST)/pest
	@$(IN_STACK) app sh -c '$(PEST_ISO)'

docs-integrity: check-init ## Architecture document checksum test (governance rule 1)
	@$(IMAGE)
	@$(OFFLINE) app $(DOCS_CHECK)

deps-policy: check-init ## Forbidden frontend dependency check (D-06)
	@$(IMAGE)
	@$(OFFLINE) app $(DEPS_CHECK)

test-hooks: ## Claude Code hook tests only (needs jq on the host)
	@tests/hooks/run.sh && tests/hooks/self-test.sh

test-hooks-live: ## Hook tests plus a live Pint run through the dev app container (needs make up)
	@tests/hooks/run.sh --live

e2e: check-init ## Browser tests: Playwright + axe, desktop and throttled mobile, in the test stack
	@$(IMAGE)
	@$(MAKE) --no-print-directory deps
	@rm -rf $(LATEST)/playwright && mkdir -p $(LATEST)/playwright
	@$(MAPS_FIXTURE)
	@trap '$(TEST) --profile browser down >/dev/null 2>&1' EXIT; \
		$(TEST) run --rm app sh -c 'php artisan migrate --force --quiet && php artisan db:seed --class=E2eIdentitySeeder --force --quiet && php artisan db:seed --class="App\\Modules\\AcademicCalendar\\Testing\\E2eCalendarSeeder" --force --quiet' && \
		$(TEST) --profile browser run --rm --quiet-pull playwright

e2e-update-snapshots: check-init ## Re-record the Playwright visual baselines (after an intended visual change)
	@$(IMAGE)
	@$(MAKE) --no-print-directory deps
	@mkdir -p tests/e2e/__snapshots__ $(LATEST)/playwright
	@trap '$(TEST) -f compose.snapshots.yaml --profile browser down >/dev/null 2>&1' EXIT; \
		$(TEST) run --rm app sh -c 'php artisan migrate --force --quiet && php artisan db:seed --class=E2eIdentitySeeder --force --quiet && php artisan db:seed --class="App\\Modules\\AcademicCalendar\\Testing\\E2eCalendarSeeder" --force --quiet' && \
		$(TEST) -f compose.snapshots.yaml --profile browser run --rm --quiet-pull playwright npx playwright test tests/e2e/ui/gallery-snapshots.spec.ts --update-snapshots

icons: ## Copy the Lucide icons listed in scripts/sync-lucide-icons.mjs into resources/icons/lucide (D-64)
	$(DEV) run --rm --no-deps vite sh -c 'bin/npm-ensure.sh && node scripts/sync-lucide-icons.mjs'

scan: check-init ## Security scanners: Gitleaks, Trivy fs/config/image, composer and npm audit (needs internet)
	@$(IMAGE)
	@$(MAKE) --no-print-directory deps
	@scripts/scan.sh all

git-hooks: ## Install the Gitleaks pre-commit hook for this clone
	git config core.hooksPath scripts/git-hooks
	@echo "Pre-commit hook installed: staged changes are scanned by Gitleaks (Docker must be running)."

evidence: ## Copy the latest test output summaries into the evidence folder: make evidence n=03
	@scripts/evidence.sh $(n)

verify: ## Check the running development stack (health, databases, privileges, repository integrity)
	@bin/verify-stack.sh

tools: ## Start optional phpMyAdmin on 127.0.0.1:8081
	$(DEV) --profile tools up -d phpmyadmin

fresh-dev: ## Rebuild the LOCAL central database (asks first)
	@$(APP) php -r 'require "vendor/autoload.php"; $$app = require "bootstrap/app.php"; $$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); $$db = Illuminate\Support\Facades\DB::connection(); exit(app()->isLocal() && $$db->getConfig("host") === "mysql" && $$db->getDatabaseName() === "alt_central" ? 0 : 1);' \
		|| { echo "Refused: this is not the local development database."; exit 1; }
	@read -r -p "This deletes all data in the local alt_central database. Type alt_central to continue: " answer; \
		[ "$$answer" = "alt_central" ] || { echo "Cancelled."; exit 1; }
	$(APP) php artisan migrate:fresh --seed

# ---- Prompt 11: backup, restore and monitoring (ADR 0014, ADR 0015) -------------------------------------------------
MON := $(DEV) -f compose.monitoring.yaml

backup-accounts: check-init ## Create/refresh the backup, restore and monitoring MySQL accounts (after migrations)
	$(DEV) up -d --wait mysql
	$(DEV) exec -T mysql bash /docker-entrypoint-initdb.d/06-backup-users.sh

backup-test: check-init ## Backup agent tests + single-school restore drill in the test stack (Prompt 11 AC1, AC2)
	@tests/backup/run.sh

monitoring-test: ## Prometheus/Alertmanager config checks and a firing + quiet test for every alert (AC3)
	@tests/monitoring/run.sh

monitoring-up: check-init ## Start the local monitoring stack next to the development stack (no published ports)
	$(MON) up -d --wait prometheus alertmanager node-exporter mysqld-exporter redis-exporter blackbox-exporter

monitoring-down: ## Stop the local monitoring stack
	$(MON) stop prometheus alertmanager node-exporter mysqld-exporter redis-exporter blackbox-exporter

monitoring-alerts: ## List the alerts Prometheus currently sees (local stack)
	@$(MON) exec -T prometheus wget -qO- http://localhost:9090/api/v1/alerts

monitoring-drill: check-init ## Live alert drill: inject failures, prove Prometheus -> Alertmanager -> receiver (AC3)
	@tests/monitoring/drill.sh

maps-test: ## Tile container runtime checks: isolation, read-only, limits, resource use (Prompt 14 AC2)
	@tests/infra/tiles.sh

infra-test: ## KVM 4 scripts: ShellCheck, authorization-gate refusal tests, rendered config checks (AC4)
	@tests/infra/run.sh
