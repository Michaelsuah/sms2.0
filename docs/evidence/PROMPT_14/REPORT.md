# Prompt 14 — School location verification and self-hosted School Network Map — Final Report

Status: Passed with recorded deferrals (8 December 2026)
Branch/PR/commit: `prompt/14-school-network-map`, rebased onto `main` after PRs #16 and #17 (start 24b89a3, code 67c18bb + 5348651, tests 1d55b27, docs ecc705c, evidence b07f44c); PR #18 (https://github.com/Michaelsuah/sms2.0/pull/18)

Current state found at start (`CURRENT_STATE.md`): Prompts 10 and 12 had passed.
- **Reused, not rewritten:**
  - coordinates on `onboarding_records` and `school_profiles`, with `location_status` defaulting to pending;
  - the D-60 `LocationVerification` operation (not yet wired);
  - the platform `location.verify`, governance `map.view` and school `location.propose_correction` permissions;
  - `GeoScope`, `GeoScopedRepository` and `CurrentDistrict::asOf`;
  - a hardened but incomplete Compose `tiles` service (no health check, log rotation or Nginx attachment) and a disabled `tiles.conf`;
  - placeholder `deo.map` and `ceo.map` widgets.
- **Missing:** location capture and verification, the history, the GeoJSON endpoints, the maps, the tile container, releases and their documentation.

## Requirements addressed

| ID | Status | Notes |
|---|---|---|
| MAP-01 | Done | Capture, validation, D-60 verification, corrections, history, photo viewer |
| MAP-02 | Partial | The Prompt 14 part is done. Waiting: KVM 4 deployment and hostname (Prompt 43, P14-F3). Production releases are blocked while EV-12 is open (Q-135) |
| MAP-03 | Partial | Platform and governance maps and endpoints are done. Waiting: the public map (Prompt 33, after EV-12) |
| MAP-04 | Done | |
| MAP-05 | Partial | Attribution, licence record, runbook and measurements are done. Still open: licence verification (EV-12, AfroLandTech) and the capacity review (Prompt 46) |
| GEO-04 | Done (extended) | |
| GEO-06 | Done (used) | |
| TEN-06 | Extended | Map endpoints and location actions |

Register follow-ups closed:
- P07-F5: an arch test now checks that every public query method of a `GeoScopedRepository` applies the scope.
- P10-F4: the governance map resolves district and county from the same date as the scope (D-39).
- D-60 row 8 is wired.

## What was built

- **`app/Modules/Mapping`**:
  - `Actions`: `SchoolLocations`, `LocationValidator`, `MapAuthority` and `PhotoSanitizer`.
  - `Geo`: `PlatformSchoolGeo`, `SchoolGeoRows`, `GeoFilters`, `GeoJson`, `GeoCache` and `BoundaryData`.
  - `Governance/GovernanceSchoolGeo`.
  - `Http`: GeoJSON, capture, correction and photo controllers.
  - `Livewire`: the platform map, verifications, releases, the school location page, the governance map and the school correction page.
  - `Releases/MapReleases` and the `maps:release` and `mapping:expire` commands.
- **D-60 framework**, both changes backwards-compatible: `ApprovalOperation::requesterDomains()` and `ApprovalService::open(..., ttlHours:)`.
- **Browser:**
  - `resources/js/map/index.js`: MapLibre GL JS 6.11.2 imported on demand, with its worker bundled.
  - `resources/views/mapping/**`.
  - `resources/views/dashboard/widgets/governance-map.blade.php`, which replaces the DEO and CEO placeholders.
- **Tile server:**
  - `docker/tiles/Dockerfile` (D14-5): built FROM `maptiler/tileserver-gl-light:v5.7.0`, pinned by digest, with its HIGH/CRITICAL findings removed.
  - Compose service `tiles` (profile `maps`) and `docker/nginx/locations/tiles.conf`.
  - `infra/maps/`: development build, fixture generator, style and configuration.
  - Monitoring: `blackbox-tiles` target, and `MAP_TILES_ENABLED` on the KVM 4.
- **Permissions:** platform `map.view`, catalog v5 (D14-1). Feature `platform.mapping` moves to pilot.
- **Docs:**
  - ADR 0019.
  - `docs/modules/mapping.md`, `docs/runbooks/maps.md`, `docs/licences/maps.md` and `infra/maps/README.md`.
  - Decisions file (D14-1–D14-5, N14-1–N14-9, P14-F1–P14-F9).
  - Q-135–Q-140, the CHANGELOG and the traceability matrix.

## Database changes

- **Central:** migration `2026_12_05_000001_create_mapping_tables`.
  - New tables: `school_locations`, `school_location_history` (append-only through triggers), `location_correction_requests` and `map_releases`.
  - New columns `location_method` and `location_accuracy_m` on `onboarding_records`.
- **Tenant:** none. An isolation test checks this.

## Tests

All gates were run on 8 December 2026, one at a time on a quiet stack. Outputs are in `test-output/`, with a manifest.

| Suite | Command | Result |
|---|---|---|
| Hooks, Gitleaks, Pint, PHPStan, Pest with coverage | `make test-fast` | Pest 1,315 passed (17,689 assertions), 0 failed. Coverage gate passed: app/Modules 88.2%, app/Support 90.6% |
| Isolation | `make isolation` (inside `test-fast`) | 119 passed (396 assertions), including `MappingIsolationTest` (7) |
| Browser: Playwright + axe, desktop and throttled mobile | `make e2e` | 61 passed, including `tests/e2e/map.spec.ts` (2 tests × 2 projects) |
| Tile container | `make maps-test` | 28 passed, 0 failed |
| KVM 4 scripts and ShellCheck | `tests/infra/run.sh` | 31 passed, 0 failed |
| Monitoring rules and alert tests, including the `blackbox-tiles` target | `make monitoring-test` | Passed |
| Backup and restore suite (Prompt 14 changed only a ShellCheck directive in `infra/backup/lib/downloads.sh`) | `make backup-test` | 86 passed, 0 failed |
| Scanners: Gitleaks, Trivy fs/config/images, composer and npm audit | `make scan` | Clean. `sms20-tiles:dev`: 0 HIGH/CRITICAL |

New Pest tests in Prompt 14:
- Acceptance: AC1 11, AC2 8, AC3 13, AC4 5.
- `tests/Feature/Mapping`: validator 17, workflow 13, GeoJSON API 17, location API 6, screens 12, review findings 18.
- Isolation: 7.
- Arch geo-scope test: 4 (1 new).
- The permission matrix is extended to every new route.

The gallery visual baseline was re-recorded once (`make e2e-update-snapshots`) for the four new Lucide map icons. The old and new images differ only in the icon grid (rows from y = 5380), and the new page is 46 px taller.

`test-output/monitoring/alert-drill.txt` is the Prompt 11 drill (2 December), copied unchanged; Prompt 14 did not rerun the drill. Every other file in `test-output/` comes from the 8 December runs (dates in `MANIFEST.md`).

## Acceptance criteria

| AC | Result | Evidence |
|---|---|---|
| AC1 §8.8.5 list | PASS (automated). The manual phone check is open | `ACCEPTANCE_CHECKLIST.md`; `tests/Acceptance/Prompt14/Ac1SchoolNetworkMapTest.php`; `tests/e2e/map.spec.ts` |
| AC2 container isolated and limited (Trivy clean) | PASS | `Ac2TileContainerIsolatedTest.php`; `test-output/maps/tiles-tests.txt`; `test-output/security/trivy-image-tiles.txt` and `trivy-config.txt` |
| AC3 versioned, checksummed releases, prepared off-server | PASS | `Ac3TileReleasesTest.php`; `ReviewFindingsTest.php` (links, paths, atomic switch) |
| AC4 public map disabled until EV-12 | PASS | `Ac4PublicMapDisabledTest.php`; permission matrix |

## Container resource measurements

These were measured on a development workstation. They are not capacity figures (§8.8.3: 0.5 CPU / 512 MB is the starting test target).

| Run | Idle | Under load |
|---|---|---|
| Fixture release, hardened image, 8 Dec (`test-output/maps/tiles-tests.txt`) | 38 MiB, 25 pids | 1,700 raster tile requests in 13.4 s; 54 MiB afterwards |
| Development release `dev-20261201-liberia` (34 MB, OSM vector tiles), upstream image before D14-5, 3 Dec (`test-output/maps/tiles-dev-measurements.txt`) | 58 MiB | 2,210 vector tile requests (5.5 MB) in 27.2 s, all 200/204. During a repeat burst, CPU held at the 0.5 limit (48–53%), memory 120–165 MiB, at most 43 pids |

The only difference between the two images is the removed package managers and the patched body-parser, so no different runtime behaviour is expected. Re-measuring on the KVM 4 is P14-F6.

Browser bundle (`make npm-build`):

| Chunk | Size | gzip |
|---|---|---|
| MapLibre | 1,062 kB | 286 kB |
| Its worker | 510 kB | — |
| MapLibre CSS | 83 kB | 11 kB |
| Application | 13.8 kB | 5.7 kB |

MapLibre and its worker load on map pages only (checked in Playwright).

## Reviews

- **Code-reviewer:** nothing blocking; 4 should-fix and 3 nits.
- **Security-engineer:** nothing blocks merge; 1 medium and 5 low.
- **Chief-architect:** approve with conditions C1–C5.

Every finding is resolved or recorded with a follow-up in `REVIEW_RESOLUTION.md`, and each code fix has a regression test.

## External gates honoured

- **EV-12 (map dataset and asset licences):**
  - No public map route; `ev12_closed` is a literal `false`.
  - A production base-map release cannot be registered, so production shows "Map unavailable" with the list view and typed coordinates (Q-135).
  - The development release is labelled development-only.
  - Licences are recorded "as stated", and the open checks are listed in `docs/licences/maps.md`.
- **EV-13 (boundary data):** no boundary check and no boundary claims. The flag is a literal `false`, and the screens say so.

## ADRs written

- ADR 0019 (implementation recommendation; Proposed until the merge).

## Deviations, open issues, questions for AfroLandTech

- **Open questions, each with a safe default applied:**
  - Q-135: production base map before EV-12.
  - Q-136: plausibility box.
  - Q-137: 90-day verification window.
  - Q-138: map response limits.
  - Q-139: Ministry-level points or summaries.
  - Q-140: rejecting a never-verified location.
- **D14-5:** the AC2 pin assertion now checks the Dockerfile's FROM line. This acceptance-test change was decided by AfroLandTech on 3 December 2026.
- **Manual check (§13) open:** capture on a real phone, verification by a second user, and a check with the tile server stopped (`MANUAL_CHECK.md`).
- **Follow-ups P14-F1–P14-F9** (decisions file): offline queue, public map, KVM 4 deployment, boundary data, governance summaries, KVM 4 measurements, cache bumps from tenant and registry events, onboarding photo metadata, CSP.

## Next prompt readiness

Yes. Nothing blocks the following prompts. The open items are tied to later prompts, to EV-12 or EV-13, or to the manual check above.
