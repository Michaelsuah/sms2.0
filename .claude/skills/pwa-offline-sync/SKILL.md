---
name: pwa-offline-sync
description: "Build the installable PWA and the offline sync pattern (\u00a714.3) reused for attendance, grades, registration, transport marks and learning drafts."
---

# pwa-offline-sync

Covers: PWA development + offline synchronization. Applies to AfroLandTech SMS 2.0 (architecture v1.4, `docs/architecture/`).

## Workflow
1. Manifest + service worker: cache app shell and static assets; network-first for data; offline fallback page.
2. Local store: IndexedDB with WebCrypto AES-GCM encryption; key derived per session/device and cleared on sign-out/revoke.
3. Each offline record: client UUID idempotency key, status (Saved locally → Pending → Synchronizing → Synced / Failed / Requires attention).
4. Sync via the normal authenticated API; server validates exactly as online.
5. Conflicts: grades → server wins, discard logged, teacher notified; attendance/transport → flagged for review.
6. Foreground 'Sync Now' always; Background Sync only opportunistically.
7. Prerequisite sync of reference data per class/subject/period.

## Checklist
- [ ] Never offline: money, documents, identity/Learner ID, finalization, reports submission, admin config
- [ ] No credentials in localStorage
- [ ] Sign-out warning with unsynced data
- [ ] Revoked device data refused and cleared

## Quality bar
Playwright offline E2E green on mobile profile; duplicate retry creates one record.

## Always
- Inspect existing code first; preserve valid work.
- Cite requirement IDs and § numbers.
- Never present placeholders as complete; never invent prices, agreements, legal answers or approvals.
