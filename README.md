# AfroLandTech SMS 2.0

Multi-tenant school management system for Liberian schools. This repository currently contains the development
foundation only. No school-management feature exists yet; they are added by the numbered prompts in
`planning/prompts/`.

## Quick start

You need Docker (Compose v2), Git and Make. Keep the repository on the Linux filesystem, not under `/mnt/c`.

```bash
make init      # creates local secrets and .env with random values (never overwrites)
make up        # builds and starts everything, waits until healthy
make migrate   # central migrations
make verify    # checks the running stack
```

| Service | Address |
|---|---|
| Application | http://127.0.0.1:8080 |
| Health check | http://127.0.0.1:8080/up |
| Mailpit (development email) | http://127.0.0.1:8025 |
| Vite dev server | http://127.0.0.1:5173 |
| phpMyAdmin (optional, `make tools`) | http://127.0.0.1:8081 |

## Try it in a browser (local demo sign-ins)

No account or password is ever seeded. To explore the interface, create local demo sign-ins:

```bash
make up
make demo-accounts   # migrates, seeds the catalogs and demo schools, then asks for ONE password used by every demo account
```

It prints a table of sign-ins. Open the app at **http://127.0.0.1:8080** (the address the development setup is
configured for). Platform `admin@demo.local` (with the feature-management permissions), governance
`ministry@demo.local` and `county@demo.local` sign in at `/platform/login` and `/governance/login`. School users
`admin`, `principal`, `teacher`, `bursar`, `registrar`, `librarian`, `student` and `parent` sign in at `/school/login`
with school code `DEMO1` or `DEMO2`.

- Platform, governance, school administrator, principal and bursar accounts set up an authenticator app (MFA) at first sign-in.
- Use a separate browser profile or private window per domain (platform, governance, school): a session of one domain gets 403 on another.
- Safe to run again; `make demo-accounts args="--reset-passwords"` sets a new password on the existing demo accounts.
- Refused outside local development. Many modules are still "In development": release one on the platform's
  Feature catalog, then grant and activate it for a demo school.

## Make targets

| Target | What it does |
|---|---|
| `make init` | Create local secret files and `.env` |
| `make up` / `make down` | Start / stop the stack (data is kept) |
| `make build` / `ps` / `logs s=queue` | Rebuild the image / status / follow logs |
| `make shell` | Shell in the app container |
| `make artisan cmd="route:list"` | Run Artisan |
| `make composer cmd="show"` / `make npm cmd="run build"` | Run Composer / npm |
| `make npm-build` | Build production assets |
| `make migrate` | Run central migrations |
| `make demo-accounts` | Local only: demo sign-ins for every main role (asks for one password) |
| `make test` | All quality gates: `test-fast` then `e2e` |
| `make test-fast` | Hook tests, Gitleaks, Pint, PHPStan, Pest (all groups, coverage gate); no browser |
| `make e2e` | Playwright + axe, desktop and throttled 360×640 mobile |
| `make isolation` | Tenant isolation test group only |
| `make scan` | Gitleaks, Trivy (fs, config, image), `composer audit`, `npm audit` |
| `make git-hooks` | Install the Gitleaks pre-commit hook |
| `make evidence n=NN` | Copy the latest test output summaries into `docs/evidence/PROMPT_NN/` |
| `make verify` | Check the running stack |
| `make fresh-dev` | Rebuild the local central database (asks first) |

Run tests with `make test`, not inside the development stack: tests abort unless they use a testing database, and the
development database user has no access to one.

## Tests and CI

`make test` runs every gate that CI runs except the scanners (`make scan`). CI (`.github/workflows/ci.yml`) runs
each gate as its own job on every pull request to `main`, using the same Makefile targets and Docker images.
Details: `docs/engineering/quality-gates.md`. Dependency rules: `docs/engineering/dependency-policy.md`. Required
checks and branch protection: `docs/engineering/branch-protection.md`.

## Databases

One MySQL server holds `alt_central` plus `alt_tenant_demo1`, `alt_tenant_demo2` and `alt_tenant_demo3` (empty).
Tenant resolution arrives in Prompt 05.

## Documentation

- Architecture (read-only): `docs/architecture/`
- Versions and environment design: `docs/adr/0001-runtime-versions.md`
- Quality gates and CI: `docs/adr/0003-quality-gates-and-ci.md`, `docs/engineering/`
- Project rules: `CLAUDE.md`, `.claude/rules/`
