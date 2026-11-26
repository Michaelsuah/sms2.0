# AC3: rules load as designed (Prompt 02, §11)

Claude Code 2.1.332, VS Code extension session in `/home/afrolandtech/projects/sms2.0`, 2026-11-26. Observed by the lead agent in this session; the harness injects a rule's text into the conversation at the moment it loads.

| Rule | `paths` | Trigger in this session | Observed |
|---|---|---|---|
| `00-governance.md` | none (unconditional) | Session start | **Loaded at start**, together with `CLAUDE.md` (both in the initial project instructions) |
| `10-tenancy.md` | `app/**/*.php`, `database/**/*.php`, `routes/**/*.php`, `config/**/*.php` | `Read config/app.php` (before writing `config/boost.php`), the §11 test edit | **Loaded** immediately after the read |
| `20-authorization.md` | `app/**/*.php`, `routes/**/*.php`, `resources/views/**/*.blade.php` | `Read config/app.php` | **Not loaded**, which is correct: `config/**` is outside its paths |
| `50-testing.md` | `tests/**`, `phpunit.xml`, `playwright.config.*` | `Write tests/hooks/fixtures.json` | **Loaded** immediately after the write |
| `30-finance.md`, `40-frontend.md` | module, resources and Livewire paths | No matching file touched (Prompt 02 has none) | Not loaded, as expected. Syntax is the same `paths:` list form as the rules above |

Documentation check (code.claude.com/docs/en/memory, read 2026-11-26): "Rules without `paths` frontmatter are loaded at launch". "A path-scoped rule loads when Claude uses the Read, Write, or Edit tool on a matching file." `paths` is the only field Claude Code reads from a rule, and all six rules use only that field.

Manual check for AfroLandTech (§13): run `/memory` in a new session. It lists `CLAUDE.md` and `.claude/rules/00-governance.md` before any file is touched.
