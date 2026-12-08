# Prompt 14 — independent reviews and their resolution

Governance rule 9: the School Network Map touches authorization, governance privacy, a public-facing proxy, documents (photos) and infrastructure. Three independent reviews ran on 3 December 2026 against commit 5e17298 plus the working tree: code-reviewer, security-engineer and chief-architect. None found a blocking defect in the code. Every finding is listed below with its resolution. Regression tests: `tests/Feature/Mapping/ReviewFindingsTest.php`, unless another test is named.

Two reviewers also tried to run tests. Their runs shared the `sms20-test` stack with a run of mine and broke each other (`Table 'sessions' already exists`, `Server shutdown in progress`). Those results are void. All suites were rerun afterwards on a quiet stack (`REPORT.md`).

## Chief architect — approve with conditions

| # | Finding | Resolution |
|---|---|---|
| C1 | Evidence package missing; MAP rows cite a checklist that does not exist; measurements not stored; §13 manual check not recorded | Evidence written in this folder (`ACCEPTANCE_CHECKLIST.md`, `REPORT.md`, `MANUAL_CHECK.md`, `test-output/`). The §13 manual check on a real phone is **open** and is recorded as such in `MANUAL_CHECK.md` |
| C2 | The EV-13 boundary check could be switched on by an environment variable (`ALT_MAP_BOUNDARY_AUTHORITATIVE`) | Fixed: `alt.mapping.boundary.authoritative` is a literal `false`, like EV-12; test "EV-13: the boundary check is a literal false" |
| C3 | Rejecting a never-verified location clears the coordinates: an interpretation of Table 13, not labelled | Labelled [IMPL-REC] in ADR 0019 §3 and raised as Q-140 (safe default: clear) |
| C4 | The D-60 framework change and the new tenant check in `isMaker` need independent review | Both reviewed by code-reviewer and security-engineer (below; both "verified sound"); the isolation "twin" test covers the tenant check |
| C5 | ADR status "Proposed" | Kept "Proposed" until the PR is merged; then Accepted (implementation recommendation) |

## Code reviewer — nothing blocking

| # | Finding | Resolution |
|---|---|---|
| CR1 | Ministry users get every verified school point; §8.8.1 says "national summaries and the school information their role permits" | Recorded as [IMPL-REC] in ADR 0019 §4 and raised as Q-139 (default: minimal verified points, as for other levels). The full §8.8.1 sentence was read from the v1.4 document: it also allows "the school information their role permits" |
| CR2 | After withdrawal or expiry of a school's only capture, the profile says "pending" with nothing waiting; the `verification=pending` filter lists it | Fixed: the map reports such a school as `none` ("No location"); the profile column keeps its Prompt 12 meaning (NOT NULL, default pending). Filter option "No location" added. Test "withdrawing or expiring the only capture …" |
| CR3 | Release activation not atomic: DB committed before the link switch; unlink + symlink in two steps | Fixed: temporary link + `rename()` (atomic), done as the last step inside the registry transaction; on a failed commit the previous link is put back. Tests "activation switches … in one step" and "if the link cannot be switched, the registry is not changed". The runbook already requires recreating the container after activation (§6 step 4) |
| CR4 | `verify()` did not re-check, under the lock, that the capture is still pending | Fixed: `lockPending()` locks and re-checks before every verify, reject, withdraw and expiry. Test "a decision on a stale copy … is refused under the lock" |
| Nit | `Host $http_host` with `public` caching | Fixed with M1 below |
| Nit | E2E seeder depends on the Playwright project list | Accepted: deliberate (the seeder creates one user set per project) |
| Nit | `VerificationsPage` computes "is maker" inline | Accepted: display only; the server check is `SchoolLocations::isMaker` |

## Security engineer — nothing blocks merge

| # | Severity | Finding | Resolution |
|---|---|---|---|
| M1 | Medium | Tile URLs built from the client's Host / X-Forwarded-Host, responses `public` | Fixed: `X-Forwarded-Host` dropped, `Cache-Control: private`, production requires an absolute `ALT_MAP_PUBLIC_URL` (runbook §2). Test "the tile proxy denies by default, drops a forged X-Forwarded-Host …"; the map still loads in Playwright |
| L1 | Low | `add_header` in the location drops `X-Frame-Options` and `Referrer-Policy`; front page and HTML viewers exposed | Fixed: headers repeated; deny-by-default location (only health, `.json`, `.pbf`, raster tiles); `frontPage: false` in the release configuration and the fixture |
| L2 | Low | Release verification follows links; linked directories hide unlisted files | Fixed: any link in a release is refused; manifest paths with empty, `.`, `..` or backslash segments are refused. Tests for each case |
| L3 | Low | Cache bumped inside the transaction; only location changes bump it | Fixed: bump after commit (test "the map cache version moves only after … commits"). Tenant status, district and name changes reach the map within the 60 s lifetime: follow-up P14-F7 |
| L4 | Low | No way for a verifier to see the correction photo; photo metadata kept | Fixed: `GET /platform/map/locations/{id}/photo` (`location.verify` + feature, audited read, `no-store`, sandbox CSP); EXIF/XMP removed on upload (`PhotoSanitizer`: JPEG/PNG re-encoded, WebP chunks stripped). Tests for both, permission matrix and an isolation test. Onboarding photos: P14-F8 |
| L5 | Low | No CSP yet | Recorded for the CSP work: P14-F9 (worker-src 'self', tiles origin; no `blob:` needed) |
| — | Decision | Ministry national scope sees every point | Q-139 (as CR1) |
