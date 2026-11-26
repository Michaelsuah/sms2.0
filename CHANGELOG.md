# Changelog

## Unreleased

### Prompt 02 — Claude Code development framework
- Validated against Claude Code 2.1.332: 22 agents, 29 skills, 19 commands and 6 rules load. One invalid settings rule removed (`Write(./docs/architecture/**)`; Edit rules cover all editing tools).
- Guard hooks hardened. They now fail closed (exit 2 plus `onFailure: block`) where they used to fail open. A pipefail/SIGPIPE matching bug is fixed. Git rules also match `git -C …`. Deployment authorization records count only when committed; editor and recognised shell writes to that folder are blocked (not airtight: the human confirms every remote command). Coverage is wider for secrets, remote access, destructive commands, governance files and D-54.
- Jitsi Bash guard narrowed (Q-092, approved). D-54 is now also enforced by a file-content guard and `tests/Unit/Infrastructure/NoLiveMediaContainersTest.php`.
- `tests/hooks/run.sh`: 143 JSON fixtures plus a live Pint check and a self-test against vacuous passes, run by `make test` (also `make test-hooks`, `make test-hooks-live`).
- PostToolUse formatter targets this checkout's dev container and never blocks.
- Laravel Boost v2.10.4 (dev only) as a local MCP server. Tinker and RecordRule are excluded; it is off outside the dev app container and the browser-log route is off (ADR 0002).
- Contributor guide: `docs/engineering/claude-code-framework.md`.

### Prompt 01 — Architecture review and implementation blueprint
- Read-only extractor for the architecture document (`scripts/planning/extract_docx.py`); its output stays git-ignored.
- Requirements catalogue verified against v1.4: 248 rows (69 added, 157 corrected, none removed); every section mapped; decision trace corrected.
- New plans: data ownership (`docs/database/`), security and authorization (`docs/security/`), integration register, acceptance gates, traceability matrix skeleton.
- Risk register: a source for every external input; EV-23 to EV-26 added.
- 89 open questions logged (Q-005 to Q-093) and acknowledged by AfroLandTech on 2026-11-26. The prompt amendment patch was approved and applied to 34 prompt files.
- `tests/Unit/Planning/ArchitectureDocumentIntegrityTest.php` fails if the document changes.

### Prompt 00 — Laravel project and Docker development environment
- Laravel 13 project with Livewire 4, Tailwind and Vite.
- Development and isolated test stacks: PHP-FPM, Nginx, MySQL 8.4, Redis, queue, scheduler, Vite, Mailpit.
- Central database, three empty demo tenant databases and a least-privilege database user.
- Pest, Pint and Larastan (level 5) behind `make test`; live stack checks behind `make verify`.
