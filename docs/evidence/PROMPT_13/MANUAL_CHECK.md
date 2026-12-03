# Prompt 13 §13 — manual verification (to be done by a person)

Status: **open** (P13-F13). The automated equivalents passed (acceptance tests AC1–AC5 and Playwright `tests/e2e/lifecycle.spec.ts`), but §13 asks a person to walk two schools through the lifecycle once in a disposable environment. Use a local development stack only, never production.

The demo seeder creates demo1–demo3; for the second school use demo2 (or onboard a fourth school with `docs/runbooks/onboard-a-school.md`).

## A. demo3: cancellation → reactivation

1. `make up`, `make migrate`, `make artisan cmd="db:seed --class=DemoTenantSeeder"`; create a platform user with a role holding `tenant.lifecycle` (`php artisan identity:create-user platform …`).
2. Platform console → Schools → demo3 → "Lifecycle, cancellation and deletion": request a cancellation (category, reason), then "Confirm cancellation now".
3. Check: the school status is Suspended with the scheduled deletion date 120 days later and the warning date 14 days before it; `publications` for `school/<demo3 code>` are `suspended`; a demo3 staff user can sign in and reaches only "Your school on AfroLandTech" (other pages refused) and sees the notice with the export offer.
4. Reactivate with a reason. Check: status Active, dates cleared, publications `published` with the same payloads, staff reach every page again.

## B. demo2 (or a fourth school): cancellation → time travel → deletion approval with two users

1. Create three platform users: A with `tenant.lifecycle`; B a Platform Super Administrator; C with `tenant.approve_deletion`.
2. As A, cancel the school and confirm now. Note the scheduled deletion date.
3. Time travel (local only): `make artisan cmd='lifecycle:tick --as-of="<cancelled date + 31 days>"'` → archived; `--as-of="<+106 days>"` → final warning; `--as-of="<+120 days>"` → Pending Deletion and a deletion request.
4. As A, open Platform console → Deletion requests and submit it with a reason (this queues the pre-deletion backup; run `make backup-test`'s agent or `docker compose exec backup alt-backup exports` so it succeeds).
5. Try to approve as A: refused. Approve as B, then as C. Run the queue worker (or `make artisan cmd="lifecycle:execute-deletion <id>"`).
6. Check: the request is Completed with verification; the deletion audit lists every object with rows before/after; the school is Deleted; its staff cannot sign in; Category 2 tables (`audit_events`, `migrations`, …) still hold their rows (read with the provisioning account per `docs/runbooks/offboard-a-school.md`).

Record the date, the person and the result here.

| Date | Person | Result | Notes |
|---|---|---|---|
| | | | |
