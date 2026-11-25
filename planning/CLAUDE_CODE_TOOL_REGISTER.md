# Development Tool Register

**Where it runs:** W = Windows host, L = WSL2 Ubuntu 24.04, D = Docker container, CI = GitHub Actions, P = production server. **M/O** = mandatory or optional. Claude Code runs inside WSL2 (L) and drives Docker through `docker compose`. It never needs a PHP or MySQL install in WSL2, because those run in containers.

| Tool | What it does | Why SMS 2.0 needs it | M/O | Runs in | How Claude Code uses it | Used by (agents / skills) | Install / config | Security notes | Verified by |
|---|---|---|---|---|---|---|---|---|---|
| Windows 11 | Host OS | Developer workstation | M | W | Not directly | — | WSL2 enabled | Keep updated | `wsl --status` |
| WSL2 + Ubuntu 24.04 | Linux environment | Same tooling as production Ubuntu | M | L | All shell work | all | `wsl --install -d Ubuntu-24.04`; project lives in Linux FS (`~/code/sms2.0`), not `/mnt/c` (performance) | No secrets in Windows-shared paths | `lsb_release -a` |
| VS Code + WSL extension | Editor | Human review of diffs | O (recommended) | W→L | — | — | `code .` from WSL | Workspace trust on | Opens in WSL |
| Claude Code | AI engineering agent | Executes the prompt programme | M | L | — | all | `npm i -g @anthropic-ai/claude-code` or native installer; `.claude/` in repo | Permissions + hooks in `.claude/settings.json` | `/doctor` |
| Git | Version control | History, branches per prompt | M | L, CI | commit per prompt; never force-push | all | user.name/email; `main` protected | Gitleaks pre-commit | `git status` |
| GitHub | Remote, PRs, Actions | Review + CI | M | cloud | via `gh` | devops, code-reviewer | branch protection on `main` | least-privilege tokens | PR checks green |
| GitHub CLI | GitHub from terminal | PRs, CI status | O | L | `gh pr create`, `gh run watch` | project-orchestrator | `gh auth login` (scoped) | no token in repo | `gh auth status` |
| PHP 8.4 (≥8.3) | Runtime | Laravel 13 requires ≥ 8.3 | M | D, CI, P | `docker compose exec app php …` | backend | Dockerfile ext: pdo_mysql, intl, gd, zip, bcmath, opcache, pcntl, redis, exif | `expose_php=Off` | `php -v` in container |
| Composer 2 | PHP dependencies | Packages | M | D, CI | `composer require` in container | backend | lock file committed | `composer audit` in CI | audit clean |
| Laravel 13 | Framework | Confirmed product stack | M | D, P | artisan | all | pinned in Prompt 00 after checking current support | follow security releases | `php artisan about` |
| Livewire 4 | Server-driven UI | D-06 | M | D | components | frontend | pinned compatible with Laravel 13 | keep ≥ hardened release | component tests |
| MySQL 8.4 LTS | Database (central + one per school) | §9 | M | D, P | via artisan/migrations; never manual schema edits | database-architect, tenancy | binlogs enabled | no public port; per-tenant users (IR-01) | health check + migrations |
| Redis 7.4 | Cache, queues, locks | tenant-aware queues, rate limits | M | D, P | queue/cache drivers | backend, tenancy | AOF on | bind localhost / internal network | `redis-cli ping` |
| Node.js 22 LTS + npm | Asset build | Vite/Tailwind | M | D, CI | `npm ci`, `npm run build` | frontend | `package-lock.json` committed | `npm audit` | build succeeds |
| Laravel Vite | Bundling | §30.1 | M | D, CI | `@vite` directives | frontend | — | — | manifest built |
| Tailwind CSS | Styling | D-06 | M | D | utility classes, design tokens | frontend, ux | config per Prompt 09 | — | build |
| Alpine.js (bundled with Livewire) | Small JS behaviour | D-06 | M | browser | never install a second copy | frontend | — | — | CI check: no separate `alpinejs` dependency |
| SweetAlert2, Toastr, Lucide, MapLibre GL JS | UI libraries named in §30.1 | D-06, D-64 | M | browser | npm deps | frontend | licence check | — | dependency audit |
| Docker Desktop (WSL2 backend) or Docker Engine in WSL2 | Containers | dev/test parity | M | W/L | `docker compose` | devops | WSL integration enabled for Ubuntu | no socket in app containers | `docker info` |
| Docker Compose v2 | Orchestration | Multi-service stack | M | L, CI | base/dev/test files | devops | `compose.yaml` + overrides | — | `docker compose config -q` |
| Nginx | Web server / reverse proxy | §19.2.2 | M | D, P | config files | devops, infra | security headers | TLS in prod | health check |
| PHP-FPM | PHP process manager | §9.6 | M | D, P | — | devops | pool sizing from measurements | non-root | `php-fpm -t` |
| Queue worker / scheduler | Background jobs | tenant-aware jobs; named queues | M | D, P (Supervisor) | artisan | backend, infra | queues: notifications, sync, billing, aggregation, reports, default | — | health checks; failed-jobs alert |
| Mailpit | Email capture | Test email channel | M (dev) | D | Mailpit UI/API in tests | integrations | localhost only | — | message received |
| Pest (PHPUnit underneath) | Testing | Every prompt's tests | M | D, CI | `php artisan test` | qa, all | Pest + arch plugin | — | suite green |
| Laravel Pint | Formatting | Consistent code | M | D, CI, hook | PostToolUse hook formats PHP | all | `pint.json` | — | `pint --test` |
| Larastan (PHPStan) | Static analysis | Type safety | M | D, CI | `vendor/bin/phpstan` | code-reviewer | level raised progressively (start 5, target 8) | — | 0 errors at level |
| Playwright | Browser E2E | Role flows, PWA, mobile viewport | M | D (profile browser), CI | `npx playwright test` | qa | pinned image = package version | test data only | E2E green |
| axe-core (@axe-core/playwright) | Accessibility checks | §30.5 | M | CI | in Playwright tests | ux-accessibility | — | — | 0 serious/critical |
| Gitleaks | Secret scanning | No committed secrets | M | L (pre-commit), CI | `/security-audit` | security | `.gitleaks.toml` | — | clean scan |
| Trivy | Image/dependency/config vuln scanning | Container security | M | CI, L | `/container-scan` | devops, security | fail on HIGH/CRITICAL (with documented exceptions) | — | report clean |
| OWASP ZAP | Dynamic security scan | Pentest baseline | M (Prompt 42) | D/CI against local/staging only | `/pentest` | penetration-tester | baseline + authenticated scans | **never against production or third-party hosts** | report triaged |
| k6 | Load testing | No capacity claim without evidence (§9.6, §19.2.4) | M (Prompts 39, 41) | D/L against local/staging | `/perf-review` | performance | scripts in `tests/load/` | staging only | thresholds recorded |
| ClamAV | Malware scanning | §10.11.4 | M (from Prompt 31) | D, P | Scanner interface | integrations, security | freshclam updates | — | EICAR quarantined |
| TileServer GL | Map tiles | D-07 | M (from Prompt 14) | D, P | profile `maps` | devops | pinned version; licence verified (EV-12) | isolated | tiles served via Nginx |
| PDF renderer (e.g. headless Chromium via Browsershot, or dompdf) | Grade sheets, documents, ID cards | §10.4.4, §10.4.10, §11.7 | M (from Prompt 21) | D, P | chosen by ADR in Prompt 21 | backend | CR80 and certificate sizes | no remote resource loading | golden PDF tests |
| Backup tooling (mysqldump/mysqlbinlog + restic or borg) | Encrypted off-server backups | §19.3 | M (from Prompt 11) | P, D (drills) | `/backup-restore-test` | infra-dr | keys outside repo and backups | encryption before leaving VPS | restore within RTO |
| Monitoring (e.g. Netdata or Prometheus node exporter + Uptime Kuma + Laravel health checks) | Observability | §19.2.4 | M (from Prompt 11) | P, D | dashboards and alerts | infra-dr, performance | chosen by ADR in Prompt 11 | no public dashboards | alert test fired |
| Supervisor | Process control | §9.6 | M (prod) | P | config files | infra | per-queue programs | — | `supervisorctl status` |
| Certbot / ACME | TLS certificates | §18.5 | M (prod) | P | — | infra | auto-renew + expiry alert | — | cert valid |
| UFW + fail2ban | Host firewall/abuse | §18.1 | M (prod) | P | — | infra | only 22/80/443 open | SSH key-only | port scan |

Tools deliberately **not** used:
- Bootstrap and jQuery (D-06).
- React, Vue and Inertia (approval required).
- PostGIS (D-07).
- Any third-party map tile service at runtime (D-07).
- Paid conferencing SaaS (§10.11.15).
- A second Alpine.js instance (§30.1).
- A sharding library (§9.1).
- Off-the-shelf multi-tenancy packages are allowed only if Prompt 05's ADR shows they fit database-per-school with a central registry and resolver without compromising isolation. A thin in-house resolver is the default recommendation.
