# AfroLandTech SMS 2.0 — developer commands. Everything runs in Docker.
SHELL := /bin/bash
export UID := $(shell id -u)
export GID := $(shell id -g)

DEV  := docker compose -f compose.yaml -f compose.dev.yaml
TEST := docker compose -f compose.yaml -f compose.test.yaml
APP  := $(DEV) exec app
NPM  := $(DEV) run --rm --no-deps vite npm

.DEFAULT_GOAL := help
.PHONY: help init check-init deps up down build ps logs shell artisan composer npm npm-build migrate test test-hooks test-hooks-live e2e verify tools fresh-dev

help: ## List targets
	@grep -hE '^[a-z0-9-]+:.*## ' $(MAKEFILE_LIST) | awk -F':.*## ' '{printf "  %-11s %s\n", $$1, $$2}'

init: ## Create local secret files and .env (never overwrites)
	@bin/init-local.sh

check-init:
	@test -s .env && test -s docker/secrets/mysql_root_password.txt && test -s docker/secrets/mysql_app_password.txt \
		|| { echo "Local secrets are missing. Run: make init"; exit 1; }
	@for f in docker/secrets/mysql_root_password.txt docker/secrets/mysql_app_password.txt; do \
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

test: check-init ## Hook tests, then Pint check, PHPStan and Pest in the isolated test stack
	@# Hooks run on the host in Claude Code, so their tests run on the host too (bash + jq), not in Docker.
	@tests/hooks/run.sh && tests/hooks/self-test.sh
	@$(TEST) build -q app
	@$(MAKE) --no-print-directory deps
	@trap '$(TEST) down >/dev/null 2>&1' EXIT; \
		$(TEST) run --rm app sh -c 'vendor/bin/pint --test && vendor/bin/phpstan analyse --memory-limit=1G --no-progress && php artisan test --parallel'

test-hooks: ## Claude Code hook tests only (needs jq on the host)
	@tests/hooks/run.sh && tests/hooks/self-test.sh

test-hooks-live: ## Hook tests plus a live Pint run through the dev app container (needs make up)
	@tests/hooks/run.sh --live

e2e: ## Browser tests
	@echo "added in Prompt 03"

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
