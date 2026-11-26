# Claude Code framework — contributor guide

How AfroLandTech SMS 2.0 uses Claude Code: which agent, command and skill to use for a job; how the guardrail hooks work; and how to request an exception. Validated against **Claude Code 2.1.332** in Prompt 02. Evidence: `docs/evidence/PROMPT_02/`.

Everything lives in the repository and is loaded automatically when Claude Code starts in the project root:

| Piece | Where | Count | Loaded |
|---|---|---|---|
| Project instructions | `CLAUDE.md` | 1 | Always |
| Rules | `.claude/rules/*.md` | 6 | `00-governance` always. The others load when Claude reads or edits a file matching their `paths:` globs (table below) |
| Agents (subagents) | `.claude/agents/*.md` | 22 | Always available. Each preloads the skills in its `skills:` list |
| Skills | `.claude/skills/<name>/SKILL.md` | 29 | Descriptions always listed; the body loads when used |
| Commands | `.claude/commands/*.md` | 19 | You type them (`/name`). All have `disable-model-invocation: true`, so Claude never starts one by itself |
| Hooks and permissions | `.claude/settings.json`, `.claude/hooks/*.sh` | 3 hooks | Every tool call, including calls made by subagents |
| MCP servers | `.mcp.json` | 1 (`laravel-boost`) | After you approve it once (ADR 0002) |

**Do not hand-edit generated files.** The agent files and `planning/AGENT_RESPONSIBILITY_MATRIX.md` come from `planning/agent-design/agents_data.py`. The skill files and `planning/SKILL_REGISTER.md` come from `skills_data.py`. Change the data file, then run:

```bash
python3 -I planning/agent-design/generate_agents.py
python3 -I planning/agent-design/generate_skills.py
```

## 1. Running a prompt

1. Read `planning/prompts/_EXECUTION_PROTOCOL.md`, then run `/implement-module NN`, or paste the prompt file.
2. Claude checks the entry conditions in `planning/IMPLEMENTATION_PROMPT_EXECUTION_REGISTER.md`. If an earlier prompt is not Passed, or its questions are unacknowledged, it **stops and asks**. That is intended.
3. Work happens on `prompt/NN-<slug>`. Finish with the commands in section 3.

## 2. Which agent

Name the agent in your request ("use the database-architect agent to…") or let the orchestrator delegate. Reviewer agents have **no Edit tool**, so their reviews stay independent: `chief-architect`, `code-reviewer`, `security-engineer` and `penetration-tester`.

| Job | Agent |
|---|---|
| Sequencing prompts, the register, evidence folders | `project-orchestrator` |
| Architecture compliance, ADRs, data placement | `chief-architect` (reviewer) |
| Requirement IDs, traceability | `requirements-traceability-analyst` |
| Tenancy: resolver, provisioning, isolation suite | `multi-tenancy-specialist` |
| Schemas, migrations, counters, indexes | `database-architect` |
| Login, MFA, roles, permissions, scopes | `identity-access-specialist` |
| Domain logic, services, jobs, policies | `laravel-backend-engineer` |
| Blade, Livewire, Tailwind screens | `livewire-frontend-engineer` |
| Design system, usability, accessibility | `ux-accessibility-designer` |
| Grades, formulas, ranking, promotion | `academic-rules-specialist` |
| Money: fees, ledgers, payroll, subscription billing | `financial-integrity-specialist` |
| Reporting, governance aggregation, suppression | `reporting-governance-specialist` |
| SMS, notifications, provider adapters, Jitsi adapter | `integrations-notification-engineer` |
| PWA, offline sync | `pwa-offline-specialist` |
| Tests: Pest, Playwright, axe | `qa-automation-engineer` |
| Docker, Compose, CI, container scans | `devops-container-engineer` |
| Backups, DR, KVM 4 runbooks, deployment | `infrastructure-dr-engineer` |
| Load tests, profiling (local or staging only) | `performance-engineer` |
| Docs, ADR index, runbooks, role guides | `documentation-engineer` |
| Diff review before merge | `code-reviewer` (reviewer) |
| Security and privacy review | `security-engineer` (reviewer) |
| Authorized penetration test (Prompt 42) | `penetration-tester` (reviewer) |

Critical components need an independent review before merge (governance rule 9). The table of required reviewers is at the end of `planning/AGENT_RESPONSIBILITY_MATRIX.md`.

## 3. Which command

| When | Command |
|---|---|
| Start or continue a prompt | `/implement-module NN [task]` |
| Run the tests | `/run-tests [filter]` (or `make test`) |
| Before every merge | `/code-review [base]` → writes `docs/reviews/<branch>-review.md` |
| Sensitive module (tenancy, auth, money, documents, public endpoints) | `/security-audit [module]`, `/tenant-isolation-test [module]` |
| Architecture check of a branch or path | `/arch-review [path-or-prompt]` |
| Close a prompt | `/verify-requirements NN`, `/trace [prefix]`, `/docs-update NN` |
| Schema or migration change | `/db-review [path]` |
| Screens | `/ux-review <route>`, `/a11y-review <route>` |
| Containers | `/docker-health`, `/container-scan` |
| Performance (local or staging) | `/perf-review <scenario>` |
| DR drill | `/backup-restore-test [tenant]` |
| Phase gate or release | `/release-readiness <phase>`, `/deploy-readiness <env>` (never deploys) |
| Authorized pentest | `/pentest <local\|staging>` (needs `docs/security/pentest-scope.md`) |

**`/code-review` replaces Claude Code's built-in `/code-review`.** A project definition with the same name as a bundled one takes precedence. Typing `/code-review` therefore runs the project's independent review (code-reviewer agent and checklist). The bundled reviewer is still reachable through its `/review` alias.

## 4. Which skill

Agents preload their skills, so you rarely name one. When working directly, ask for one by name ("use the financial-integrity skill"):

- **Governance:** `alt-architecture-compliance`, `alt-requirements-traceability`, `code-review-checklist`, `release-management`, `technical-documentation`
- **Platform:** `tenancy-isolation`, `mysql-schema-migrations`, `auth-mfa-authorization`, `laravel-module-development`, `laravel-security`, `data-privacy`, `api-development`
- **Domain:** `academic-calculations`, `financial-integrity`, `mobile-money-integration`, `notifications-sms`, `reporting-suppression`, `secure-documents`, `pwa-offline-sync`
- **UI and testing:** `blade-livewire-tailwind`, `ux-accessibility`, `pest-testing`, `playwright-browser-testing`, `performance-testing`
- **Operations:** `docker-compose-containers`, `ci-cd-pipeline`, `monitoring-observability`, `backup-disaster-recovery`, `production-deployment`

Full table: `planning/SKILL_REGISTER.md`.

## 5. Rules

| Rule | Loads when Claude touches |
|---|---|
| `00-governance.md` | Always (no `paths`) |
| `10-tenancy.md` | `app/**/*.php`, `database/**/*.php`, `routes/**/*.php`, `config/**/*.php` |
| `20-authorization.md` | `app/**/*.php`, `routes/**/*.php`, `resources/views/**/*.blade.php` |
| `30-finance.md` | `app/Modules/{Finance,Billing,Subscription,Payroll,Sms*}/**` |
| `40-frontend.md` | `resources/**`, `app/Livewire/**`, `package.json` |
| `50-testing.md` | `tests/**`, `phpunit.xml`, `playwright.config.*` |

Path-scoped rules load when a matching file is read, written or edited, **not** at startup. Use `/memory` to see what is loaded.

## 6. Hooks: the guardrails

Three scripts run on the host on every tool call (`.claude/settings.json`):

| Hook | Event | What it does |
|---|---|---|
| `guard-bash.sh` | Before every Bash command | **Denies:**<br>• recursive delete of `/`, `~`, `$HOME`, the project or `.git`, and `find / -delete`<br>• deleting Docker volumes (`down -v`, `volume rm`, `system prune`)<br>• `DROP DATABASE/SCHEMA`<br>• force-push, mirror-push and remote branch deletion<br>• history rewriting<br>• shell writes into `docs/architecture/` or `docs/decisions/deployments/`<br>• reading `.env` files, `docker/secrets` or `/run/secrets`<br>• dumping the environment<br>• `curl \| sh`<br>• any Jitsi container (D-54)<br>• remote or production commands (`ssh`, `scp`, remote `rsync`, `kubectl`, `DOCKER_HOST=ssh://`, `docker context use`, `--env production`, deploy scripts, `gh workflow run`) **unless a committed authorization record exists**<br>**Asks:**<br>• those remote commands when a committed record exists<br>• `migrate:fresh/reset/refresh/rollback`, `db:wipe` or tenant delete in any segment that does not itself run in the test stack<br>• `artisan tinker`, `config:show`, `db`<br>• `git reset --hard`, `clean -f`, `branch -D`, `checkout -- .`, `stash drop`<br>• any `git push`<br>• shell edits to `tests/Acceptance/`<br>Git rules also match `git -C <dir> …` and other global options |
| `guard-files.sh` | Before Edit, Write and NotebookEdit | **Denies:**<br>• anything in `docs/architecture/` or `docs/decisions/deployments/`<br>• real `.env` files and `docker/secrets/`<br>• content that looks like a private key, token or real `APP_KEY`<br>• an `image:` or `FROM` line that names a Jitsi image<br>**Asks:**<br>• hooks, settings, `.mcp.json`, `config/boost.php`<br>• `CLAUDE.md`, `.claude/rules\|agents\|skills\|commands`, `tests/hooks/`<br>• anything in `tests/Acceptance/`<br>• adding `->skip…()`, `markTestSkipped`, `->todo()`, `.only(`, `test.describe.skip(` and similar under `tests/` |
| `format-php.sh` | After Edit and Write | Runs Pint on the edited PHP file inside the running `sms20-app-1` container. **Never blocks.** If the container is down, it says so on stderr and moves on |

- **Fail-closed.** The two guards exit 2 (block) on any internal error, missing `jq` or unreadable input. `onFailure: "block"` in settings.json backs this up. A broken guard therefore stops work instead of silently allowing it.
- **Second layer.** `permissions.deny` and `permissions.ask` in settings.json repeat the most important rules in Claude Code's native permission syntax.
- **Authorization records must be committed.** Only `*AUTHORIZED*.md` files that are tracked and committed unchanged in git count. A file that appeared in the working tree does not, and neither does any uncommitted change in `docs/decisions/deployments/`. The editor tools are denied in that folder. Shell commands that name the folder next to a write, or next to an interpreter, are denied. `git add`/`commit` is denied while the folder has uncommitted changes. **This is not airtight.** A regex cannot catch every indirect write, so an agent could still get a file there and commit it in some way the hook misses. The human confirmation is the last control: when a remote command asks, the prompt lists the record files. Check that AfroLandTech wrote and committed the one that covers the action, using `git log -- docs/decisions/deployments`.
- **Static D-54 check.** `tests/Unit/Infrastructure/NoLiveMediaContainersTest.php` fails the suite if any compose file or Dockerfile uses a Jitsi image, however the image got there.
- **Known false positives.**
  - Any Bash command that names `docs/architecture` next to any write form is denied. That includes `cp <doc> /tmp/`, a redirect of a converted copy (`… > /tmp/arch.txt`) and a commit message that cites the folder. Read the document with `python3 -I scripts/planning/extract_docx.py`, which writes to the git-ignored `storage/app/private/arch.txt`, or with an editor tool.
  - The same applies to `docs/decisions/deployments` and to the governance files (*ask*).
  - The guard reads the whole command text, so an inline commit message (`git commit -m "…"`) that quotes a protected phrase can be refused. Examples: the database-drop statement, an env file name next to `diff`, or a protected folder. Write the message to a scratch file with an editor tool and use `git commit -F <file>`.
  - Remote tools are matched in command position: after `;`, `&`, `|`, `(`, a quote or a wrapper (`sudo`, `env`, `xargs`, `timeout`…), with or without a path (`/usr/bin/ssh`). So a quoted string that starts with a tool name, such as a grep for the word "ssh" followed by a space, counts as a remote command (fixture D08). A plain mention in a commit message does not (R40).
  - `->skip(` in a test asks even when it is a collection call.
  - An `image:` or `FROM` line naming a Jitsi image is denied in every file, docs included.
  - Reading or grepping Jitsi-related files is allowed; only starting or pulling a Jitsi container is denied (Q-092, approved 2026-11-26).
- **Known limits (not caught):** writes through variables, `cd` chains or interpreters that do not name a protected path; `git -C "<path with spaces>" …`; images named through variables in compose files. The permission rules and your own review are the other layers.
- **Tests.** `tests/hooks/run.sh` pipes 152 JSON fixtures (`tests/hooks/fixtures.json`) into the hooks and checks each decision. It fails if the fixtures file is missing, malformed or empty, or if any of the 14 required fixtures is missing; `tests/hooks/self-test.sh` proves that. `make test` and `make test-hooks` run both; `make test-hooks-live` also formats a real file through the container. **Add a fixture with every hook change.**
- **Requirement.** The host needs `jq`. On WSL2: `sudo apt-get install -y jq`.

A hook decision is not a judgement on you. "Ask" puts the decision in front of the human, with the reason shown. "Deny" means the action must be done another way, or by a person.

## 7. Requesting an exception

| You need to… | Do this |
|---|---|
| Deploy, or run any remote/production command | AfroLandTech writes **and commits** `docs/decisions/deployments/<date>-AUTHORIZED-<scope>.md` (version, scope, approver, window). The agent is blocked from writing there by every route the hooks recognise, and uncommitted records do not count. With a committed record, remote commands become *ask*. You still confirm each one, and you check that the listed record is AfroLandTech's. See the `production-deployment` skill and Prompt 43 |
| Change or skip an acceptance test | Record the AfroLandTech decision in `docs/decisions/` first. Then approve the *ask* prompt and cite the decision in the commit |
| Edit hooks, settings or `.mcp.json` | Approve the *ask* prompt. Add or update fixtures in `tests/hooks/fixtures.json`. Get a security-engineer review |
| Run something the guard wrongly denies | Run it yourself in a terminal if it is safe, and log the false positive in `docs/decisions/open-questions.md`. Never weaken a guard without AfroLandTech approval. Q-092 is an example of a narrowing that was approved |
| Delete local Docker volumes or rebuild a database | Do it yourself: `make fresh-dev` for the local central database (it asks first), or `docker compose … down -v` by hand |
| Add an MCP server | AfroLandTech approval plus an update to `docs/adr/0002-mcp-servers.md` |
| Change a confirmed decision or the architecture | Not possible through Claude. Write it in `docs/decisions/open-questions.md` and ask AfroLandTech |

## 8. MCP: Laravel Boost

The first time you start Claude Code here, approve `laravel-boost`. It needs the dev stack running (`make up`). It gives version-matched Laravel and Livewire docs search, plus read-only schema, query and log tools on the **local** database. Tinker and rule-writing are switched off. Never run `boost:install` or `boost:update`. Details: `docs/adr/0002-mcp-servers.md`.

## 9. Troubleshooting

| Symptom | Fix |
|---|---|
| Every Bash command is blocked with "jq is not installed" | `sudo apt-get install -y jq` |
| `format-php: … not running` messages | `make up`. Formatting is skipped while the stack is down; `make test` (Pint check) catches anything missed |
| After a Windows reboot the app answers but `/var/www/html` looks empty and artisan is missing | The auto-restarted containers lost the WSL bind mount. Run `make down && make up`. Data volumes are kept |
| `laravel-boost` shows as failed in `/mcp` | Start the dev stack, then reconnect from `/mcp` |
| A rule did not apply | Path rules load only after Claude touches a matching file. Check with `/memory` |
