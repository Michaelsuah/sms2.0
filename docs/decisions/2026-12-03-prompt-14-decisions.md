# Prompt 14 — decisions, implementation notes, questions and follow-ups (3 December 2026)

Written by Claude Code during Prompt 14 (school location verification and the self-hosted School Network Map).
Implementation recommendations are in ADR 0019. Nothing here changes a confirmed decision (D-01…D-71).

## Decisions answered by AfroLandTech in the session (3 December 2026)

| ID | Question | Answer | What it means |
|---|---|---|---|
| D14-1 | How do platform staff get access to the internal School Network Map? The platform catalog had no map permission (`map.view` was governance only) | **New platform `map.view`** (recommended) | Platform permission `map.view` (feature `platform.mapping`), granted individually like other platform permissions (§16.1). `location.verify` remains a separate grant |
| D14-2 | Base-map tiles while EV-12 is open | **Real development build plus a test fixture** (recommended) | The Geofabrik Liberia OSM extract (ODbL) is built into vector MBTiles with tilemaker on a workstation, labelled development-only. Automated tests use a small generated fixture tile set, so CI needs no network. EV-12 stays open and the public map stays disabled |
| D14-3 | How far governance maps go in Prompt 14 | **API plus map page now** (recommended) | The scoped governance GeoJSON endpoint and a governance map page reuse the platform component. The `deo.map` and `ceo.map` placeholders are replaced. Governance dashboards remain Prompt 34 |
| D14-4 | Who captures or updates a location on the platform side outside the onboarding form | **`onboarding.manage`** (recommended) | Capture is Pending. Verification needs a DIFFERENT holder of `location.verify` (D-60 `LocationVerification`) |
| D14-5 | AC2 requires a clean Trivy scan of the tile container, but the newest upstream image (tileserver-gl-light v5.7.0) has 44 HIGH/CRITICAL findings (npm's tar and undici, a build-time tar, body-parser 2.3.0, apt) | **Hardened own image** (recommended) | `docker/tiles/Dockerfile` builds `sms20-tiles:dev` FROM the upstream image pinned by version and digest: Ubuntu packages upgraded, body-parser 2.4.0 (qs 6.16.1), npm, corepack, tar and node-gyp removed; same entrypoint and non-root user. The image is part of the Trivy gate (`make scan`). The AC2 test "pinned by version and digest" now checks the Dockerfile's FROM line with the same pattern, and that Compose builds that Dockerfile (acceptance test changed with this decision) |

## Implementation notes (recorded during the work; details in ADR 0019)

| ID | Note |
|---|---|
| N14-1 | D-60 framework, backwards-compatible: `ApprovalOperation::requesterDomains()` (a school may open a location request; the approver is always platform) and an optional `ttlHours` on `ApprovalService::open()`. The framework default (72 h) is unchanged and the Prompt 07 AC5 test is unchanged |
| N14-2 | Onboarding coordinates become the first capture inside the provisioning transaction (idempotent). Everyone who entered or provisioned them is a contributor and may not verify |
| N14-3 | A production map release is refused while EV-12 is open (§8.8.3 "confirmed ... before adoption"). Production shows "Map unavailable" with the list view and typed coordinates until then; Q-135 asks whether an internal-only release may be adopted earlier |
| N14-4 | The tile container image is pinned by tag AND digest, like the other infrastructure images. tilemaker has no version tags and is pinned by digest only |
| N14-5 | MapLibre 6 loads its tile worker from a separate file. Vite bundles it as an ES-module chunk and the code calls `setWorkerUrl`; Playwright fails if the worker does not start. Found by the throttled mobile browser test |
| N14-6 | Prompt 08 AC1's list of released modules gains `platform.mapping` (D9-1: the prompt that builds a module moves it to pilot), as Prompts 09–13 did |
| N14-7 | A school user is the maker of a correction only in the school that submitted it (ids are unique per school database, not across schools); found while writing the isolation test, covered by it |
| N14-8 | Pre-existing: ShellCheck (newer `stable` image) reported SC2034 in `infra/backup/lib/downloads.sh` (a variable read by `lib/dump.sh`). A scoped directive was added; no behaviour change |
| N14-9 | Independent review (code-reviewer, security-engineer, chief-architect) fixes, each with a regression test in `tests/Feature/Mapping/ReviewFindingsTest.php`: the EV-13 boundary flag is a literal `false` like EV-12; verify/reject/withdraw/expiry re-check under the row lock that the capture still waits; a school left with no coordinates shows as "No location", not as waiting; the map cache version moves only after commit; releases refuse links and unsafe paths, and activation switches `storage/maps/active` atomically inside the transaction; the tile proxy denies by default (no front page or viewers), drops `X-Forwarded-Host`, caches privately and keeps the security headers; correction photos lose their EXIF/XMP and verifiers can open them (audited) |

## Open questions raised

Q-135 (production base map before EV-12), Q-136 (plausibility box), Q-137 (90-day verification window), Q-138 (map response limits), Q-139 (Ministry-level points or summaries), Q-140 (rejecting a never-verified location): `docs/decisions/open-questions.md`. Each has a safe default that is applied now.

## Follow-ups

| ID | Follow-up | Owner prompt |
|---|---|---|
| P14-F1 | Offline queue in the PWA for location captures (the idempotent endpoints exist; §14.7) | 30 |
| P14-F2 | Public school directory and public map, only after EV-12 is closed and with approved fields only | 33 |
| P14-F3 | Production tile hostname (maps.<domain>), TLS and the KVM 4 release copy procedure; `MAP_TILES_ENABLED=1` once a production release is active | 43 |
| P14-F4 | Boundary validation with authoritative boundary data when EV-13 is closed (`alt.mapping.boundary`) | after EV-13 |
| P14-F5 | Governance dashboards with map summaries and counts (the widgets now open the map) | 34 |
| P14-F6 | Measure the map limits (cap, cache, tile container ceiling) on the KVM 4 under real use and revisit Q-138 | 43 |
| P14-F7 | Bump the map cache version from tenant status changes (suspension, deletion), D-39 district reassignments and school renames; today they reach the map within the 60 s cache lifetime (security review L3) | 34 |
| P14-F8 | Remove photo metadata (EXIF/XMP) from onboarding photos too, with the Prompt 14 `PhotoSanitizer` (security review L4) | 34 |
| P14-F9 | When the Content-Security-Policy is introduced: `worker-src 'self'`, `connect-src` and `img-src` for the tiles origin, styles needed by MapLibre; no `blob:` is needed (security review L5) | 42 |

