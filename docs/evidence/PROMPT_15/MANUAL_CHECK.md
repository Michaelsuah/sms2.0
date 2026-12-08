# Prompt 15 §13 — manual verification (to be done by a person)

Status: **open**. §13 asks that a person configures "Semester → Period 1–6 + 2 final exams" in **under 10 minutes**. That is a usability measure of a real person; no automated test can stand in for it.

What the automated tests already show:
- The same journey runs end to end in a real browser, on desktop and on the throttled 360 px phone, with axe on every screen: `tests/e2e/academic-structure.spec.ts`. It adds a level, creates a year, uses the School A example and saves. The machine's time is attached to the Playwright report (`builder-timing.json`) for information only; it is not the §13 measure.
- The result is right: 2 semesters, Periods 1–6, 2 final examinations kept apart from the periods (`tests/Feature/AcademicCalendar/AcademicPagesTest.php`, `tests/Acceptance/Prompt15/Ac1StructuresConfigurableTest.php`).

Use a local development stack only, never production.

## Steps

1. `make up`. Sign in as a School Administrator of a demo school (the `run-demo` skill prints the accounts and current two-step codes).
2. Start a timer when the school dashboard is showing.
3. Follow the quick guide `docs/guides/set-up-your-academic-year.md` without other help:
   - **Academic set-up → Levels and curriculum:** add *Senior Secondary School* (numeric).
   - **Academic years:** create *2026/2027* (1 September 2026 – 31 July 2027); add a structure for that level and continue to the builder.
   - Choose **Semesters with periods (School A)** → **Make the list** → (optionally type dates) → **Check** → **Save structure**.
4. Stop the timer when "The structure is saved." appears.
5. Check that the summary showed *2 × Semester, 6 × Period, 2 final examinations*, and that the final examinations are marked "(final examination, not a period)".
6. Optional: also try the phone size (Chrome device emulation, 360 px) and note anything hard to find or read.

Record the date, the person, the time taken and the result here. Pass: under 10 minutes and the expected structure saved.

| Date | Person | Device / screen | Time taken | Result | Notes |
|---|---|---|---|---|---|
| | | | | | |
