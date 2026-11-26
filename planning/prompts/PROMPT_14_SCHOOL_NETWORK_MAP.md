# PROMPT 14 — School location verification and self-hosted School Network Map

## 1. Purpose
Implement central school location capture and maker-checker verification. This includes the isolated self-hosted tile service (TileServer GL with OSM MBTiles), MapLibre rendering, and scoped GeoJSON endpoints. The internal platform map comes first; governance and public maps reuse it later (D-07, D-62).

## 2. Architecture sections to review
§8.8 and §8.8.1–§8.8.5 (all), §8.5 (location note), §18.8, §19.2.2 and §19.2.5 (tile container placement and trigger), §14.7 (offline location capture), §26.2 (map licensing, boundary data), §33.6 (map failure test).

## 3. Implementation objectives
- Coordinates live only in the central DB.
- Status runs Pending → Verified/Rejected, and the person who captured a location cannot verify it.
- The tile container has no DB, no secrets, read-only data, a private port and resource limits.
- Map endpoints enforce scope and field minimization.
- If the map is down, onboarding still works.

## 4. Detailed tasks
1. **Location model (central).**
   - `school_locations`: lat, lon (DECIMAL(9,6)), capture method (device, pin, manual), accuracy, captured_by/at, status, verified_by/at, rejection reason, photo (optional).
   - `school_location_history` keeps every previous coordinate.
   - A correction request never overwrites the approved location.
   - The previous verified location stays in force on rejection.
2. **Capture UI (onboarding and later updates).**
   - The browser geolocation button explains that location can be unavailable or inaccurate.
   - A map pin, with drag to adjust.
   - Manual entry with format and range validation.
   - A plausibility check. A point-in-country check only if authoritative Liberia boundary data is held locally (EV-13). Otherwise no boundary claim, and a rough bounding box is never treated as proof.
   - Offline capture is allowed and submitted later as Pending (§14.7). Prompt 30 wires the PWA queue; the API accepts it now.
3. **Verification.** The permission `location.verify` covers verify and reject (reason mandatory). Maker-checker: the capturer can't verify, enforced via the ApprovalRequest framework. Audit everything.
4. **Tile service (`--profile maps`).**
   - Pin the TileServer GL (or equivalent) image version.
   - Mount `storage/maps/<release>/` read-only.
   - No DB network (network `tiles` only), no secrets, `read_only: true`, `cap_drop: ALL`, `no-new-privileges`, and limits of about 0.5 CPU / 512 MB as a starting target to measure.
   - Health check, restart policy and bounded log rotation. Register tile container health and latency with the Prompt 11 monitoring (§18.8, §19.2.4).
   - Exposed only through Nginx at `/tiles/` (locally) or `maps.<domain>` (production, decided in Prompt 43).
5. **Tile releases (D-62).**
   - `infra/maps/README.md` describes preparing MBTiles off-server (for example from a Liberia OSM extract using planetiler or tilemaker, done on a workstation, never on production).
   - Each release records source, date, version, size, checksum, attribution, and update/rollback procedure in central `map_releases`, plus a backup requirement.
   - Self-host the style JSON, fonts (glyphs) and sprites. Licences are verified and recorded in `docs/licences/maps.md`.
   - **Until EV-12 is closed, the public map stays disabled.** The internal map can use a development tile set.
6. **API (Laravel).** `GET /api/v1/{domain}/schools/geo?bbox=&filters=` returns GeoJSON FeatureCollection with [lon, lat]. It is:
   - authenticated and authorized
   - geo-scope filtered (platform: all; governance: assignment scope; public: publication store only, in Prompt 33)
   - publication-rule filtered and field-minimized per role
   - paginated or capped, and server-side cached per scope, bbox and filter (tenant-independent cache keys that include the scope hash)

   The full registry is never sent to the browser.
7. **Map UI.**
   - A MapLibre GL JS component with clustering at low zoom, debounced search and filters (county, district, category, level, onboarding status, tenant status, verification status), a detail panel with role-minimal fields, and navigation to an authorized school profile (§8.8.1).
   - A searchable list or table alternative is always available.
   - "Map unavailable" fallback if tiles fail to load.
   - Visible OSM attribution.
8. **Performance on low-end devices.** Load MapLibre lazily only on map pages, and set a page-weight budget for map pages.

## 5. Required Claude Code agents
laravel-backend-engineer (lead), devops-container-engineer (tile container), security-engineer, livewire-frontend-engineer, code-reviewer.

## 6. Required skills
laravel-module-development, api-development, docker-compose-containers, laravel-security, blade-livewire-tailwind, playwright-browser-testing.

## 7. Required external tools
TileServer GL (pinned), MapLibre GL JS (pinned npm), Nginx, Trivy, an off-server tile build tool (documented only).

## 8. Expected files and deliverables
`app/Modules/Mapping/**`, migrations, the compose `tiles` service finalised, the Nginx tile location, `infra/maps/**`, `docs/licences/maps.md`, MapLibre component, tests, `docs/modules/mapping.md`.

## 9. Database changes
Central: `school_locations`, `school_location_history`, `location_correction_requests`, `map_releases`.

## 10. Security requirements
- Tile container hardening as above (Trivy config scan clean).
- Map responses contain no student, staff, financial, credential or restricted data.
- Scope is enforced on the server, never by hiding markers.
- Maker-checker for verification.

## 11. Tenant isolation requirements
- Coordinates are never stored authoritatively in tenant DBs.
- The tile service can't reach any DB: a test from inside the container fails to connect to mysql.
- A school can only propose corrections for itself.

## 12. Automated tests
- Capture, validate, verify and reject flows.
- Capturer-cannot-verify.
- History preserved.
- GeoJSON order and fields per role.
- Scope tests (DEO sees only their district).
- Pagination or cap.
- Tile-down test: onboarding still works with tiles stopped (§33.6).
- Container: no DB connectivity, read-only file system.
- Attribution visible (Playwright).
- Low-bandwidth map page load test.

## 13. Manual verification
Capture a location on a phone at a real place (or in an emulator). A second user verifies it. Stop the tile container and confirm the list view and manual entry still work.

## 14. Acceptance criteria
- AC1: The §8.8.5 acceptance list passes: device capture, manual pin, validation, approval and history, visibility controls, role restrictions, tenant isolation, tile failure behaviour, low-bandwidth performance, attribution.
- AC2: The tile container is isolated and limited (Trivy clean).
- AC3: Tile releases are versioned and checksummed, prepared off-server.
- AC4: The public map stays disabled until EV-12 is closed.

## 15. Dependencies on previous prompts
10, 12 Passed (may run in parallel with 15).

## 16. Conditions before proceeding
None. EV-12 and EV-13 are tracked.

## 17. Documentation updates
Mapping doc, licences doc, a maps runbook covering deployment, HTTPS/reverse proxy, firewall boundaries, resource limits, monitoring, health checks, data updates, backup and rollback, and incident handling (§8.8.5), CHANGELOG and the register.

## 18. Final report requirements
Protocol section D, plus container resource measurements.
