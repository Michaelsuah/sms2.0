# Changelog

## Unreleased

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
