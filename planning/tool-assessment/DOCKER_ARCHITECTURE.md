# Docker and Container Architecture

Reference files are in `docker-reference/`. `docker compose config -q` passed on both stacks: dev with the `maps` and `tools` profiles, and test with the `browser` profile. Prompt 00 copies these files into the project root and adapts them. Prompt 03 completes the test stack. Image tags marked "pin" must be fixed to exact versions in Prompt 00 or Prompt 03.

## Principles applied
1. **One application image, three roles.** `app` (php-fpm), `queue` (`queue:work`) and `scheduler` (`schedule:work`) share the `x-app` anchor and the same image. They differ only in their command.
2. **One MySQL server, many databases** (§9.1). Every school gets a database, not a container. Locally, `init-tenants.sql` creates the central database plus three demo tenants (§9.5). After that, provisioning is done by the application (Prompt 05).
3. **Private networks.**
   - `backend` (internal) carries app, MySQL and Redis.
   - `frontend` carries Nginx and Vite.
   - `tiles` (internal) is shared only by Nginx and the tile server.
   - MySQL and Redis are never published, except to `127.0.0.1` in dev when needed.
4. **Hardening.**
   - Non-root `app` user, `no-new-privileges`, `cap_drop: ALL` where compatible.
   - The tile container is read-only with a read-only data mount, has no secrets, no database network and no Docker socket, and is limited to 0.5 CPU / 512 MB (§8.8.3, §18.8).
   - No container mounts `/var/run/docker.sock`.
5. **Secrets.** Secrets are passed as Docker secrets or `.env` files that are never committed. Example files end in `.example`. Production uses root-owned secret files outside the repository (§18.5 key management).
6. **Health checks** on every service. Named volumes hold MySQL and Redis data. The test stack uses `tmpfs` for MySQL so every run starts from a clean database.
7. **Jitsi is not here.** Live media is separate infrastructure on its own server (D-54). Prompt 32 writes its deployment notes in `infra/media-server/`, and the guard hook denies Jitsi images in any compose file of this repository.

## Service matrix
| Service | Base | Dev | Test | Production (decided in Prompt 43) |
|---|---|---|---|---|
| app (php-fpm) | ✔ | bind-mount source, xdebug off by default | ✔ | Option A: native PHP-FPM under systemd. Option B: `prod` image target |
| queue | ✔ | ✔ | ✔ (sync driver acceptable for unit tests) | Supervisor-managed workers per queue (§19.2.2) |
| scheduler | ✔ | ✔ | — | cron `schedule:run` or a scheduler container |
| web (nginx) | ✔ | 127.0.0.1:8080 | ✔ | Host Nginx with TLS reverse proxy |
| mysql 8.4 | ✔ binlogs on | 127.0.0.1:33060 optional | tmpfs | Host MySQL, binlog shipping every 15 min (§19.3) |
| redis 7.4 | ✔ AOF | ✔ | ephemeral | Host Redis bound to localhost |
| vite (node 22) | — | 127.0.0.1:5173 | build only in CI | Assets built in CI, not on the server |
| mailpit | — | 127.0.0.1:8025 | optional | Real SMTP provider |
| playwright | — | — | `--profile browser` | — |
| tiles (TileServer GL) | `--profile maps` | ✔ | optional | Isolated container behind Nginx (§8.8.3) |
| phpmyadmin | — | `--profile tools`, localhost only | — | Not deployed |
| clamav | — | added in Prompt 31 | ✔ (EICAR test) | Host service (§10.11.4) |

## Production decision (deferred to Prompt 43, with evidence)
The architecture says exact Compose, Nginx and firewall configuration "is prescribed only after inspecting the actual deployment" (§8.8.3). Prompt 43 compares two options on the real VPS:
- **(A)** native Nginx, PHP-FPM, MySQL and Redis with Supervisor, matching §9.6's wording, and Docker only for the tile container.
- **(B)** a production Compose file.

Prompt 43 records the choice as an ADR. Option A is the default recommendation because §9.6 and §19.2.2 describe host-level Supervisor and MySQL buffer sizing on a 16 GB host.

## Commands
```bash
cp docker/secrets/mysql_root_password.txt.example docker/secrets/mysql_root_password.txt   # then change it
docker compose -f compose.yaml -f compose.dev.yaml up -d --build
docker compose -f compose.yaml -f compose.dev.yaml exec app php artisan migrate
docker compose -f compose.yaml -f compose.test.yaml run --rm app php artisan test --parallel
docker compose -f compose.yaml -f compose.test.yaml --profile browser up --abort-on-container-exit playwright
```
Prompt 00 wraps these in a `Makefile` or `bin/` scripts (`make up`, `make test`, `make e2e`).
