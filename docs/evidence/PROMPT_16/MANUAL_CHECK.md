# Prompt 16 §13 — manual verification (to be done by a person)

Status: **open** (follow-up P16-F9). §13 asks that a registrar registers (1) a learner who already exists at another demo school, presenting the Learner ID, and (2) a new learner with a similar name, and that a person confirms the outcomes. It is a check by a real person of the wording and the decisions on screen; the automated tests below do not replace it.

What the automated tests already show:
- (1) A presented Learner ID is offered as a **reference** match, reuse records the method, the same Learner ID is kept and the second school issues its own Student ID: `tests/Acceptance/Prompt16/Ac3MatchingMergeTest.php` ("positive verification…"), `tests/Acceptance/Prompt16/Ac4StudentsLifecycleTest.php` ("re-entry at ANOTHER school…").
- (2) A similar name is only a **possible** match, saying "new learner" needs the confirmation tick, a new Learner ID is created, the pair is flagged for review and nothing is merged: `Ac3MatchingMergeTest.php`, `tests/Feature/Students/StudentPagesTest.php` ("with a possible match…").
- The registration journey runs in a real browser on desktop and on the throttled 360 px phone with axe on every screen: `tests/e2e/registration.spec.ts`.

Use a local development stack only, never production.

## Before you start

1. `make up`, then the `run-demo` skill (`php artisan demo:accounts`) for the accounts: **registrar** at demo1 and **registrar** at demo2 (no two-step login), **superadmin** on the platform.
2. As **superadmin**: **Features** → make sure demo1 and demo2 can use *Student Management*, *Parents/Guardians* and the *Learner Identity Service*. They are pilot features, so each school needs the pilot grant.

## Steps

1. **A learner at demo1.** Sign in as demo1 **registrar** → **Students → Register a learner**. Register *Comfort Wleh Kollie*, born 11 March 2014, guardian *Musu Kollie* 0777 000 111. Note the **Learner ID** and **Student ID** shown.
2. **The same learner at demo2, with the Learner ID.** Sign in as demo2 **registrar** → **Register a learner**. Enter the same details and type the Learner ID from step 1 under **AfroLandTech Learner ID**. Press **Check identity**.
   - Expected: one match, marked *Matches an identifier you entered*, showing only initials (*C. K.*), birth year *2014* and the school's name — no full name, date of birth or IDs.
   - Choose it, choose **The family showed the Learner ID**, type it again, write what you checked, tick the confirmation, **Register the learner**.
   - Expected: the **same Learner ID** as step 1 and a **demo2 Student ID** (a different prefix).
3. **A new learner with a similar name at demo2.** **Register another learner**: *Comfort Kolie* (one L), born 11 March 2014, no Learner ID. **Check identity**.
   - Expected: a match marked *Similar details only*, with the explanation that a similar name or birthday is never enough.
   - Choose **This is a new learner**, tick **I checked the possible matches…**, **Register the learner**.
   - Expected: a **new** Learner ID.
4. As **superadmin** (or a Learner Identity Reviewer): **Learner identity** → the pair from step 3 is in the review queue. Nothing was merged.
5. Note anything that was unclear, hard to find or worded in a way a registrar might misread.

Record the date, the person and the result here. Pass: every "Expected" above holds and the wording was understood without help.

| Date | Person | Device / screen | Result | Notes |
|---|---|---|---|---|
| | | | | |
