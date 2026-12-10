# Prompt 17 §13 — manual verification (to be done by a person)

Status: **open**. §13 asks that a School Administrator assigns a Class Sponsor and an Assistant Sponsor, grants the assistant "view Periodic", and confirms in the screens that the assistant sees only that. This is a check by a real person of the wording and the result on screen. The automated tests below do not replace it.

The grade sheets themselves arrive in Prompt 21. Until then, an assistant sees their permissions on the dashboard ("My sponsored class"). The permission itself is enforced by the scope evaluator.

What the automated tests already show:
- One primary sponsor per class. An assistant starts with no rights. Single report × action grants are given and revoked at once. Sponsorship gives no grade entry on other subjects. See `tests/Acceptance/Prompt17/Ac2SponsorModelTest.php`.
- The dashboard shows an assistant exactly what was granted: `tests/Feature/SchoolRecords/ReviewFindingsTest.php` ("Prompt 17 §13").
- The administrator's journey runs in a real browser, with axe on every screen: `tests/e2e/phase1-exit.spec.ts`.

Use a local development stack only, never production.

## Before you start

1. Run `make up`, then use the `run-demo` skill (`php artisan demo:accounts`) to get the accounts: the demo1 **admin** (School Administrator) and the demo1 teachers **teacher** and **teacher2**.
2. As the demo1 administrator, give each teacher a staff record linked to their account: **Staff → Add a staff member**, then **Sign-in account → Save link**. Create a class and a subject if demo1 has none (see the quick guide `docs/guides/classes-subjects-and-sponsors.md`).

## Steps

1. **Class Sponsors →** the current year → a class → **Assign Class Sponsor**: the first teacher, with a reason.
   - Expected: the class leaves the "without a Class Sponsor" list, both on the page and on the dashboard.
2. Same class → **Add Assistant Sponsor**: the second teacher.
   - Expected: every report and action is unticked.
3. Tick **Periodic report: view** only.
   - Expected: only that box is ticked, and the change is saved at once.
4. Sign in as the **second teacher** and open the dashboard.
   - Expected: "My sponsored class" shows the class as **Assistant Sponsor** with "You may: Periodic report: view." and nothing else.
5. Sign in as the **first teacher**.
   - Expected: the class is shown as **Class Sponsor**.
   - The student list shows the class's learners and no guardian phone numbers.
6. As the administrator, untick **Periodic report: view**. As the assistant, reload the dashboard.
   - Expected: "No grade-sheet permissions yet".
7. Note anything unclear, hard to find, or worded in a way an administrator might misread.

Record the date, the person and the result here. Pass: every "Expected" above holds and the wording was understood without help.

| Date | Person | Device / screen | Result | Notes |
|---|---|---|---|---|
| | | | | |
