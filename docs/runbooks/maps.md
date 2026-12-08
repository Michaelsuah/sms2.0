# Runbook: School Network Map tile service

Prompt 14 (§8.8.3, §8.8.5, §18.8, §19.2.4; D-62; ADR 0019 §6). The tile service serves the base map only. It holds no school data and cannot reach any database. If it is down, the map shows "Map unavailable" and the list view, filters and typed coordinates keep working (§8.8.4).

> **EV-12 is open.** No production map release can be registered (§8.8.3 "confirmed ... before adoption"; Q-135). Until AfroLandTech records EV-12 as closed, production runs without a base map, and the public map stays disabled (no route exists). Everything below that concerns production applies after that.

## 1. Deployment

- The service is `tiles` in `compose.yaml`, in Compose profile `maps`:
  - image `sms20-tiles:dev`, built from `docker/tiles/Dockerfile`: the upstream `maptiler/tileserver-gl-light:v5.7.0` pinned by digest, with its HIGH/CRITICAL findings removed (D14-5). `make scan` scans it. When MapTiler releases a new version, or a patched package changes, update the FROM line (version and digest) and the patch list, rebuild, then run `make scan` and `make maps-test`;
  - runs as uid 999 with a read-only root file system, `no-new-privileges` and no capabilities;
  - mounts only `storage/maps/active`, read-only.
- Start it locally with `docker compose -f compose.yaml -f compose.dev.yaml --profile maps up -d tiles`. It starts only when `storage/maps/active` points at a registered release (section 6).
- KVM 4: the production deployment (container or systemd unit, release copy path, hostname) is completed in Prompt 43 (P14-F3), with the same restrictions. Tiles are **never built on the server**; copy a finished release directory there (section 6).

## 2. HTTPS and reverse proxy

- Browsers reach the tile server only through Nginx, never directly. `docker/nginx/locations/tiles.conf` serves `location /tiles/`:
  - GET and HEAD only;
  - the upstream is resolved at request time, so Nginx keeps serving the application while the tile server is stopped;
  - `Host $http_host`, so the style and TileJSON URLs follow the address the page used;
  - a one-hour browser cache and `nosniff`.
- The tile server is started with `--public_url /tiles/` (`ALT_MAP_PUBLIC_URL`).
- Only the health check, `.json`, `.pbf` and raster tile paths are proxied; everything else under `/tiles/` is 404. A client `X-Forwarded-Host` is dropped and the browser cache is `private`.
- Production: HTTPS on the existing Nginx, preferably a dedicated hostname (`maps.<domain>`) when DNS and TLS allow (§8.8.3). Set `ALT_MAP_TILES_URL` in the application to that origin's `/tiles` path, and `ALT_MAP_PUBLIC_URL` to the **absolute** public URL the browser uses (never relative in production, so the style and TileJSON URLs never depend on a request's Host header).

## 3. Firewall boundaries

- The container joins only the internal Docker network `tiles`. Its only other member is Nginx. It has no route to MySQL, Redis, the application, the backup agent or the internet.
- It exposes no published port; UFW on the KVM 4 opens 22, 80 and 443 only (Prompt 11).
- `make maps-test` proves this on the running container: name resolution and connections to `mysql`, `redis`, `app`, `queue` and `backup` fail, with a positive control.

## 4. Resource limits

- Limits: 0.5 CPU, 512 MB memory and 128 processes. This is the §8.8.3 starting test target, not a guaranteed allocation.
- Measured on a development workstation (`docs/evidence/PROMPT_14`):
  - idle: about 40–60 MiB;
  - a sustained burst of vector tile requests: CPU held at the 0.5 limit, about 165 MiB of memory.
- These are not capacity figures. Re-measure on the KVM 4 under real use (P14-F6) and record a capacity review before a large increase in schools or map traffic (§8.8.5).

## 5. Monitoring and health checks

- Container health check: `GET http://127.0.0.1:8080/health` every 15 s; the restart policy is `unless-stopped`.
- Prometheus job `blackbox-tiles` probes **through Nginx** (`/tiles/health`):
  - Locally the target is `http://web:8080/tiles/health` (`infra/monitoring/prometheus/targets/tiles.yml`).
  - On the KVM 4, set `MAP_TILES_ENABLED=1` in `/etc/sms20/provision.env` once a production release is active, then re-run the monitoring step.
- Alert `TileServiceUnhealthy` (warning, 5 minutes) is in `docs/runbooks/monitoring-alerts.md#application`.
- Logs: json-file, 10 MB × 3.

## 6. Data updates (new release)

1. Build the release **on a workstation** (`infra/maps/README.md`). The build script refuses to run on the production server.
2. Copy the release directory to `storage/maps/<version>/`, then check the manifest: `php artisan maps:release <version>`. This verifies the SHA-256 and size of every file listed in `RELEASE.json` and refuses unlisted files. The release is then registered: version, provenance, size and manifest SHA-256.
3. Activate it: `php artisan maps:release <version> --activate-only`, or register and activate in one step with `--activate`. Activation checks the files again, retires the current release (the rollback target) and points `storage/maps/active` at the new one. A development release is refused in production.
4. Recreate the container so it mounts the new target:
   ```
   docker compose --profile maps up -d --force-recreate tiles
   ```
5. Check that the container is healthy, that `/tiles/styles/alt-base/style.json` answers, and that the map page shows the attribution.

## 7. Backup and rollback

- Releases are rebuildable artefacts, not school data. They are not in the nightly database or file backups.
- Keep the previous release directory on the server (the rollback target recorded as `previous_version`) and the build inputs (extract, tool digest, config) in the workstation archive. The manifest's `backup_requirement` field says what each release needs.
- **Rollback:** `php artisan maps:release <previous version> --activate-only`, then recreate the container (section 6, step 4). The registry records both activations.

## 8. Incident handling

| Symptom | Action |
|---|---|
| `TileServiceUnhealthy`, map shows "Map unavailable" | Nothing is lost: lists and typed coordinates work. Check `docker compose ps tiles` and the logs. Check that `storage/maps/active` points at a registered release, then recreate the container. If the release was changed on disk, `maps:release <version> --activate-only` refuses it. Roll back (section 7) |
| Map loads but shows no streets | MapLibre worker or tile errors: check the browser console and the Nginx `/tiles/` access log for 4xx/5xx; check the release's `config.json` |
| Suspected tampering with tile files | `php artisan maps:release <version>` on a copy re-verifies every checksum. Activate a known-good release and treat it as a security incident (`docs/runbooks/monitoring-alerts.md`) |
| Attribution missing | Stop: a release without the OpenStreetMap attribution must not be served (§8.8.5). Roll back and fix the build |
| High CPU at the limit for long periods | Expected under bursts (the limit holds). If sustained at school peak hours, record it for the capacity review; do not raise limits without a measurement |
