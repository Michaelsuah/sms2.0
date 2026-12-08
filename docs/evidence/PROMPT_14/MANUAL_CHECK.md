# Prompt 14 §13 — manual verification (to be done by a person)

Status: **open**. §13 asks for a capture on a phone at a real place (or in an emulator), verification by a second user, and a check with the tile container stopped. The automated equivalents passed:

- Capture, verification by another person, and the maker refusal: `tests/Feature/Mapping/LocationWorkflowTest.php`, `MapScreensTest.php`, `tests/Acceptance/Prompt14/Ac1SchoolNetworkMapTest.php`.
- Device capture is tested on the server side only (method `device` with the reported accuracy, `LocationValidatorTest`, `LocationApiTest`). **No automated test drives the browser's geolocation**: that is what part A below checks by hand.
- Tiles failing: Playwright aborts every `/tiles/` request; the map says "Map unavailable", the list and typed coordinates keep working (`tests/e2e/map.spec.ts`).

Use a local development stack only, never production. No production base map exists while EV-12 is open.

## A. Capture on a phone, verify with a second user

1. `make up`; build or copy the development release and activate it (`docs/runbooks/maps.md` §6), then start the tile container with `docker compose -f compose.yaml -f compose.dev.yaml --profile maps up -d tiles`.
2. Create two platform users: A with `onboarding.manage` and `map.view`; B with `location.verify` and `map.view` (`php artisan identity:create-user platform …`, then assign roles in the console).
3. On a phone on the same network (or Chrome device emulation with a set location), sign in as A. Open Platform console → a school → Location. Choose "Use this device's location", allow it, and check that the accuracy is shown in words. Save.
4. Check that the capture is "Not verified yet" and that A sees "someone else must verify it" in Map → Verifications.
5. Sign in as B. Verify it with a reason. Check that the school is "Verified" on the map and in the list, and that the history shows both steps.

## B. Tile container stopped

1. `docker compose -f compose.yaml -f compose.dev.yaml stop tiles`.
2. Reload the platform map: "Map unavailable" is shown, and the list view and filters work.
3. Open the school location page: typed coordinates can still be saved.
4. Start the container again; the map returns after a reload.

Record the date, the person and the result here.

| Date | Person | Device | Result | Notes |
|---|---|---|---|---|
| | | | | |
