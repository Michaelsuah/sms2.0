# ADR 0001 — Runtime versions and local environment design

- **Type:** implementation recommendation. It is not a product decision and changes no confirmed decision (D-01…D-71).
- **Date:** 25 November 2026 (Prompt 00)
- **Architecture:** §6, §9.5, §9.6, §19.2.2, §30.1; D-05, D-06, D-11, D-54
- **Requirements:** TEN-07, TEN-08, UI-01

## Versions

| Component | Version | Reason |
|---|---|---|
| PHP | 8.4.28 (fpm, Alpine since Prompt 03, see ADR 0003 #1; was Debian bookworm) | Prompt 00 prefers 8.4; Pest 5 requires 8.4. `composer.json` requires `^8.4` and pins the platform to 8.4.28 |
| Laravel | 13.44.1 | Current stable 13.x |
| Livewire | 4.4.10 | Current 4.x; supports Laravel 13. Bundles the only Alpine copy |
| Pest / arch / laravel plugins | 5.3.7 / 5.0.0 / 5.0.1 | Current |
| Larastan | 3.15.0 at level 5 | Current 3.x |
| Pint | 1.32.3, Laravel preset | Current |
| Node | 22.23.5 | Prompt 00 names node:22. Node 22 reaches end of life on 30 April 2027; see "Follow-up" |
| Vite / Tailwind | 8.x / 4.x (exact versions in `package-lock.json`) | Laravel 13 skeleton |
| MySQL | 8.4.13 (LTS) | Project stack |
| Redis | 7.4.12 | Project stack |
| Nginx | 1.30.8 (stable) | The reference file named 1.27, which no longer receives fixes |
| Composer | 2.11.3 | Current 2.x |
| Mailpit / phpMyAdmin | 1.34.0 / 5.2.3 | Development only |
| TileServer GL light | 5.7.0, profile `maps`, not started | Pinned only so that no tag floats. Prompt 14 chooses the version and checks the licence (EV-12) |
| phpredis / Xdebug | 6.3.0 / 3.5.3 | Image build arguments |

## Changes from the reference Docker files

1. **Separate project name for the test stack** (`sms20-test`). With one shared name, `make test` would recreate the development MySQL and Redis containers.
2. **No `env_file`.** Laravel reads `.env` from the bind mount. Passwords stay out of `docker inspect`, and the test stack sets its own database explicitly. Both stacks still share the bind mount, so values that the test stack does not override come from the same local `.env`.
3. **Least-privilege database user.** `alt_app` has rights on `alt_central` and `alt_tenant_%` only. Rights on `alt_central_testing%` exist only in the test stack, so tests started by mistake in the development stack are refused by MySQL. `phpunit.xml` forces the testing database, and `tests/TestCase.php` aborts when configuration is cached or the database is not a testing database.
4. **MySQL, Redis and Nginx run as non-root with all capabilities dropped.** The optional phpMyAdmin and Playwright containers are also non-root with all capabilities dropped. MySQL 33060 is not published; phpMyAdmin (`make tools`, localhost only) covers inspection.
5. **Nginx mounts only `public/` and `storage/app/public`** and executes only `index.php`.
6. **`docker/secrets` is masked** inside the app, queue, scheduler, Vite and Playwright containers, so they cannot read the MySQL root password through the bind mount.
7. **Health checks use exec form.** `pgrep -f` inside `sh -c` matches its own shell and always reports healthy. PHP-FPM is checked by connecting to port 9000 rather than by a config test.
8. **`backend` stays internal in development.** The app container also joins `frontend` so Composer has outbound access.
9. **Tile proxy** lives in `docker/nginx/locations/tiles.conf.disabled`, so Nginx starts without the tiles host.
10. **No MySQL client in the app image.** (Originally: Debian ships the MariaDB client.) The Alpine image (ADR 0003) installs none either; Prompt 11 chooses the backup tooling.
11. **Vite hot file is used only when `APP_ENV=local`**; every other environment uses built assets.

## Recorded for later prompts

- Laravel's default `users`, `cache` and `jobs` tables are in `alt_central` for now. Prompt 04/05 moves `users` into the proper domain design and splits migrations into `database/migrations/central` and `database/migrations/tenant`.
- The `prod` image target builds, but whether production uses containers at all is decided in Prompt 43.

## Accepted deviation

Prompt 00 §16 names WSL2 Ubuntu 24.04. This machine runs Ubuntu 26.04.1 LTS. AfroLandTech approved continuing on 25 November 2026. All tooling runs in containers, so host versions are limited to Docker, Git and Make.

## Follow-up

Move to a newer Node LTS before 30 April 2027 (suggested: Prompt 03 or 09).
