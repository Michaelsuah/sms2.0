# Security review: fix/device-details-sign-in (inline device script)

Reviewer: security-engineer (independent). Scope: uncommitted diff on `fix/device-details-sign-in`. Requirements: AUT-04, §14.6.1, §14.6.3, §18.

**Verdict: Pass with non-blocking findings.**

## Checks
- **Server-side enforcement is unchanged.** `DeviceInfo::from` (app/Modules/Identity/Devices/DeviceInfo.php:31) still rejects anything that is not a UUID v4, and `Authenticator.php:47` still refuses the sign-in. Only the client changed. The ID is client-asserted and was never a credential.
- **No secrets in browser storage.** The only key written is `alt.installation_id`, a random UUID. Device data is minimal: mode and app version only, no IMEI, phone number or location.
- **No injection surface.** device-script.blade.php interpolates no server values. The app version comes from the existing `<meta>` (layouts line 11/12), escaped by `{{ }}` and read through `.content`.
- **Reset still works.** `Login.php:72` dispatches `alt-device-reset`, and the inline listener at device-script.blade.php:60 now catches it. Because it is no longer in the bundle, it keeps working when the bundle fails to load.
- **CORS (vite.config.js:18).** The pattern is anchored with `^…$`, so `localhost.evil.com` and https origins do not match. It applies to the dev server only and adds no production exposure.

## Findings
1. **LOW (robustness): private mode can create a new ID on every call.** device-script.blade.php:35 and 39: if `localStorage` exists but `setItem` throws (quota 0), `getItem` returns null and `pageId` is ignored. The init and submit calls then produce different IDs. This is not a security issue. Fix: `id = (store && store.getItem(KEY)) || pageId`.
2. **INFO (future CSP): the inline script will need a nonce.** No CSP is in force today: docker/nginx/default.conf:13-15 sets none, and the only CSP is on downloads. A future nonce-based CSP must add `nonce="{{ Vite::cspNonce() }}"` to this script, as it would for `@livewireScripts`. Alpine's inline `x-data` expressions also need `unsafe-eval` or the Alpine CSP build. Record this in the CSP ADR when CSP is introduced.
3. **INFO: `resources/js/device.js` binds `window.altDevice` when the module is evaluated.** It is correct only while the layouts include `<x-alt.device-script />` before `@vite`. The Pest test enforces this for the three login pages. Any new layout must include the component too.

## Tests
I ran no tests: this was a read-only review, and the dispatch asked for no state-changing targets. Tests relied on: `tests/Feature/Identity/DeviceDetailsIndependentOfBundleTest.php` and the e2e test that blocks the bundle (`tests/e2e/auth-mfa.spec.ts:56`).
