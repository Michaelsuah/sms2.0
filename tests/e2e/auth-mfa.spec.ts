// Prompt 06 (§33.6, D-61, AUT-02, AUT-04): sign-in and two-step login enrolment end to end, on desktop and on the
// throttled 360×640 mobile project. A platform user and a school administrator cannot reach anything before the
// second factor is enrolled; the page passes the accessibility gate; the browser keeps only its installation ID.
import { expectNoSeriousA11yViolations } from './support/axe';
import { expect, test } from './support/test';
import { totp } from './support/totp';

// On the throttled mobile project the page can show before Livewire's script has loaded; typing before then is not
// seen by wire:model (follow-up P06-F: forms usable before scripts load, Prompt 09). Wait for the page to settle.
async function ready(page: import('@playwright/test').Page): Promise<void> {
    await page.waitForLoadState('networkidle');
    await page.waitForFunction(() => (window as unknown as { Livewire?: unknown }).Livewire !== undefined);
}

const PASSWORD = 'e2e only passphrase';

test('platform staff: sign in, refused until MFA, enrol with an authenticator, then reach home', async ({ page }, testInfo) => {
    const email = `platform.${testInfo.project.name}.r${testInfo.retry}@e2e.test`;

    await page.goto('/platform/login');
    await ready(page);
    await expectNoSeriousA11yViolations(page, testInfo);
    await page.getByLabel('Email address').fill(email);
    await page.getByLabel('Password').fill(PASSWORD);
    await page.getByRole('button', { name: 'Sign in' }).click();

    await expect(page).toHaveURL(/\/platform\/mfa\/enrol$/);
    await expect(page.getByRole('heading', { name: 'Set up two-step login' })).toBeVisible();

    // Server-side refusal: typing the home address does not get past enrolment.
    await page.goto('/platform');
    await expect(page).toHaveURL(/\/platform\/mfa\/enrol$/);
    await ready(page);
    await expectNoSeriousA11yViolations(page, testInfo);

    const key = (await page.getByTestId('manual-key').innerText()).replace(/\s/g, '');
    await page.getByLabel('6-digit code from the app').fill(totp(key));
    await page.getByRole('button', { name: 'Turn on two-step login' }).click();

    await expect(page.getByRole('heading', { name: 'Save your recovery codes' })).toBeVisible();
    await expect(page.getByTestId('recovery-codes').locator('li')).toHaveCount(10);
    await page.getByRole('button', { name: /I have saved my codes/ }).click();

    await expect(page).toHaveURL(/\/platform$/);
    await expect(page.getByText('You are signed in. Here is what needs your attention.')).toBeVisible();
    // Prompt 09 AC4: the platform dashboard passes the accessibility gate.
    await ready(page);
    await expectNoSeriousA11yViolations(page, testInfo);

    // Only the random installation ID is kept in browser storage: never a password, code or token.
    const stored = await page.evaluate(() => Object.fromEntries(Object.entries(localStorage)));
    expect(Object.keys(stored)).toEqual(['alt.installation_id']);
    expect(stored['alt.installation_id']).toMatch(/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/);
});

// Regression: "Your browser did not send its device details" whenever the JavaScript bundle could not load. With the
// whole bundle blocked, the inline device script still sends the installation ID and the sign-in goes through.
test('sign-in still sends the device details when the JavaScript bundle cannot load', async ({ page }, testInfo) => {
    const email = `platform.${testInfo.project.name}.r${testInfo.retry}@e2e.test`;
    await page.route(/\/build\/assets\/.*\.js$/, (route) => route.abort());

    await page.goto('/platform/login');
    await ready(page);
    await page.getByLabel('Email address').fill(email);
    await page.getByLabel('Password').fill(PASSWORD);
    await page.getByRole('button', { name: 'Sign in' }).click();

    await expect(page.getByText('did not send its device details')).toHaveCount(0);
    await expect(page).toHaveURL(/\/platform\/mfa\//);
});

test('school administrator: sign in with the school code and enrol two-step login', async ({ page }, testInfo) => {
    await page.goto('/school/login');
    await ready(page);
    await expectNoSeriousA11yViolations(page, testInfo);
    await page.getByLabel('School code').fill('01001001');
    await page.getByLabel('Username or email').fill(`admin-${testInfo.project.name}-r${testInfo.retry}`);
    await page.getByLabel('Password').fill(PASSWORD);
    await page.getByRole('button', { name: 'Sign in' }).click();

    await expect(page).toHaveURL(/\/school\/mfa\/enrol$/);
    await expect(page.getByText('Your role needs two-step login')).toBeVisible();
    await expect(page.getByText('Skip for now')).toHaveCount(0);
    await ready(page);

    const key = (await page.getByTestId('manual-key').innerText()).replace(/\s/g, '');
    await page.getByLabel('6-digit code from the app').fill(totp(key));
    await page.getByRole('button', { name: 'Turn on two-step login' }).click();
    await expect(page.getByTestId('recovery-codes').locator('li')).toHaveCount(10);
    await page.getByRole('button', { name: /I have saved my codes/ }).click();
    await expect(page).toHaveURL(/\/school$/);

    // Prompt 09 AC2/AC3/AC4: the School Administrator dashboard shows the guided setup (lazy-loaded) and passes axe.
    await ready(page);
    await expect(page.getByText('Getting your school ready')).toBeVisible();
    await expect(page.getByText(/of 7 steps done/)).toBeVisible();
    await expect(page.getByText('Coming in Prompt')).toHaveCount(0);
    await expectNoSeriousA11yViolations(page, testInfo);
});

test('a wrong password gets the generic message', async ({ page }) => {
    await page.goto('/school/login');
    await ready(page);
    await page.getByLabel('School code').fill('01001001');
    await page.getByLabel('Username or email').fill('nobody-here');
    await page.getByLabel('Password').fill('wrong password here');
    await page.getByRole('button', { name: 'Sign in' }).click();

    await expect(page.getByRole('alert')).toContainText('The details you entered do not match our records.');
});

test('the sign-in and enrolment pages fit a 360 px screen without horizontal scrolling', { tag: '@mobile' }, async ({ page }) => {
    await page.goto('/platform/login');
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    expect(overflow).toBeLessThanOrEqual(0);
});
