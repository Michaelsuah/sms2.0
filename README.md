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
| `make test` | Pint, PHPStan and Pest in the isolated test stack |
| `make e2e` | Added in Prompt 03 |
| `make verify` | Check the running stack |
| `make fresh-dev` | Rebuild the local central database (asks first) |

Run tests with `make test`, not inside the development stack: tests abort unless they use a testing database, and the
development database user has no access to one.

## Databases

One MySQL server holds `alt_central` plus `alt_tenant_demo1`, `alt_tenant_demo2` and `alt_tenant_demo3` (empty).
Tenant resolution arrives in Prompt 05.

## Documentation

- Architecture (read-only): `docs/architecture/`
- Versions and environment design: `docs/adr/0001-runtime-versions.md`
- Project rules: `CLAUDE.md`, `.claude/rules/`
