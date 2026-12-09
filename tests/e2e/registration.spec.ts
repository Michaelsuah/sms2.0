// Prompt 16 (§10.2.2 B/C, §10.2.3, §30.3, §30.5; LID-02, LID-03, STU-01, STU-02): the registrar's registration journey
// in a real browser, on desktop and on the throttled 360 px phone. A Registrar enters a new learner and a guardian,
// runs the identity check, registers, and sees both IDs; then opens the record. axe runs on every screen of the
// journey. Names are fictitious and differ per run, so the two projects never become possible matches of each other.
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
    // The Registrar is not a D-61 role, so two-step login is offered, not forced: home is reached directly unless the
    // school has made it mandatory for every staff account.
    await expect(page).toHaveURL(/\/school(\/mfa\/enrol)?$/);
    if (!/\/mfa\/enrol$/.test(page.url())) {
        return;
    }
    await ready(page);
    const key = (await page.getByTestId('manual-key').innerText()).replace(/\s/g, '');
    await page.getByLabel('6-digit code from the app').fill(totp(key));
    await page.getByRole('button', { name: 'Turn on two-step login' }).click();
    await page.getByRole('button', { name: /I have saved my codes/ }).click();
    await expect(page).toHaveURL(/\/school$/);
}

test('registrar: registers a new learner with a guardian and receives the Learner ID and Student ID', async ({ page }, testInfo) => {
    test.setTimeout(300_000);
    const run = `${testInfo.project.name}-r${testInfo.retry}`;
    // Distinct, fictitious learner per run (letters only in names; a different birth date per project and retry).
    const suffix = testInfo.project.name === 'mobile' ? 'Mob' : 'Desk';
    const firstName = `Comfort${suffix}${'ABCD'[testInfo.retry] ?? 'Z'}`;
    const birthDate = testInfo.project.name === 'mobile' ? `2015-04-1${testInfo.retry}` : `2014-03-1${testInfo.retry}`;

    await signIn(page, `registrar-${run}`);

    // 1. Details: the learner and the main contact.
    await page.goto('/school/students/register');
    await ready(page);
    await expect(page.getByText('There is no age limit')).toBeVisible();
    await expectNoSeriousA11yViolations(page, testInfo);
    await page.locator('[name="first_name"]').fill(firstName);
    await page.locator('[name="last_name"]').fill('Kollie');
    await page.locator('[name="date_of_birth"]').fill(birthDate);
    await page.locator('[name="admitted_on"]').fill('2026-09-01');
    await page.locator('[name="guardians.0.first_name"]').fill('Musu');
    await page.locator('[name="guardians.0.last_name"]').fill('Kollie');
    await page.locator('[name="guardians.0.phone"]').fill('0777 000 111');
    await page.locator('[name="guardians.0.relationship"]').selectOption('mother');
    await page.getByRole('button', { name: 'Check identity' }).click();

    // 2. The identity check: a new learner here (another run's learner would only ever be a POSSIBLE match).
    await expect(page.locator('[data-candidates]')).toBeVisible();
    await expectNoSeriousA11yViolations(page, testInfo);
    if (await page.getByText('Possible matches in the network').isVisible()) {
        await page.getByRole('radio', { name: /new learner/i }).check();
        await page.getByLabel('I checked the possible matches. None of them is this learner.').check();
    }
    await page.getByRole('button', { name: 'Register the learner' }).click();

    // 3. Done: both IDs in their formats.
    const done = page.locator('[data-step="done"]');
    await expect(done).toBeVisible();
    await expect(done.locator('[data-learner-id]')).toHaveText(/^ALT-\d{4}-\d{8}$/);
    await expect(done.locator('[data-student-id]')).toHaveText(/^01-01-0001-26-\d{4,6}$/);
    await expectNoSeriousA11yViolations(page, testInfo);
    const studentId = (await done.locator('[data-student-id]').innerText()).trim();

    // 4. The record: the IDs, the guardian, the status history.
    await page.getByRole('link', { name: 'Open the record' }).click();
    await expect(page).toHaveURL(/\/school\/students\/[0-9a-z]{26}$/i);
    await ready(page);
    await expect(page.getByText(studentId).first()).toBeVisible();
    await expect(page.getByText('Musu Kollie').first()).toBeVisible();
    await expectNoSeriousA11yViolations(page, testInfo);
});
