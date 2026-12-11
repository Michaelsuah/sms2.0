# Prompt 18 — security review

Reviewer: security-engineer (independent agent), 10 December 2026, against the uncommitted branch `prompt/18-notification-engine-sms`. The report is copied verbatim. The resolution of each finding is in `docs/evidence/PROMPT_18/REVIEW_RESOLUTION.md`.

---

## Prompt 18 security and privacy review (static, read-only)

**Scope:** committed `main...HEAD` plus the uncommitted and untracked Prompt 18 work. I did not run any tests, scanners or containers, as instructed. **Requirements:** NOT-01/02/03, SMS-01 to SMS-05, COM-04/05. **Sections:** §12, §12.3–§12.5, §9.2.1, §16, §18; decisions D-29 to D-32.

**Verdict:** I found no critical issues. There are 2 high findings, and both need fixing before merge under governance rule 9.

### HIGH

**H1. SSRF through stored push endpoints.**
- **Where:** `app/Modules/Notifications/Http/Controllers/PushSubscriptionController.php:24` only validates `url:https`. `app/Integrations/Push/WebPushProvider.php:33` then POSTs to that endpoint through minishlink/Guzzle (which follows redirects by default).
- **Exploit:** any signed-in school user registers an endpoint such as `https://10.0.0.5:8443/...`, `https://169.254.169.254/...` or `https://mysql:3306`. The first notification to that user makes the worker send a POST to that host. It is blind, but it can reach internal hosts, ports and metadata services. A failure revokes the subscription, and the user can simply re-register it.
- **Latency:** it is dormant until VAPID keys are configured (`configured()`), but it must be closed before Prompt 30 turns push on.
- **Fix:**
  - At store time, allow only known push-service hosts (`fcm.googleapis.com`, `*.push.services.mozilla.com`, `*.notify.windows.com`, `web.push.apple.com`).
  - Reject IP literals, userinfo and non-443 ports.
  - Check the host again in `WebPushProvider` before sending, and turn off redirects in the client options.
  - Add a negative test for each rule.

**H2. The `guardian` audience skips assignment scope (§10.3.1, §16, rule 20-authorization).**
- **Where:** `SmsDraft::AUDIENCES` includes `guardian` and it is not in `BULK`. `SmsSending::authorize()` (`app/Modules/Notifications/Actions/SmsSending.php:~150`) checks scope only for `class`. `SchoolDirectory.php:49` resolves any guardian id.
- **Exploit:** the guardian option is missing from the UI labels, but the server still accepts it. A teacher holding only `sms.send` sets `audience=guardian` and `target=<any guardian id>` through the Livewire payload. They can then text the guardian of any learner in the school without knowing the number, and see the recipient's label and masked hint in the preview and history. This is exactly what the class scope is meant to stop.
- **Fix:** for `guardian`, require school-wide scope or an active assignment covering one of that guardian's enrolled learners. Alternatively, drop `guardian` from `AUDIENCES` until a caller needs it. Add a negative test.

### MEDIUM

**M1. Message text is stored as plaintext while the delivery copies are encrypted (§9.2.1, §18).**
- **Where:** `database/migrations/tenant/2026_12_10_100001_create_notification_tables.php:94` (`notifications.body`) and `:105` (`sms_messages.body`). The platform migration `000003` has the same at lines 89 and 100.
- **Problem:** `body_encrypted` on deliveries is encrypted, yet the same rendered text is copied into the inbox (`DeliveryRunner.php:~192`) and into `sms_messages` in clear. Notices raised by other modules (identity review, lifecycle, later welfare and discipline) can contain personal data.
- **Fix:** use encrypted casts on both columns (they are not searched), or record an accepted-risk decision in the data classification.

**M2. Push payload carries notice content, and the docblock says it doesn't.**
- **Where:** `DeliveryRunner.php:178` sends the subject and the first 120 characters of the body. The `WebPushProvider` docblock says "no personal detail travels through the push service".
- **Risk:** the payload is aes128gcm end-to-end, so the push service cannot read it. It can still show on a shared or locked device.
- **Fix:** send a generic title and the link only, or correct the claim and record it in the privacy note.

**M3. Push subscriptions are revoked on any failure.**
- **Where:** `DeliveryRunner.php:180`.
- **Problem:** a transient 5xx or network error permanently revokes the subscription. This is an availability issue rather than a confidentiality one.
- **Fix:** revoke only on 404 or 410 (`$report->isSubscriptionExpired()`).

### LOW

- **L1. Webhook has no replay protection.** `FakeSmsProvider::verifyWebhook` signs the body only, with no timestamp or nonce. Report application is idempotent (status `accepted` → final only), so the impact is limited. Real adapters (EV-10) should add a timestamp window. There is also no explicit body-size cap beyond PHP limits.
- **L2. Push subscriptions can be reassigned between users.** `PushSubscriptionController::store` finds an endpoint hash across all users of the school and gives it to the caller. This needs the secret endpoint, so the exposure is small, but it is not ownership-checked like `destroy`.
- **L3. Push lookup hash is keyed on `app.key`.** Rotating the key orphans every subscription. Use a dedicated pepper from the environment.
- **L4. Preview has no rate limit.** `SendSmsPage::render()` resolves every recipient for each re-render (the `school` audience covers all guardians and staff). Debounce the input or rate-limit previews per user.
- **L5. Ledger tamper resistance is at the application level only.** The triggers (`2026_12_10_000001...:174`) refuse UPDATE and DELETE, but an application DB user with TRIGGER or DROP privilege can remove them. Recommend a migration-only user for DDL in production (Prompt 40). Adjustments do require a reason of at least 5 characters and are audited (`CreditLedger.php:251`).
- **L6. Dependency surface from web-push.** `minishlink/web-push` v11.0.1 pulls `web-token/jwt-library` 4.3.1, which hard-requires `web-token/jwt-unsecured` (the `none` algorithm) and `web-token/jwt-rsa15`. They are only used for VAPID signing (ES256), not for verifying any incoming JWT. Add an arch test that bans `Jose\Component\Signature\Algorithm\None` and `RSA1_5` in `app/`. Run `composer audit` and Trivy (not run here).

### Checks that passed

- **Webhook (`routes/notifications.php:47`):** it is outside the `web` group, so there is no session or CSRF. It is throttled at 120 per minute, and the provider path is regex-limited. Unavailable providers return 404, including `fake` outside local/testing, so the only enumeration is the gated adapter list. HMAC uses `hash_equals`, and the secret comes from the environment only. At most 500 reports are taken per request, and error codes are sanitised.
- **Webhook tenant routing:** the school comes from `sms_provider_messages` (unique on provider and message id), never from the payload. The report is applied through a TenantAware job and touches only `status='sent'` SMS deliveries. This is central routing by recorded id, not a cross-tenant read.
- **Jobs:** `SendSchoolDelivery`, `ApplyDeliveryReport`, `ProcessSchoolNotification` and `RaiseSchoolNotification` carry the tenant. The jobs that carry content (`RaiseSchoolNotification`, `SendSecurityMessage`) are `ShouldBeEncrypted`; the others carry ids only.
- **Authorization:** every Livewire page re-checks permission and feature through `AuthorizesComponent` and `FeatureGatedComponent`. Writes go through `attempt()` → `requireWritable()` (the Read-only state), and each service re-checks staff, school, feature, permission and scope. `sms.emergency` is a separate 'S' permission with no role template granting it, and it is re-checked inside the engine. Cancel is limited to the sender or a holder of history_view plus send_bulk. Platform console targets are `#[Locked]`, and every write re-checks `sms.allocate` and the feature.
- **Logging:** none of the `Log::` calls I found carries a phone number or message text (I checked all of them). Addresses, recipient specs and push keys use encrypted casts, and screens show `address_hint` only.
- **Mass assignment:** every model uses `$guarded=['*']` with explicit `forceFill`. Blade output is escaped, and template rendering is plain placeholder substitution (no eval or Blade).
- **Rate limiting and D-32:** sends are limited per school (`sms-send:<tenant>`). No price exists in code or config; agreed amounts are entered by hand.
- **Secrets:** VAPID keys and the webhook secret come only from the environment.

### Open items

- **Test coverage:** H1 and H2 need fixes plus negative tests before merge. The isolation tests cover the webhook, push, job and Livewire A-vs-B paths (`tests/Isolation/NotificationsIsolationTest.php`), but nothing tests SSRF or the guardian scope.
- **Your decision:** M1 needs one from you — encrypt the body columns, or formally accept the plaintext.
- **Not done:** I did not write a review file under `docs/security/reviews/`, as the run instructions say to return findings directly. The parent agent should file it if needed.
