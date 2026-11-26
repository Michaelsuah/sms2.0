# ADR 0002 — MCP servers for Claude Code

- **Type:** implementation recommendation. It is not a product decision and changes no confirmed decision (D-01…D-71).
- **Date:** 26 November 2026 (Prompt 02)
- **Architecture:** §18 (Security), §33.2 (foundations), §30.1 (stack); D-05, D-06, D-11, D-54
- **Inputs:** `planning/MCP_INTEGRATION_ASSESSMENT.md`, Prompt 02 task 7
- **Status:** Laravel Boost adopted for development only. No other MCP server is configured.

## Decision

| # | Server | Decision | Reason |
|---|---|---|---|
| 1 | **Laravel Boost** `laravel/boost` v2.10.4 (requires `laravel/mcp` v1.3.0) | **Adopted. Dev dependency; local stdio server inside the dev app container** | Compatible with the pinned stack: Boost requires `illuminate/* ^11.45.3\|^12.41.1\|^13.0`, and we run Laravel 13.44.1 and Livewire 4.4.10. Its docs search is version-aware, and it can introspect the dev database read-only. `composer require --dev` reported no security advisories |
| 2 | GitHub MCP | **Not configured** | Use the `gh` CLI instead. Not approved by AfroLandTech (Prompt 02 §4.7) |
| 3 | Database MCP (MySQL) | **Not configured** | Boost covers read-only schema and query inspection. Not approved |
| 4 | Deployment / infrastructure MCP (SSH, Hostinger, cloud) | **Rejected** | Production work happens only through runbooks and an authorization record (Prompt 43). No MCP server ever gets production access |
| 5 | Playwright, documentation, error-monitoring and project-management MCPs | **Not configured** | Optional. Each needs its own approval and an ADR (Prompts 09, 33, 39, 41) |

## How Boost is configured

- **Registration.** `.mcp.json` declares one stdio server, `laravel-boost`, which runs `docker exec -i sms20-app-1 php artisan boost:mcp`. The server runs only inside the local development app container (compose project `sms20`). Its database is the local development database, reached through the least-privilege `alt_app` user. It cannot reach the test stack (`sms20-test`) or any remote host. `.mcp.json` contains no secrets.
- **Approval.** Claude Code asks each developer to approve project MCP servers the first time. `enableAllProjectMcpServers` is deliberately **not** set in the committed settings.
- **Write-capable tools are disabled** through `boost.mcp.tools.exclude` in `config/boost.php`. `.claude/settings.json` also denies them as a second layer.

  | Tool | State | Why |
  |---|---|---|
  | `tinker` | **Excluded and denied** | Runs arbitrary PHP, so it can write data or files |
  | `record-rule` | **Excluded and denied** | Writes Markdown rules to `.ai/rules/`, outside the governed `.claude/rules/`. Boost project rules are also switched off (`rules.enabled = false`) |
  | `database-query` | Available | Read-only: it allows only SELECT/SHOW/EXPLAIN/DESCRIBE/WITH…SELECT, inside a read-only transaction that is always rolled back. Local dev database only |
  | `database-schema`, `database-connections`, `get-absolute-url` | Available | Read-only introspection |
  | `last-error`, `read-log-entries`, `browser-logs` | Available | Read the local `storage/logs` and browser logs. Development logs must never contain secrets (§18.5). That rule is already in force |
  | `search-docs` | Available | Sends the search **query text and installed package versions** to Laravel's hosted documentation API (`boost.laravel.com`). No repository content, data or secrets are sent. Never put personal or school data in a query |

  Verified with an MCP `tools/list` call over stdio: 8 tools, all annotated `readOnlyHint: true`. `tinker` and `record-rule` are absent. Evidence: `docs/evidence/PROMPT_02/mcp-tools-list.json`.
- **Boost guidelines and skills are not installed.** Do **not** run `php artisan boost:install` or `boost:update`. They rewrite `CLAUDE.md` and add skills, and that would bypass the governed `CLAUDE.md`, `.claude/rules/` and `.claude/skills/`. This ADR uses only the MCP server.
- **Production.** Boost is `require-dev`, so it is absent from production builds (`composer install --no-dev`). It never runs in production.

## Limits to know

- **Tenant resolver bypass (development only).** `database-query` and `database-schema` run as the dev `alt_app` user, which can read `alt_central` and every local `alt_tenant_*` database. They do not go through the Tenant Database Resolver. That is acceptable only because local databases hold **synthetic data only** (rule 50-testing: no real personal data). Never point the dev stack at a copy of real school data while Boost is enabled. This tool gives no evidence about tenant isolation; isolation is proven only by the `isolation` test group.
- **One checkout per machine.** The container name `sms20-app-1` comes from the compose project name. A second clone or git worktree would reach the same container, which mounts the first checkout. `format-php.sh` checks the container's `working_dir` label and skips on a mismatch. The MCP server cannot check this, so it answers about whichever checkout the dev stack mounts.
- **Off unless switched on.** `config/boost.php` defaults `BOOST_ENABLED` to **false**. Only the dev `app` container sets it to true (`compose.dev.yaml`). The test stack sets it to false explicitly, and Boost also switches itself off under unit tests. The browser-log watcher is off (`browser_logs_watcher = false`), so the unauthenticated `POST /_boost/browser-logs` route and the injected page script do not exist, not even in development (checked: 404). A host that installs dev packages by mistake still has no Boost unless someone sets `BOOST_ENABLED=true` there. The `/deploy-readiness` check should confirm that `laravel/boost` is absent from the production `vendor/`.
- **Outbound call.** `search-docs` is the only tool that leaves the machine. It sends the query text and package versions to `boost.laravel.com` (see the table above). **AfroLandTech decision (2026-11-26): allowed.** Never put personal or school data in a query. The local database tools also stay enabled, provided the data is synthetic only (`docs/decisions/2026-11-26-prompt-02-decisions.md`).

## Consequences

- When the dev stack is down (`make up` not run), the server fails to start. Claude Code shows it as failed. Nothing else is affected.
- Upgrading Boost: review the new tool list with `tools/list` (method above). Exclude any new write-capable tool before you commit the upgrade.
- Adding any other MCP server needs AfroLandTech approval and an update to this ADR, using the same rules: least privilege, tokens only from environment variables, never production.
