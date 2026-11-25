# PROMPT 02 — Claude Code development framework: agents, skills, commands, rules, hooks, MCP

## 1. Purpose
Validate, adapt and finalise the Claude Code framework shipped in `.claude/`: 22 agents, 29 skills, 19 commands, 6 rules, hooks and settings, plus any approved MCP servers. The goal is that every later prompt runs with enforced governance.

## 2. Architecture sections to review
§33.2 (Foundations not to change casually), §18 (Security), §27 "Ongoing", and §30.1 (stack rules the frontend rules enforce). Also read `planning/AGENT_RESPONSIBILITY_MATRIX.md`, `planning/SKILL_REGISTER.md` and `planning/MCP_INTEGRATION_ASSESSMENT.md`.

## 3. Implementation objectives
A verified, working `.claude/` configuration matching the installed Claude Code version. Hooks must be proven to block what they should. MCP decisions are recorded.

## 4. Detailed tasks
1. **Check the installed Claude Code version and features.**
   - Run `claude --version` and `/doctor`.
   - Confirm the supported formats against the current documentation: subagent frontmatter (`name`, `description`, `tools`, `model`, `skills`); skills (`.claude/skills/<name>/SKILL.md`); commands (`.claude/commands/*.md` with `description`, `argument-hint`, `disable-model-invocation`, `$ARGUMENTS`); `.claude/rules/*.md` with `paths` frontmatter; hooks in `.claude/settings.json` (PreToolUse/PostToolUse, matcher, `permissionDecision` deny/ask).
   - Adjust any file whose syntax isn't supported by the installed version. Don't invent configuration keys.
2. **Load check.**
   - Run `/agents` and confirm all 22 agents load.
   - Confirm `/` lists the 19 commands and the 29 skills.
   - Check that no command and skill share a name.
   - Run `/memory` or the equivalent to confirm `CLAUDE.md` and the unconditional rules load.
3. **Adapt the agents to the real repository.**
   - Update the module paths in agent and skill text to match the structure chosen in Prompt 04 (re-run after Prompt 04 if needed).
   - Keep reviewer agents without Edit permission.
   - Regenerate from `planning/agent-design/*_data.py` with the generators rather than hand-editing generated files.
4. **Hook tests.** Create `tests/hooks/run.sh`, which pipes JSON fixtures into each hook and asserts the decision. It must cover:
   - `rm -rf /`, `docker compose down -v`, `cat .env`, `git push --force` and `DROP DATABASE` → deny
   - `migrate:fresh` outside the test stack → ask
   - `ssh` without an authorization record → deny; with a record → ask
   - writing to `docs/architecture/**` → deny
   - writing `.env` → deny
   - editing `tests/Acceptance/**` → ask
   - private-key content → deny
   - `->skip()` in tests → ask
   - a Jitsi container → deny

   Add `tests/hooks/run.sh` to `make test`. If `jq` is missing in WSL2, install it (`sudo apt-get install -y jq`) and document that.
5. **PostToolUse formatter.** Verify that `format-php.sh` formats a PHP file through the running app container and never blocks.
6. **Settings.** Keep `permissions.deny` for secrets and the architecture folder. Add `permissions.ask` patterns only in the syntax the installed version supports.
7. **MCP.**
   - Evaluate Laravel Boost against the pinned Laravel and Livewire versions. If compatible, install it as a dev dependency, register it in `.mcp.json` as a local stdio server that runs inside the app container, and disable write-capable tools where configurable. Record the result in `docs/adr/0002-mcp-servers.md`.
   - Do not add GitHub, database or deployment MCPs unless the user approves them. Use the `gh` CLI for GitHub.
8. **Framework smoke run.** On a scratch branch, run `/arch-review` on the Prompt 00 diff, `/run-tests` and `/docker-health`. Store the outputs as evidence, then delete the scratch branch.
9. **Contributor guide.** Write `docs/engineering/claude-code-framework.md`: which agent, command and skill to use when; how hooks work; how to request an exception (for example a production deployment authorization record).

## 5. Required Claude Code agents
project-orchestrator (lead), chief-architect, security-engineer (hook review), devops-container-engineer.

## 6. Required skills
release-management, laravel-security, docker-compose-containers.

## 7. Required external tools
Claude Code CLI, jq, Docker, and optionally Laravel Boost.

## 8. Expected files and deliverables
Validated `.claude/**`, `tests/hooks/run.sh` with fixtures, `.mcp.json` (only if approved), `docs/adr/0002-mcp-servers.md`, `docs/engineering/claude-code-framework.md`, and `docs/evidence/PROMPT_02/`.

## 9. Database changes
None.

## 10. Security requirements
Hooks must enforce:
- no reading of `.env` or secrets
- no destructive Docker, DB or git commands
- no production or remote commands without an authorization record
- no edits to the architecture document
- confirmation before acceptance tests are edited
- no Jitsi in this repository

MCP servers get no production access.

## 11. Tenant isolation requirements
Rule `10-tenancy.md` loads when editing `app/**`, `database/**`, `routes/**` and `config/**`. Verify this with a test edit.

## 12. Automated tests
`tests/hooks/run.sh`, with at least the 14 fixtures from task 4, wired into `make test` and CI (from Prompt 03).

## 13. Manual verification
The user runs one denied command interactively, confirms Claude Code refuses it, and reviews the MCP ADR.

## 14. Acceptance criteria
- AC1: All agents, skills and commands load with no syntax warnings.
- AC2: Hook test suite passes; every fixture gives the expected decision.
- AC3: Rules load as designed (unconditional and path-scoped).
- AC4: MCP decision recorded; no unapproved server configured.
- AC5: Framework guide written.

## 15. Dependencies on previous prompts
00, 01 Passed.

## 16. Conditions before proceeding
The user has acknowledged Prompt 01's open questions.

## 17. Documentation updates
Framework guide, ADR 0002, CHANGELOG and the register.

## 18. Final report requirements
Protocol section D, plus the Claude Code version, the list of adaptations made to the shipped configuration, and the hook test output.
