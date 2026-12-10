// Prompt 17 (§27 Phase 1 exit, §10.2, §10.3, §10.3.1, §10.10, §30.3, §30.5; HR-01, CLS-01–CLS-03, STU-05): the school
// side of the Phase 1 exit criterion in a real browser, on desktop and on the throttled 360 px phone. The e2e school is
// already onboarded and located (tests/e2e/onboarding.spec.ts and map.spec.ts walk those steps); here its School
// Administrator configures it with the Prompt 17 records and registers a learner with correct IDs:
//   staff record with a server-generated employee number, linked to a teacher's account → class level and class →
//   subject → teacher for the subject → Class Sponsor → learner registered (Learner ID + Student ID) → enrolled → lesson
//   placed on the timetable.
// Then the teacher signs in and sees the lesson on their own timetable and the learner of their class (D17-1). axe runs
// on every screen. Each project and retry uses its own names and its own weekday, so parallel runs never collide.
import type { Browser, Locator, Page } from '@playwright/test';
import { expectNoSeriousA11yViolations } from './support/axe';
import { expect, test } from './support/test';
import { totp } from './support/totp';

const PASSWORD = 'e2e only passphrase';
const SCHOOL = '01001001';
const YEAR = 'E2E current year';

async function ready(page: Page): Promise<void> {
    await page.waitForLoadState('networkidle');
    await page.waitForFunction(() => (window as unknown as { Livewire?: unknown }).Livewire !== undefined);
}

/** Signs a school account in, enrolling two-step login when it is required or offered at first sign-in. */
async function schoolPerson(browser: Browser, username: string): Promise<Page> {
    const page = await (await browser.newContext()).newPage();
    await page.goto('/school/login');
    await ready(page);
    await page.getByLabel('School code').fill(SCHOOL);
    await page.getByLabel('Username or email').fill(username);
    await page.getByLabel('Password').fill(PASSWORD);
    await page.getByRole('button', { name: 'Sign in' }).click();
    await expect(page).toHaveURL(/\/school(\/mfa\/enrol)?$/);
    if (/\/mfa\/enrol$/.test(page.url())) {
        await ready(page);
        const key = (await page.getByTestId('manual-key').innerText()).replace(/\s/g, '');
        await page.getByLabel('6-digit code from the app').fill(totp(key));
        await page.getByRole('button', { name: 'Turn on two-step login' }).click();
        await page.getByRole('button', { name: /I have saved my codes/ }).click();
        await expect(page).toHaveURL(/\/school$/);
    }

    return page;
}

async function open(page: Page, path: string): Promise<void> {
    await page.goto(path);
    await ready(page);
}

/** Chooses the first option of a select whose text contains $text. */
async function choose(select: Locator, text: string): Promise<void> {
    const value = await select.locator('option', { hasText: text }).first().getAttribute('value');
    expect(value, `an option containing "${text}"`).toBeTruthy();
    await select.selectOption(value as string);
}

async function saved(page: Page, text: string | RegExp): Promise<void> {
    await expect(page.getByText(text).first()).toBeVisible();
}

test('Phase 1 exit: a School Administrator sets up staff, classes, subjects, sponsor, enrolment and timetable; the teacher sees them', async ({ browser }, testInfo) => {
    test.setTimeout(420_000);
    const run = `${testInfo.project.name}-r${testInfo.retry}`;
    const short = `${testInfo.project.name === 'mobile' ? 'M' : 'D'}${testInfo.retry}`;
    const day = String((testInfo.project.name === 'mobile' ? 2 : 1) + 2 * testInfo.retry); // Monday…Thursday, one per run
    const level = `Grade 10 ${short}`;
    const klass = `Grade 10A ${short}`;
    const subject = `Mathematics ${short}`;
    const code = `MATH${short}`;
    const firstName = `Comfort${short.replace(/\d/, (d) => 'ABCD'[Number(d)] ?? 'Z')}`;
    const learner = `Garmai${short.replace(/\d/, (d) => 'ABCD'[Number(d)] ?? 'Z')}`;
    const today = new Date().toISOString().slice(0, 10);

    const admin = await schoolPerson(browser, `records-${run}`);

    // 1. Staff: a record with a server-generated employee number, linked to the teacher's sign-in account.
    await open(admin, '/school/staff');
    await expectNoSeriousA11yViolations(admin, testInfo);
    await admin.getByRole('button', { name: 'Add a staff member' }).click();
    const form = admin.locator('[data-staff-form]');
    await form.getByLabel('First name').fill(firstName);
    await form.getByLabel(/^Last name/).fill('Kollie');
    await form.getByLabel('Employment type').selectOption('full_time');
    await form.getByLabel('Start date at the school').fill('2026-08-15');
    await form.getByLabel('Position (optional)').fill('Mathematics teacher');
    await expectNoSeriousA11yViolations(admin, testInfo);
    await admin.getByRole('button', { name: 'Save and give an employee number' }).click();
    await expect(admin).toHaveURL(/\/school\/staff\/[0-9A-Za-z]{26}$/);
    await ready(admin);
    await expect(admin.locator('[data-staff-profile]')).toContainText(/EMP-\d{4}/);
    await admin.getByLabel('Account').selectOption({ label: `E2E Teacher ${testInfo.project.name} r${testInfo.retry} (teacher.${testInfo.project.name}.r${testInfo.retry}@e2e.test)` });
    await admin.getByLabel('Reason', { exact: true }).first().fill('Teacher account for the timetable');
    await admin.getByRole('button', { name: 'Save link' }).click();
    await saved(admin, 'The sign-in account link is saved.');
    await expectNoSeriousA11yViolations(admin, testInfo);

    // 2. Classes: a class level and a class of the current year.
    await open(admin, '/school/classes');
    await admin.locator('[data-add-level]').getByLabel('Academic level').selectOption({ label: 'E2E Senior High' });
    await admin.locator('[data-add-level]').getByLabel('Class level name').fill(level);
    await admin.getByRole('button', { name: 'Add class level' }).click();
    await saved(admin, level);
    await admin.getByLabel('Academic year').selectOption({ label: YEAR });
    await admin.locator('[data-add-section]').getByLabel('Class level').selectOption({ label: level });
    await admin.locator('[data-add-section]').getByLabel('Class name').fill(klass);
    await admin.getByRole('button', { name: 'Add class', exact: true }).click();
    await saved(admin, klass);
    await expectNoSeriousA11yViolations(admin, testInfo);

    // 3. Subjects: one subject taught at the level.
    await open(admin, '/school/subjects');
    const add = admin.locator('[data-add-subject]');
    await add.getByLabel('Code').fill(code);
    await add.getByLabel('Name').fill(subject);
    await add.getByLabel('E2E Senior High').check();
    await admin.getByRole('button', { name: 'Add subject' }).click();
    await saved(admin, subject);
    await expectNoSeriousA11yViolations(admin, testInfo);

    // 4. Teachers by class: the new staff member teaches the subject in the class.
    await open(admin, '/school/teachers-by-class');
    await admin.getByLabel('Academic year').selectOption({ label: YEAR });
    await admin.getByLabel('Class', { exact: true }).selectOption({ label: klass });
    await admin.locator('[data-class-subject]', { hasText: subject }).getByRole('button', { name: 'Assign teacher' }).click();
    const assign = admin.locator('[data-class-subject-form]');
    await choose(assign.getByLabel('Teacher'), firstName);
    await assign.getByLabel('Reason').fill('Timetable of the year');
    await assign.getByRole('button', { name: 'Save' }).click();
    await expect(admin.locator('[data-class-subject]', { hasText: subject })).toContainText('Kollie');
    await expectNoSeriousA11yViolations(admin, testInfo);

    // 5. Class Sponsors: the same teacher becomes the primary sponsor of the class.
    await open(admin, '/school/class-sponsors');
    await admin.getByLabel('Academic year').selectOption({ label: YEAR });
    const card = admin.locator('[data-sponsor-section]', { hasText: klass });
    await card.getByRole('button', { name: 'Assign Class Sponsor' }).click();
    await choose(card.getByLabel('Class Sponsor'), firstName);
    await card.getByLabel(/^Reason/).fill('Class Sponsor for the year');
    await card.getByRole('button', { name: 'Save' }).click();
    await expect(card).toContainText(`${firstName} Kollie`);
    await expectNoSeriousA11yViolations(admin, testInfo);

    // 6. A learner is registered with correct IDs.
    await open(admin, '/school/students/register');
    await admin.locator('[name="first_name"]').fill(learner);
    await admin.locator('[name="last_name"]').fill('Flomo');
    await admin.locator('[name="date_of_birth"]').fill(testInfo.project.name === 'mobile' ? `2013-06-2${testInfo.retry}` : `2012-05-2${testInfo.retry}`);
    await admin.locator('[name="admitted_on"]').fill('2026-09-01');
    await admin.locator('[name="guardians.0.first_name"]').fill('Korto');
    await admin.locator('[name="guardians.0.last_name"]').fill('Flomo');
    await admin.locator('[name="guardians.0.phone"]').fill('0777 222 333');
    await admin.locator('[name="guardians.0.relationship"]').selectOption('mother');
    await admin.getByRole('button', { name: 'Check identity' }).click();
    await expect(admin.locator('[data-candidates]')).toBeVisible();
    if (await admin.getByText('Possible matches in the network').isVisible()) {
        await admin.getByRole('radio', { name: /new learner/i }).check();
        await admin.getByLabel('I checked the possible matches. None of them is this learner.').check();
    }
    await admin.getByRole('button', { name: 'Register the learner' }).click();
    const done = admin.locator('[data-step="done"]');
    await expect(done.locator('[data-learner-id]')).toHaveText(/^ALT-\d{4}-\d{8}$/);
    await expect(done.locator('[data-student-id]')).toHaveText(/^01-01-0001-26-\d{4,6}$/);
    const studentId = (await done.locator('[data-student-id]').innerText()).trim();

    // 7. Enrolment: the learner joins the class (no age limit applies).
    await open(admin, '/school/enrolment');
    await admin.getByLabel('Academic year').selectOption({ label: YEAR });
    await admin.getByLabel('Class', { exact: true }).selectOption({ label: klass });
    await admin.getByLabel('Find a registered learner').fill(studentId);
    await admin.locator('[data-candidate]', { hasText: studentId }).click();
    await admin.locator('[data-enroll-form]').getByLabel('From').fill(today);
    await admin.getByRole('button', { name: 'Enrol', exact: true }).click();
    await expect(admin.locator('[data-class-list]')).toContainText(studentId);
    await expectNoSeriousA11yViolations(admin, testInfo);

    // 8. Timetable: a period on this run's weekday, then the lesson in it.
    await open(admin, '/school/timetable');
    await admin.getByLabel('Academic year').selectOption({ label: YEAR });
    await admin.getByLabel('Show').selectOption('class');
    await admin.getByLabel('Class', { exact: true }).selectOption({ label: klass });
    const slot = admin.locator('[data-add-slot]');
    await slot.getByLabel('Day').selectOption(day);
    await slot.getByLabel('Starts').fill('07:00');
    await slot.getByLabel('Ends').fill('07:45');
    await slot.getByLabel('Label').fill(`Period 0 ${short}`);
    await admin.getByRole('button', { name: 'Add slot' }).click();
    await saved(admin, 'The slot is added.');
    const place = admin.locator('[data-place-lesson]');
    await choose(place.getByLabel('Free slot'), `Period 0 ${short}`);
    await place.getByLabel('Subject and teacher').selectOption({ label: `${subject} — ${firstName} Kollie` });
    await admin.getByRole('button', { name: 'Place lesson' }).click();
    await expect(admin.locator('[data-timetable-grid]')).toContainText(subject);
    await expectNoSeriousA11yViolations(admin, testInfo);

    // 9. The teacher: own timetable and the learners of their class only (D17-1), without guardian contacts.
    const teacher = await schoolPerson(browser, `teacher-${run}`);
    await open(teacher, '/school/timetable');
    await expect(teacher.locator('[data-timetable-grid]')).toContainText(subject);
    await expectNoSeriousA11yViolations(teacher, testInfo);
    await open(teacher, '/school/students');
    await expect(teacher.getByText(studentId).first()).toBeVisible();
    await expectNoSeriousA11yViolations(teacher, testInfo);
    await teacher.getByRole('link', { name: new RegExp(learner) }).first().click();
    await expect(teacher).toHaveURL(/\/school\/students\/[0-9a-z]{26}$/i);
    await ready(teacher);
    await expect(teacher.getByText(klass).first()).toBeVisible();
    await expect(teacher.getByText('0777 222 333')).toHaveCount(0);
    await expect(teacher.getByText('Korto Flomo')).toHaveCount(0);
});
