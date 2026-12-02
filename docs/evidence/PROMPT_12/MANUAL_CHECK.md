# Prompt 12 §13 — manual verification (to be done by a person)

Status: **open** (P12-F1). The automated equivalent passed (Playwright `tests/e2e/onboarding.spec.ts`, desktop and throttled mobile), but §13 asks a person to do it once.

1. `make up`, `make migrate`, then create a platform preparer (with `onboarding.manage`, `onboarding.contacts_view`, `tenant.provision`) and a different approver (`onboarding.approve`) with `php artisan identity:create-user platform …` and roles holding those permissions.
2. Make sure a test county and district exist (Platform → Counties / Districts).
3. Follow `docs/runbooks/onboard-a-school.md` for "Demo Mission School".
4. Check: the record page shows an 8-digit code starting with the district code; Platform console → Monitoring lists the school's database as Ready; the invitation is in Mailpit (http://127.0.0.1:8025); after activation and two-step set-up the school dashboard shows "0 of 7 steps done".
5. Record the date, the person and the result here.

| Date | Person | Result | Notes |
|---|---|---|---|
| | | | |
