# School Network Map and school locations (Prompt 14)

Module `app/Modules/Mapping`. Design and reasons: ADR 0019. Requirements MAP-01 to MAP-05, GEO-04 and GEO-06 (§8.5, §8.8). Session decisions D14-1 to D14-4.

## Where a school's location lives (§8.5, §8.8.2)

- The location **in force** is on the school's central profile: `school_profiles.latitude`, `longitude` and `location_status` (`verified`, `pending`, `rejected` or empty). There is no second location registry, and no school database holds coordinates.
- Every capture or correction is a row in `school_locations`, with:
  - its method (device, pin or typed) and the reported accuracy;
  - the maker and the contributors;
  - the device time, and whether it was captured offline;
  - its warnings and its D-60 verification request.
- `school_location_history` keeps every step. Rows cannot be changed or deleted.

## Capture, verification and correction (Table 13, D-60)

| Step | Who | Result |
|---|---|---|
| Coordinates typed during onboarding | Onboarding preparer | The first capture, Pending, when the school is provisioned |
| Capture or update | `onboarding.manage` (D14-4) | Pending. Nothing changes the verified location in force |
| Correction proposal | School: `location.propose_correction` (School Administrator, Principal templates) | Pending, with a reason and an optional photo |
| Verify | `location.verify`, **never** the maker or anyone who entered the coordinates. A school's photo opens from the queue (audited) | The capture becomes the location in force; the previous one is kept as `superseded` |
| Reject | `location.verify`, with a reason | A verified location stays in force; an unverified one is cleared |
| Withdraw | The maker | Closed; the request is cancelled |
| Expiry | `mapping:expire` (daily 02:30) | Pending for more than 90 days (Q-137): closed, must be captured again |

The checks when a location is saved:

- Decimal degrees, at most 8 decimals, stored with 6. (0, 0) is refused.
- A point outside the country's plausibility box is a warning the maker must confirm (Q-136). The warning says when the coordinates look swapped or are missing a minus sign.
- A device accuracy above 100 m is a warning.
- There is **no boundary check** until AfroLandTech supplies authoritative boundary data (EV-13); the screens say so.

## Who sees what (§8.8.1)

| Who | Permission | Sees |
|---|---|---|
| AfroLandTech staff | platform `map.view` (D14-1) | Every school and onboarding record, with location, school and onboarding status; unverified points are marked (thick ring and text) |
| Principal / DEO / County Education Officer / Ministry | governance `map.view` + an active assignment | Verified schools in the assigned school / district / county / country only: code, name, county, district, category, levels |
| School | — | Its own location and corrections, on its own page |
| Public | — | Nothing: the public map stays disabled until EV-12 is closed (Prompt 33) |

The server applies every restriction. The browser never receives points it may not show.

## Screens

| Path | Screen |
|---|---|
| `/platform/map` | School Network Map: filters, map and list (works without the map) |
| `/platform/map/verifications` | Locations waiting for verification; makers follow and withdraw their own |
| `/platform/map/releases` | Base-map releases and the EV-12 status |
| `/platform/map/locations/{id}/photo` | The photo attached to a school's correction (`location.verify`; metadata removed on upload) |
| `/platform/console/schools/{code}/location` | One school: location in force, waiting capture, history, capture form |
| `/governance/map` | Governance map within the officer's scope; DEO and County Education Officer dashboards link to it |
| `/school/location` | The school's own location and correction proposals |

## JSON endpoints

| Endpoint | Notes |
|---|---|
| `GET /api/v1/platform/schools/geo` | `map.view`; filters `bbox`, `county`, `district`, `category`, `level`, `q`, `onboarding`, `tenant_status`, `verification` |
| `GET /api/v1/governance/schools/geo` | `map.view` + assignment; filters `bbox`, `county`, `district`, `category`, `level`, `q` |
| `POST /api/v1/platform/schools/{code}/locations` | `onboarding.manage`; `Idempotency-Key` required; body `latitude`, `longitude`, `method`, `accuracy_m`, `captured_at`, `offline`, `confirm_warnings`, `note` |
| `POST /api/v1/school/location-corrections` | `location.propose_correction`; same body plus `reason`; the school is the resolved one |

GeoJSON coordinates are `[longitude, latitude]`. Each response holds at most 500 points; `meta` says when there are more (Q-138).

## Base map

Self-hosted TileServer GL behind Nginx at `/tiles/`, with versioned, checksummed releases (`php artisan maps:release`). Operations are in `docs/runbooks/maps.md`, building a release in `infra/maps/README.md` and licences in `docs/licences/maps.md`.

## Tests

- Feature tests: `tests/Feature/Mapping`.
- Acceptance: `tests/Acceptance/Prompt14` (AC1 is the §8.8.5 list).
- Isolation: `tests/Isolation/MappingIsolationTest.php`.
- Browser: `tests/e2e/map.spec.ts`.
- Tile container: `make maps-test` (`tests/infra/tiles.sh`).
