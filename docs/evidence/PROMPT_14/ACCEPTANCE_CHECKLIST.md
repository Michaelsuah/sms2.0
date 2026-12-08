# Prompt 14 — acceptance checklist

Test outputs: `docs/evidence/PROMPT_14/test-output/` (manifest with commit and SHA-256). Reviews and their resolution: `REVIEW_RESOLUTION.md`. Decisions: `docs/decisions/2026-12-03-prompt-14-decisions.md` (D14-1–D14-5); design: ADR 0019. Manual check (§13): `MANUAL_CHECK.md` (open).

| AC | Criterion | Result | Evidence |
|---|---|---|---|
| AC1 | The §8.8.5 acceptance list passes: device capture, manual pin, validation, approval and history, visibility controls, role restrictions, tenant isolation, tile failure behaviour, low-bandwidth performance, attribution | PASS (automated); manual phone check open | `tests/Acceptance/Prompt14/Ac1SchoolNetworkMapTest.php`, one test per §8.8.5 item (11). Supporting tests: `tests/Feature/Mapping/` (validator, workflow, API, screens, review findings), `tests/Isolation/MappingIsolationTest.php`, and Playwright `tests/e2e/map.spec.ts` (attribution visible on desktop and on a 360 px throttled phone; MapLibre loaded only on map pages; list within the 20 s budget; worker starts; tile failure → "Map unavailable" with the list and typed coordinates working). Browser geolocation on a real device is the open §13 manual check |
| AC2 | The tile container is isolated and limited (Trivy clean) | PASS | `tests/Acceptance/Prompt14/Ac2TileContainerIsolatedTest.php` (8: base image pinned by version and digest (D14-5), non-root user kept and package managers removed, internal network with Nginx only, no secrets/DB/socket, read-only mount and root file system, no capabilities, limits, health check, log rotation, restart, GET/HEAD-only proxy, no remote icons). `make maps-test` (`tests/infra/tiles.sh`, 28 checks on the running container: no name resolution or connection to mysql, redis, app, queue or backup, with a positive control; read-only file systems; limits; front page off; no npm; resource measurements). Trivy: `sms20-tiles:dev` 0 HIGH/CRITICAL (`test-output/security/trivy-image-tiles.txt`), `docker/tiles/Dockerfile` 0 misconfigurations (`trivy-config.txt`). The upstream image alone had 44 HIGH/CRITICAL; D14-5 |
| AC3 | Tile releases are versioned and checksummed, prepared off-server | PASS | `tests/Acceptance/Prompt14/Ac3TileReleasesTest.php` (registration with provenance, size and manifest SHA-256; changed, missing or unlisted files refused; bad versions refused; activation re-checks and keeps the rollback target; dev release never activated in production; console command; the build script refuses to run on the production server). `ReviewFindingsTest`: links and unsafe paths refused, atomic link switch, registry unchanged when the switch fails |
| AC4 | The public map stays disabled until EV-12 is closed | PASS | `tests/Acceptance/Prompt14/Ac4PublicMapDisabledTest.php` (EV-12 a literal `false`; no public route; a visitor gets no point from any endpoint; a production release cannot be registered while EV-12 is open; the internal map says so). Permission matrix: every new route refuses guests and other domains |

## §10 security requirements

| Requirement | Evidence |
|---|---|
| Tile container hardening (Trivy config scan clean) | AC2; Trivy config and image scans |
| No student, staff, financial, credential or restricted data in map responses | `SchoolGeoApiTest` (field allow-lists per domain: `GeoJson::PLATFORM_FIELDS`, `GOVERNANCE_FIELDS`); AC1 "public visibility controls" |
| Scope enforced on the server, never by hiding markers | `SchoolGeoApiTest` (DEO, County Education Officer, Ministry, Principal scopes; no assignment → nothing); `tests/Arch/GovernanceGeoScopeTest.php` (every public GeoScopedRepository query applies the scope, P07-F5) |
| Maker-checker for verification | `LocationWorkflowTest` (maker, editors and provisioner refused, audited and alerted); `MapScreensTest`; `ReviewFindingsTest` (decisions re-checked under the lock) |

## §11 tenant isolation requirements

| Requirement | Evidence |
|---|---|
| Coordinates never stored authoritatively in tenant DBs | `MappingIsolationTest` (no mapping table or coordinate column in a school database) |
| The tile service cannot reach any DB | `tests/infra/tiles.sh` (mysql, redis, app, queue and backup unreachable from inside the container; positive control) |
| A school can only propose corrections for itself | `MappingIsolationTest` (resolved school only; body fields ignored; twin user id in another school cannot withdraw; school users reach no correction photo and no map query; cache never shared across scopes) |

## §12 automated tests

| Test | Where |
|---|---|
| Capture, validate, verify and reject flows | `LocationValidatorTest`, `LocationWorkflowTest`, `LocationApiTest`, AC1 |
| Capturer cannot verify | `LocationWorkflowTest`, `MapScreensTest` |
| History preserved | `LocationWorkflowTest` (append-only triggers), AC1 |
| GeoJSON order and fields per role | `SchoolGeoApiTest` |
| Scope tests (DEO sees only their district) | `SchoolGeoApiTest`, AC1 |
| Pagination or cap | `SchoolGeoApiTest` (500 cap with `meta`), `MapScreensTest` (paginated list) |
| Tile-down test (§33.6) | `tests/e2e/map.spec.ts`; AC1 "tile-service failure" |
| Container: no DB connectivity, read-only file system | `tests/infra/tiles.sh` |
| Attribution visible (Playwright) | `tests/e2e/map.spec.ts` |
| Low-bandwidth map page load | `tests/e2e/map.spec.ts` on the throttled mobile project (list within 20 s; MapLibre only on map pages) |

## Requirements

| ID | Status | Notes |
|---|---|---|
| MAP-01 | Done | Photo viewer and metadata removal added after review |
| MAP-02 | Partial | Prompt 14 part done. KVM 4 deployment and hostname: Prompt 43 (P14-F3); production release blocked until EV-12 (Q-135) |
| MAP-03 | Partial | Internal and governance maps done. Public map of approved points: Prompt 33 after EV-12 |
| MAP-04 | Done | |
| MAP-05 | Partial | Attribution, licence record and runbook done. Licence verification is EV-12 (AfroLandTech); capacity review Prompt 46 |
| GEO-04 | Done (extended) | Onboarding coordinates with method and accuracy become the first capture |
| GEO-06 | Done (used) | Plausibility box chosen by the county's country |

The Partial rows are Partial only because of later prompts or external validation (EV-12), as the catalogue assigns them (14/43, 14/33, 14/33/46).
