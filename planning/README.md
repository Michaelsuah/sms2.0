# AfroLandTech SMS 2.0 — Implementation Prompt Programme

This folder takes the authoritative **Requirements, Product Scope & High-Level Architecture v1.4** (`docs/architecture/`) and turns it into a sequential programme of 48 Claude Code prompts. The prompts start at creating the Laravel project and end at final production acceptance.

## How to use
1. Put this `sms2.0` folder on the WSL2 Linux filesystem (e.g. `~/code/sms2.0`) and open Claude Code in it.
2. Execute the prompts **in order**, starting at `prompts/PROMPT_00_CREATE_LARAVEL_PROJECT.md`. Paste a prompt, or run `/implement-module NN` once Prompt 02 has validated the framework.
3. Every prompt follows `prompts/_EXECUTION_PROTOCOL.md`: inspect the existing code first, implement, test, review, store evidence, and write the final report.
4. Track status in `IMPLEMENTATION_PROMPT_EXECUTION_REGISTER.md`. A prompt is `Passed` only when evidence exists for every acceptance criterion.
5. Supply the external inputs in `risk-register/RISK_AND_EXTERNAL_DEPENDENCY_REGISTER.md` (prices, agreements, legal answers, authorizations) as they become available. Claude Code never invents them.

## Contents
| Path | What it is |
|---|---|
| `MASTER_IMPLEMENTATION_PROMPT_INDEX.md` | The 48 prompts, their phases, agents and architecture sections |
| `IMPLEMENTATION_PROMPT_EXECUTION_REGISTER.md` | Status tracking per prompt |
| `prompts/` | `_EXECUTION_PROTOCOL.md` and `PROMPT_00` … `PROMPT_47` |
| `architecture-review/` | Source verification (checksum), architecture digest, section list |
| `requirements-analysis/` | Requirements catalogue (179 rows, each with § source, owner, deps, DB, roles, security, tests, completion, phase, prompt), CSV, decision trace; generator scripts |
| `COVERAGE_MATRIX.md` | Requirement → prompt → agent → tools → acceptance test → status, plus all 256 numbered sections mapped |
| `implementation-roadmap/IMPLEMENTATION_ROADMAP.md`, `IMPLEMENTATION_DEPENDENCY_MAP.md` | Phase gates, parallelism, dependency graph |
| `CLAUDE_CODE_TOOL_REGISTER.md` | Every development and production tool: purpose, where it runs, mandatory or optional, security, verification |
| `tool-assessment/DOCKER_ARCHITECTURE.md` + `docker-reference/` | Container design and validated Compose/Dockerfile/Nginx reference files |
| `AGENT_RESPONSIBILITY_MATRIX.md`, `SKILL_REGISTER.md`, `agent-design/` | The 22 agents and 29 skills (data files and generators) |
| `MCP_INTEGRATION_ASSESSMENT.md` | MCP evaluation. Nothing is installed by default |
| `risk-register/` | 22 external prerequisites with safe interim behaviour, and 18 risks |
| `verify_programme.py`, `VERIFICATION_RECORD.md` | Mechanical checks of this package (all passing) |

The repository root also contains `CLAUDE.md` and `.claude/`:
- 22 agents, 29 skills, 19 slash commands
- 6 rules
- PreToolUse/PostToolUse hooks with `settings.json`. The hooks block destructive commands, `.env` reads, edits to the architecture document, production access without an authorization record, and Jitsi on the main VPS, and they ask before acceptance tests are changed.

## Regenerating artefacts
```bash
python3 -I planning/requirements-analysis/generate.py     # catalogue, CSV, decision trace, coverage, index, register
python3 -I planning/agent-design/generate_agents.py       # .claude/agents + responsibility matrix
python3 -I planning/agent-design/generate_skills.py       # .claude/skills + skill register
python3 -I planning/verify_programme.py                   # verification
```
`generate.py` creates the execution register only if it does not exist yet, so it never overwrites live status.
