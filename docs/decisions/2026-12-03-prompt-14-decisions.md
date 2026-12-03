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
