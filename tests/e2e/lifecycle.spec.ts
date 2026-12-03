// Prompt 13 (§12 Playwright; OFF-01, OFF-07, OFF-08): the lifecycle screens in the browser, read-only so parallel runs
// never change the shared E2E school. A platform lifecycle operator opens the school's lifecycle, exports and deletion
// screens; a School Administrator opens "Your school on AfroLandTech". Every page passes the axe gate.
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

async function enrol(page: Page, home: RegExp): Promise<void> {
    await ready(page);
    const key = (await page.getByTestId('manual-key').innerText()).replace(/\s/g, '');
    await page.getByLabel('6-digit code from the app').fill(totp(key));
    await page.getByRole('button', { name: 'Turn on two-step login' }).click();
    await page.getByRole('button', { name: /I have saved my codes/ }).click();
    await expect(page).toHaveURL(home);
}

test('platform lifecycle operator: lifecycle, exports and deletion screens', async ({ page }, testInfo) => {
    await page.goto('/platform/login');
    await ready(page);
    await page.getByLabel('Email address').fill(`lifecycle.${testInfo.project.name}.r${testInfo.retry}@e2e.test`);
    await page.getByLabel('Password').fill(PASSWORD);
    await page.getByRole('button', { name: 'Sign in' }).click();
    await expect(page).toHaveURL(/\/platform\/mfa\/enrol$/);
    await enrol(page, /\/platform$/);

    await page.goto(`/platform/console/schools/${SCHOOL}`);
    await ready(page);
    await page.getByRole('link', { name: 'Lifecycle, cancellation and deletion' }).click();
    await expect(page).toHaveURL(new RegExp(`/platform/console/schools/${SCHOOL}/lifecycle$`));
    await ready(page);
    await expect(page.getByText('120', { exact: false }).first()).toBeVisible();
    await expectNoSeriousA11yViolations(page, testInfo);

    await page.goto(`/platform/console/schools/${SCHOOL}/exports`);
    await ready(page);
    await expect(page.getByLabel('Reason (mandatory)')).toBeVisible();
    await expectNoSeriousA11yViolations(page, testInfo);

    await page.goto('/platform/console/deletions');
    await ready(page);
    await expectNoSeriousA11yViolations(page, testInfo);
});

test('school administrator: the offboarding page with the structured export', async ({ page }, testInfo) => {
    await page.goto('/school/login');
    await ready(page);
    await page.getByLabel('School code').fill(SCHOOL);
    await page.getByLabel('Username or email').fill(`offboard-${testInfo.project.name}-r${testInfo.retry}`);
    await page.getByLabel('Password').fill(PASSWORD);
    await page.getByRole('button', { name: 'Sign in' }).click();
    await expect(page).toHaveURL(/\/school\/mfa\/enrol$/);
    await enrol(page, /\/school$/);

    await page.goto('/school/offboarding');
    await ready(page);
    await expect(page.getByRole('heading', { level: 1 })).toContainText('AfroLandTech');
    await expectNoSeriousA11yViolations(page, testInfo);
});
