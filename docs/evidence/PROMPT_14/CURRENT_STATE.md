# Prompt 14 — current state at start (3 December 2026)

- Branch `prompt/14-school-network-map` was created from the tip of `prompt/13-tenant-lifecycle` (a04cd70), not from `origin/main` (29582dd, PR #15). The four Prompt 13 answer commits (Q-128–Q-134) were pushed after PR #15 merged. They reach `main` through the follow-up **PR #16**. This branch is rebased onto `main` once that PR merges (decision in session).
- The unrelated local work found in the tree (`demo:accounts` command, its test, the `run-demo` skill) was moved to its own branch, **PR #17** (`chore/local-demo-accounts`). The stray whitespace edit to the Prompt 12 prompt file was dropped.
- Dependencies: Prompts 10 and 12 are "Passed with recorded deferrals". There are no conditions before proceeding (EV-12 and EV-13 are tracked). The architecture document's SHA-256 matches CLAUDE.md. These sections were re-read from it: §8.5 (Table 9, the Version 1.3 location update), §8.8–§8.8.5, §14.7 (Table 81), §18.8, §19.2.2–§19.2.5, §26.2 (rows 12–13) and §33.6.
- **Already in place, reused rather than rewritten:**
  - Onboarding (Prompt 12): `onboarding_records.latitude/longitude` (DECIMAL(9,6), range-validated) and `school_profiles.latitude/longitude/location_status` ('pending', "verification in Prompt 14"). Provisioning copies the onboarding coordinates into the profile as Pending.
  - Permissions: platform `location.verify` (feature `platform.mapping`; no template grants it), governance `map.view` (Ministry, county and district templates), school `location.propose_correction` (School Administrator and Principal templates).
  - The D-60 framework with `ApprovalOperation::LocationVerification` (approver permission `location.verify`, owning prompt 14). Not yet wired.
  - Feature catalog: `platform.mapping` (requires `platform.tenancy`) and `public.directory` (requires `platform.mapping`, Prompt 33).
  - `ScopedSchools` / `GeoScopedRepository` / `CurrentDistrict::asOf()`: governance scope from assignments on a date (D-39, P10-F4).
  - Dashboard placeholders `deo.map` and `ceo.map` (owning prompt 14).
  - Compose `tiles` service (`maptiler/tileserver-gl-light:v5.7.0`, profile `maps`, `read_only`, `cap_drop: ALL`, `no-new-privileges`, 0.5 CPU / 512 MB, network `tiles` internal, `./storage/maps:/data:ro`). It has no health check, log rotation, or Nginx attachment to `tiles` yet.
  - `docker/nginx/locations/tiles.conf.disabled` (request-time resolution, so Nginx starts while tiles is stopped).
  - Monitoring (Prompt 11): Prometheus and blackbox exist, but there is no tile target.
- **Missing:** `school_locations`, `school_location_history`, `location_correction_requests`, `map_releases`; capture, verification and correction flows; a platform permission to view the internal map; `/api/v1` (no API routes exist yet); MapLibre (not in `package.json`); tile releases, style, glyphs and sprites; `infra/maps/`; `docs/licences/maps.md`; `docs/modules/mapping.md`; the maps runbook.
- **Follow-ups assigned to Prompt 14:** P07-F3 (D-60 location verification wiring), P07-F5 (governance geo-scope arch test extended to the new repository; the rest in 34), P10-F4 (map uses `CurrentDistrict::asOf()`).
