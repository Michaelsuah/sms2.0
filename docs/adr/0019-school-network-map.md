# ADR 0019 — School Network Map: location registry and verification, authorized GeoJSON, self-hosted tiles

- Status: Proposed (Prompt 14).
- **Type:** implementation recommendation. It changes no confirmed decision (D-01…D-71). Every choice the document does not fix is marked **[IMPL-REC]**.
- **Date:** 3 December 2026 (Prompt 14). Session decisions D14-1–D14-4: `docs/decisions/2026-12-03-prompt-14-decisions.md`.
- Requirements: MAP-01 to MAP-05, GEO-04, GEO-06. Sections §8.5 (Version 1.3 location update), §8.8.1–§8.8.5, §14.7, §18.8, §19.2.2, §19.2.4, §26.2 (EV-12, EV-13), §33.6; decisions D-39, D-60, D-62.

## 1. Context

§8.8 asks for an internal School Network Map. Platform users see every school. Governance users see only their assigned geography. Schools propose corrections of their own location, and nothing is public until the dataset and asset licences are verified (EV-12). Coordinates are central onboarding data (§8.5). A capture is Pending until a different person verifies it (Table 13, D-60). The base map is self-hosted: OpenStreetMap vector tiles in MBTiles, TileServer GL in a restricted container, MapLibre GL JS in the browser (§8.8.3). Tiles are prepared off-server and released as versioned, checksummed files (D-62). The map must never be a single point of failure (§8.8.4).

## 2. Modules and data placement (central database only)

| Where | What |
|---|---|
| `app/Modules/Mapping` | Location capture, validation and verification (`Actions`), GeoJSON queries (`Geo`, `Governance`), JSON endpoints (`Http`), screens (`Livewire`), release registry (`Releases`), console commands |
| `school_profiles.latitude/longitude/location_status` (existing) | The location **in force**: the single school-location registry (§8.8.2 "no second registry") |
| `school_locations` | Every capture or correction with its method, accuracy, maker, contributors, device time, offline flag, checks, status and D-60 request |
| `school_location_history` | Append-only (UPDATE/DELETE triggers): previous and new coordinates, status, actor, reason, time (§8.8.2) |
| `location_correction_requests` | A school's own proposal: tenant, reason, optional photo (platform file, restricted to `location.verify`; EXIF/XMP removed on upload; verifiers open it at `/platform/map/locations/{id}/photo`, audited) |
| `map_releases` | Base-map releases: version, environment, provenance, size, manifest SHA-256, files, attribution, licence notes, backup requirement, status, rollback target (D-62) |
| `onboarding_records.location_method/location_accuracy_m` | How the onboarding coordinates were taken |

No table is added to a school database (§8.5 "never authoritative in a school database"); `tests/Isolation/MappingIsolationTest.php` checks it.

## 3. Capture and verification (§8.8.2, Table 13, D-60)

- **Capture:** device location (with the reported accuracy), a pin on the map, or typed coordinates. Onboarding coordinates become the first capture when the school is provisioned (inside the provisioning transaction, idempotent). The maker is the record's creator, and every editor and the provisioner are **contributors**: none of them may verify. Later captures are made by `onboarding.manage` holders (D14-4). Schools propose corrections (`location.propose_correction`) for the resolved school only.
- **Validation** [IMPL-REC numbers, Q-136, Q-138]:
  - decimal degrees with at most 8 decimals, stored as DECIMAL(9,6);
  - latitude within ±90 and longitude within ±180;
  - (0, 0) is refused;
  - a per-country plausibility box gives a **warning only** (with hints for swapped coordinates and missing signs) that the maker must confirm;
  - a device accuracy above 100 m gives a warning.

  A point-in-country check runs **only** with authoritative boundary data held locally (`alt.mapping.boundary`, EV-13). Its `authoritative` flag is a literal `false`, like EV-12: only a reviewed code change after the EV-13 closure turns it on. Until then no boundary claim is made and the screens say so.
- **One pending capture per school.** A capture never changes the verified location in force. While nothing is verified, the newest capture is shown as unverified.
- **Verification** uses the D-60 framework:
  - `ApprovalOperation::LocationVerification`, approver permission `location.verify`.
  - Two framework changes, both backwards-compatible: `ApprovalOperation::requesterDomains()` lets a school identity open a location request (the approver is always platform), and `ApprovalService::open(..., ttlHours:)` gives the owning module its own waiting time (90 days, [IMPL-REC] Q-137). Without the argument the framework default (72 h) is unchanged; the Prompt 07 AC5 test still proves it.
  - Self-verification by the maker or a contributor is refused before the transaction, audited (`mapping.location.self_verification_refused`) and raised as `security.self_approval_attempt`.
  - Verify = approve + consume in one central transaction: the older verified capture becomes `superseded`, the profile takes the new coordinates, history and audit rows are written, and the map cache version goes up.
  - Reject needs a reason; it keeps a verified location, or clears an unverified one [IMPL-REC, Q-140]. Withdrawal or expiry of a school's only, unverified capture also leaves no coordinates; the map shows such a school as "No location" (status `none` in the map responses; the profile column keeps its Prompt 12 meaning).
  - Every decision re-reads the capture under a row lock and refuses it unless it is still pending.
  - The maker may withdraw.
  - `mapping:expire` (daily 02:30) closes captures whose request expired.
- Verification is never offline and has no API (§14.7 Table 81).

## 4. Authorization (§8.8.1, §16)

`MapAuthority` checks, inside every action and endpoint:

- the domain;
- the permission;
- an unsuspended account;
- the state of the feature `platform.mapping` (released as **pilot** by this prompt, D9-1);
- for school users, that the user belongs to the resolved school.

| Domain | Permission | May |
|---|---|---|
| Platform | `map.view` (new, D14-1, catalog v5) | Internal map and list of every school and onboarding record, with verification, school and onboarding status |
| Platform | `onboarding.manage` | Capture or update a location (D14-4) |
| Platform | `location.verify` | Verify or reject (never their own) |
| Governance | `map.view` | Verified schools in the assigned scope only, with code, name, county, district, category, levels |
| School | `location.propose_correction` | Propose and withdraw a correction of the school's own location |

Governance scope comes from `GeoScope` and `GeoScopedRepository::scoped()` on the same date as the districts (D-39). A Principal sees the school, a DEO the district, a County Education Officer the county and the Ministry the country. Officers without an active assignment see nothing. §8.8.1 gives Ministry-level users "the authorized national summaries and the school information their role permits": Prompt 14 shows them the same minimal verified-school fields as the other levels [IMPL-REC, Q-139]; national summaries come with the governance dashboards (P14-F5).

## 5. GeoJSON endpoints (§8.8.4)

`GET /api/v1/platform/schools/geo` and `GET /api/v1/governance/schools/geo` (session, same origin, throttle 120/min):

- Filters: bbox, county, district, category, level and search, plus onboarding, school and verification status (platform only). Invalid values are a 422 Problem response, never a silent full result.
- Fields are allow-listed per domain (`GeoJson::PLATFORM_FIELDS`, `GOVERNANCE_FIELDS`) and coordinates are `[longitude, latitude]`.
- At most 500 points per response [IMPL-REC, Q-138]; `meta` gives total, returned, capped and cap. The list view is paginated on the server and shows everything.
- Cache [IMPL-REC]: 60 s per domain, scope hash, bbox and filters, behind a version key that every capture, verification, rejection, withdrawal and expiry increments after its transaction commits (other profile and tenant changes: within 60 s, P14-F7). One scope never receives another scope's entry (isolation test). `Cache-Control: private, no-store`.
- Writes: `POST /api/v1/platform/schools/{code}/locations` and `POST /api/v1/school/location-corrections` require an `Idempotency-Key`, so a queued offline submission replayed after a lost response never creates a second capture (§14.7). The device time is kept unless it is in the future.

## 6. Tiles (§8.8.3, D-62, MAP-05)

- **Tile server:** our image `sms20-tiles` (`docker/tiles/Dockerfile`, D14-5), built FROM `maptiler/tileserver-gl-light:v5.7.0` pinned by digest, with Ubuntu packages upgraded, body-parser patched and the unused npm, corepack, tar and node-gyp removed, so it passes the Trivy gate (0 HIGH/CRITICAL; the upstream image had 44). In Compose profile `maps`:
  - non-root (999), read-only root file system, `/tmp` tmpfs, `no-new-privileges`, all capabilities dropped;
  - limits of 0.5 CPU, 512 MB and 128 processes (the §8.8.3 starting test target, measured in `docs/evidence/PROMPT_14`);
  - health check, log rotation 10 MB × 3, restart unless stopped;
  - only the internal network `tiles` (members: the tile server and Nginx), so it has no database or application network, no secrets and no Docker socket;
  - only `storage/maps/active`, mounted read-only.
- **Nginx** `location /tiles/`:
  - deny by default: only the health check, `.json`, `.pbf` and raster tiles are proxied (no front page or HTML viewers; `frontPage: false` as well);
  - GET and HEAD only;
  - a client `X-Forwarded-Host` is dropped and responses are `private`, so a forged Host never reaches a shared cache; production sets an absolute `ALT_MAP_PUBLIC_URL`;
  - the upstream is resolved at request time, so Nginx and the application keep working when the tile server is stopped;
  - `Host $http_host` with a relative `--public_url /tiles/`, so the style and TileJSON URLs follow the address the page used;
  - one-hour browser cache and `nosniff`.

  Production uses a dedicated hostname when DNS and TLS allow it (Prompt 43).
- **Releases:**
  - `storage/maps/<version>/` with `RELEASE.json`, which lists every file with its SHA-256 and size, plus the source, date, tool, attribution, licence notes and backup requirement.
  - `maps:release <version>` registers a release only when every checksum and size matches, no unlisted file is present, and the release holds no links and no unsafe paths. `--activate` checks again, retires the previous release (the rollback target) and switches `storage/maps/active` atomically (temporary link + rename) as the last step of the registry transaction; a failed commit puts the previous link back.
  - A development release is never activated in production.
  - A **production** release cannot be registered while EV-12 is open (§8.8.3 "confirmed ... before adoption"; Q-135).
  - Tiles are built off-server: `infra/maps/build-dev-release.sh` refuses to run where the KVM 4 provisioning left `/etc/alt-backup` or `ALT_PRODUCTION_HOST` is set.
- **Development release** (D14-2): Geofabrik Liberia extract (MD5 checked), tilemaker pinned by digest (OpenMapTiles schema), our own style without sprites, Noto Sans glyphs (OFL), never public.
- **Test fixture:** synthetic raster tiles generated by `infra/maps/make-fixture-release.py`, with no network access and no real data.

## 7. Browser (§8.8.4, §30.5)

- MapLibre GL JS 6.11.2 (pinned, BSD-3) is imported dynamically by the map components only. Its tile worker is bundled by Vite as a separate ES module chunk (`?worker&url`, `worker.format: 'es'`) and passed to `setWorkerUrl`. Pages without a map never download either (Playwright checks it).
- The map is ready once the style has loaded; tiles stream in. "Map unavailable" is shown if WebGL is missing, if the style does not load within 15 s, or if the base map source later fails with a network error or a 5xx. The list view, filters and typed coordinates always remain.
- Clustering; points are fetched for the visible area only, debounced (400 ms), and earlier requests are aborted.
- Status is never shown by colour alone: a thick ring and a text label mark unverified points.
- Attribution: the TileJSON carries "© OpenStreetMap contributors", and the attribution control is never compact.
- Clearing the filters is a plain link to the page without filters. It is a view, not a Livewire action.

## 8. Public map (EV-12)

There is no public map route. `alt.mapping.public.ev12_closed` is a literal `false` (no environment variable turns it on), and AC4 tests check it. The public school directory and map belong to Prompt 33, after AfroLandTech records EV-12 as closed.

## 9. Consequences

- Until EV-12 is closed, production has no base map: the map shows "Map unavailable", and the list view and typed coordinates work (Q-135 asks whether an internal-only production release may be adopted earlier).
- Until EV-13 is closed, there is no boundary validation; human verification and the plausibility warning apply.
- The MapLibre chunk (1.06 MB; 0.28 MB gzip) and its worker (0.51 MB; 0.14 MB gzip) load only on map pages; the application bundle stays at about 6 KB gzip. Measured timings are in `docs/evidence/PROMPT_14`.
- Monitoring: the `blackbox-tiles` probe goes through Nginx to `/tiles/health`. On KVM 4 it is enabled with `MAP_TILES_ENABLED=1` once a production release is active.
