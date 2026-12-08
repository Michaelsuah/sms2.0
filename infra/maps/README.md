# Map tile releases (Prompt 14, D-62, §8.8.3)

Base-map tiles are **prepared off-server** and released as versioned, checksummed directories. Nothing here runs on the
production server. Operations (activation, rollback, monitoring, incidents) are in `docs/runbooks/maps.md`; licences
in `docs/licences/maps.md`; design in ADR 0019 §6.

## A release

```
storage/maps/<version>/
  RELEASE.json          manifest: version, environment, source, source_date, tool, attribution, licence_notes,
                        backup_requirement, files {path: {sha256, size}}
  config.json           TileServer GL configuration (this folder's config.json)
  liberia.mbtiles       vector (or, for the test fixture, raster) tiles
  styles/alt-base.json  AfroLandTech style (no sprites)
  fonts/<fontstack>/    glyph PBFs
```

`php artisan maps:release <version>` verifies every file against the manifest (SHA-256 and size; unlisted files are
refused) and registers it; `--activate` (or `--activate-only` later) points `storage/maps/active` at it and keeps the
previous release as the rollback target. A development release is never activated in production; a production
release cannot be registered while EV-12 is open.

## Files here

| File | What |
|---|---|
| `build-dev-release.sh <yymmdd>` | DEVELOPMENT release from the Geofabrik Liberia extract of that date: download + MD5 check, tilemaker (pinned by digest) with the OpenMapTiles profile minus shapefile layers, our style and config, Noto Sans glyphs from the pinned TileServer GL image, then the manifest. Refuses to run on the production server (`/etc/alt-backup` present or `ALT_PRODUCTION_HOST` set). Needs Docker and network access on a workstation |
| `make-fixture-release.py <dir>` | Small synthetic TEST release (raster squares, zoom 0–3, no network, no third-party data). `make e2e` and `make maps-test` generate `storage/maps/e2e-fixture` with it |
| `make-manifest.py <dir> ...` | Writes `RELEASE.json` for a release directory |
| `config.json` | TileServer GL configuration: only our style and data; no remote icons, no inline images, no rendered (raster) endpoints |
| `style/alt-base.json` | AfroLandTech base style for the OpenMapTiles schema: self-hosted glyphs, no sprites, no external URL |

## Build the development release

```
infra/maps/build-dev-release.sh 261201
docker compose -f compose.yaml -f compose.dev.yaml exec app php artisan maps:release dev-20261201-liberia --activate
docker compose -f compose.yaml -f compose.dev.yaml --profile maps up -d --force-recreate tiles
```

`storage/maps/` is git-ignored: releases are artefacts, never committed.
