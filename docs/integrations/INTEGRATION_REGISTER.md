# Integration register

Source: architecture v1.4 §20 (14 integrations), with §12.4, §13.4, §10.11.7, §8.8.3, §14.6, §18.5 and §26.2.

Rules that apply to every row:
- The platform operates independently. No core workflow (registration, promotion, transfers, reporting, verification) may require any row here (§1, §20, §24.1, D-01).
- Every external system sits behind an interface, so a provider can be replaced without changing the modules that use it (§12.4, §13.4, §10.11.7).
- No provider API, field, fee or term is assumed. A real adapter is built only after its EV gate is recorded in `docs/decisions/external-inputs/` (§13.4, §26.2).
- Interface and class names are implementation recommendations (IMPL-REC), not product decisions.
- Status values: Not started, Gated EV, Built, Verified in sandbox, Production-ready. Prompt 40 maintains them.

## Register

| # | Integration (§20) | Boundary or adapter | Owner | EV gate | Safe behaviour until the gate closes | Fake used in tests | Implementing prompt | Status |
|---|---|---|---|---|---|---|---|---|
| INT-R01 | SMS gateway: Orange at launch; more by adapter (§12.4, D-28) | `SmsProvider` behind the Notification Engine | AfroLandTech Platform | EV-10 (D-30) | Fake or sandbox only; no automatic post-acceptance refunds | `FakeSmsProvider`: accept, reject before acceptance, undelivered after acceptance, timeout, delivery reports | 18 (interface, fake), 40 (Orange), 45 (second provider on the D-28 trigger) | Gated EV — Prompt 18: interface, Fake provider, signed delivery-report webhook and the Orange gate built; Orange refused until EV-10 (`docs/integrations/orange-sms.md`) |
| INT-R02 | Mobile money: Orange Money, Lonestar Cell MTN, others on agreement (§13.4, §13.10, D-33) | `MobileMoneyProvider`: initiate, query status, verify webhook, parse statement | AfroLandTech Platform | EV-09 | Manual verification, always available | `FakeProvider`: success, failure, reversal, duplicate and late webhook; `ManualVerificationProvider` is real, not a fake | 26 (interface, manual), 40 (real) | Not started |
| INT-R03 | Bank transfer records for subscription reconciliation | CSV import or manual entry; provider API only by a later adapter | AfroLandTech Platform | None for CSV; EV-09 for an API | CSV or manual | Fixture CSV files, including malformed and duplicate rows | 26, 40 | Not started |
| INT-R04 | School bank statements (§10.6.6) | CSV import with column mapping, or manual entry; no bank feed | School | None | CSV or manual | Fixture CSV files | 24, 40 | Not started |
| INT-R05 | Push notifications (web push, §12.1, §14.1) | Push channel adapter behind the Notification Engine | AfroLandTech Platform | EV-20 (keys) | In-app remains the durable channel | Fake push channel: delivered, expired subscription, refused | 18 (adapter), 30 (delivery), 40 | Gated EV — Prompt 18: `PushProvider` / `WebPushProvider` (VAPID keys from the environment only) and the subscription endpoint built; without keys the channel reports "not configured" and sends nothing |
| INT-R06 | Email / SMTP (§12.1) | Laravel mail transport behind the email channel | AfroLandTech Platform | EV-20 (provider, DNS) | Mailpit in development; in-app remains | `array` mailer in tests; Mailpit in development | 18, 40 | Built — Prompt 18: the email channel of the engine (Laravel mail; Mailpit in development, `array` in tests); the production provider waits for EV-20 |
| INT-R07 | School Network Map tiles (§8.8.3, D-07, D-62) | Isolated, self-hosted tile container; MapLibre in the browser; GeoJSON from Laravel | AfroLandTech Platform | EV-12 (licence), EV-13 (boundaries) | Internal map and list view only; format and range checks plus human verification | Stub tile endpoint with "up" and "stopped" modes (§33.6 map failure test) | 14, 33, 40 | Not started |
| INT-R08 | Live media: Jitsi Meet on a separate server (§10.11.7–10.11.9, D-53, D-54) | `LiveMediaProvider`: create room, issue token, end room, receive webhooks | AfroLandTech Platform | EV-14 | Lightweight learning only; media containers never in this repository | `FakeLiveMediaProvider` with signed webhook samples | 32, 40 | Not started |
| INT-R09 | Malware scanning (§10.11.4, §20, "where available") | `MalwareScanner`; failed or unscanned files are quarantined | AfroLandTech Platform | EV-20 (server) | Extension, content-type and size checks; files failing checks are quarantined. Behaviour when no scanner is available is open (Q list) | Fake scanner: clean, infected, unavailable, timeout | 04 (storage), 31, 40 | Not started |
| INT-R10 | Card printers (§11.7) | None: print-ready PDF through the operating system driver | School hardware | None | PDF download | Golden PDF page-size checks (CR80, front/back pages) | 35, 40 | Not started |
| INT-R11 | Exchange rates (§10.6.2, §13.6) | None: entered by the school (school finance) or by AfroLandTech (subscription); two separate rate tables | School / AfroLandTech | None | Manual entry; no feed (§28) | Seeded dated rates in factories | 23, 26 | Not started |
| INT-R12 | Location capture (§8.8.2) | Browser geolocation, map pin or manual entry; verified by AfroLandTech | AfroLandTech Platform | EV-13 | Manual entry always works | Mocked browser geolocation: granted, denied, inaccurate | 14, 30 (offline capture) | Not started |
| INT-R13 | External or national learner identifiers (§10.2.2 E) | None: manual record with issuing authority and verification method | School / AfroLandTech | EV-07 | Manual recording only; absence never blocks registration | None needed | 16 | Not started |
| INT-R14 | Ministry EMIS or government systems | No dependency. Documented CSV/XLSX exports of approved aggregates; a controlled API only after a formal agreement | AfroLandTech Platform | Formal agreement (no EV ID in §26.2) | Exports only | Outbound-blocked run proves independence (Prompt 40) | 34 (exports), 45 | Not started |
| INT-R15 | Future third-party API consumers | Platform API gated per school and per scope (§18.4) | AfroLandTech Platform | None stated | Not offered | Scope-token tests when built | 40 (gating design), 45 | Not started |

§20 lists 14 rows. INT-R03 and INT-R04 split its "bank transfer records" row because the owners differ.

## Infrastructure services that are not in §20

| Service | Source | Note | Prompt |
|---|---|---|---|
| Off-server encrypted backup storage | §19.3, §19.2.2 | Separate provider or location; EV-20 | 11, 39 |
| Off-server alerting "where possible" | §19.2.2 | EV-20 | 11, 39 |
| Object storage for files and media | §9.7, §19.2.5 | Only when a trigger fires; storage abstraction from Prompt 04 | 39, 45 |
| Bot challenge for public endpoints | §15.4.3, §15.8, §18.6 | The document does not name a product. A hosted challenge would be a third-party runtime service on public pages; check against D-01 in an ADR | 27 |
| Web push relay | §20 | Browser vendors' push services carry the messages. Payloads must not hold personal data (§24 privacy) | 30 |

## Webhooks and inbound calls
Every inbound call is authenticated by signature, replay-protected, idempotent and rate-limited, and resolves its tenant from the platform's own records, never from a field in the payload (§13.7, §13.11, §18.4; IMPL-REC for the mechanics).

| Inbound | From | Writes | Prompt |
|---|---|---|---|
| SMS delivery report | Orange | Message status in the school DB; credit reconciliation in the central ledger | 18, 40 |
| Payment status callback | Mobile money provider | Central payment record only; never school accounts (§13.13, D-71) | 26, 40 |
| Room and participant events | Jitsi server | Live-session attendance in the school DB | 32 |
