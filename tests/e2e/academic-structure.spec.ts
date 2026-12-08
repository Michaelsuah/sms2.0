// Prompt 15 (§9.11.1, §9.11.2, §30.3, §30.5, ACS-01–ACS-03, ACS-07): the guided structure builder in a real browser, on
// desktop and on the throttled 360 px phone. A School Administrator adds a level, creates a year, and builds
// "Semester → Period 1–6 + 2 final exams" from the School A example; axe runs on every screen of the journey.
// The elapsed time is attached for information only: the §13 "under 10 minutes" check is done by a person
// (docs/evidence/PROMPT_15/MANUAL_CHECK.md), not by this test.
import type { Page } from '@playwright/test';
import { expectNoSeriousA11yViolations } from './support/axe';
import { expect, test } from './support/test';
import { totp } from './support/totp';

const PASSWORD = 'e2e only passphrase';
const SCHOOL = '01001001';

async function ready(page: Page): Promise<void> {
    await page.waitForLoadState('networkidle');
    await page.waitForFunction(() => (window as unknown as { Livewire?: unknown }).Livewire !== undefined);
}

async function signIn(page: Page, username: string): Promise<void> {
    await page.goto('/school/login');
    await ready(page);
    await page.getByLabel('School code').fill(SCHOOL);
    await page.getByLabel('Username or email').fill(username);
    await page.getByLabel('Password').fill(PASSWORD);
    await page.getByRole('button', { name: 'Sign in' }).click();
    await expect(page).toHaveURL(/\/school\/mfa\/enrol$/);
    await ready(page);
    const key = (await page.getByTestId('manual-key').innerText()).replace(/\s/g, '');
    await page.getByLabel('6-digit code from the app').fill(totp(key));
    await page.getByRole('button', { name: 'Turn on two-step login' }).click();
    await page.getByRole('button', { name: /I have saved my codes/ }).click();
    await expect(page).toHaveURL(/\/school$/);
}

test('school administrator: builds "Semester → Period 1–6 + 2 final exams" with the guided builder', async ({ page }, testInfo) => {
    test.setTimeout(300_000);
    const run = `${testInfo.project.name}-r${testInfo.retry}`;
    // The e2e school is shared by both projects: each run uses its own level name and year label.
    const levelName = `Senior High ${run}`;
    const yearLabel = `2030/2031 ${run}`;

    await signIn(page, `academic-${run}`);
    const started = Date.now();

    // 1. Levels: add Senior High from the platform list; the page says no national curriculum is built in.
    await page.goto('/school/academic/levels');
    await ready(page);
    await expect(page.getByText('No national curriculum is built in.')).toBeVisible();
    await page.getByRole('combobox', { name: /^Level/ }).selectOption('sss');
    await page.getByLabel('Your name for it').fill(levelName);
    await page.getByRole('combobox', { name: /^Grading/ }).last().selectOption('numeric');
    await page.getByRole('button', { name: 'Add level' }).click();
    await expect(page.getByRole('heading', { name: levelName })).toBeVisible();
    await expectNoSeriousA11yViolations(page, testInfo);

    // 2. Years: create the year, then add a structure for the level and continue to the builder.
    await page.goto('/school/academic/years');
    await ready(page);
    await page.getByLabel('Name of the year').fill(yearLabel);
    await page.getByLabel('First day').fill('2030-09-01');
    await page.getByLabel('Last day').fill('2031-07-31');
    await page.getByRole('button', { name: 'Create year' }).click();
    await expect(page.getByRole('heading', { name: `Academic year ${yearLabel}` })).toBeVisible();
    await expectNoSeriousA11yViolations(page, testInfo);

    await page.getByRole('combobox', { name: /^Year/ }).selectOption({ label: yearLabel });
    await page.getByLabel('Name of the structure').fill('Main structure');
    await page.getByLabel(levelName).check();
    await page.getByRole('button', { name: 'Continue to the builder' }).click();
    await expect(page).toHaveURL(/\/school\/academic\/structures\/[0-9A-Za-z]{26}$/);
    await ready(page);

    // 3. The builder: the School A example, the generated list, the check screen, save.
    await expect(page.getByText('Step 1: How is your year divided?')).toBeVisible();
    await expectNoSeriousA11yViolations(page, testInfo);
    await page.locator('[data-example="semester_periods"]').click();
    await expect(page.getByText('Step 2: How many?')).toBeVisible();
    await page.getByRole('button', { name: 'Make the list' }).click();
    await expect(page.getByText('Step 3: Names and dates')).toBeVisible();
    await expectNoSeriousA11yViolations(page, testInfo);
    await page.getByRole('button', { name: 'Check', exact: true }).click();
    await expect(page.getByText('Step 4: Check and save')).toBeVisible();
    await expect(page.getByText('2 × Semester, 6 × Period, 2 final examinations')).toBeVisible();
    await expect(page.getByText('Semester 2 Final Examination').first()).toBeVisible();
    await expect(page.getByText('(final examination, not a period)').first()).toBeVisible();
    await expectNoSeriousA11yViolations(page, testInfo);
    await page.getByRole('button', { name: 'Save structure' }).click();
    await expect(page.getByText('The structure is saved.').first()).toBeVisible();

    await testInfo.attach('builder-timing.json', {
        body: JSON.stringify({ project: testInfo.project.name, automatedJourneyMs: Date.now() - started, note: 'automation speed, not the §13 person check' }),
        contentType: 'application/json',
    });
});
