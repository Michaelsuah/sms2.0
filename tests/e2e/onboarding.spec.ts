// Prompt 12 (§12 Playwright, AC1, AC2, PLT-02, D6-5): onboard a school end to end in the browser. A platform preparer
// creates and submits the record; a DIFFERENT administrator approves it (D12-1); the preparer starts set-up and the
// queue worker provisions the school; the invitation arrives in Mailpit; the new School Administrator opens the
// single-use link, chooses a password, signs in with the new school code, enrols two-step login and sees the setup
// checklist. Each person uses their own browser context.
import type { Browser, Page } from '@playwright/test';
import { expectNoSeriousA11yViolations } from './support/axe';
import { expect, test } from './support/test';
import { totp } from './support/totp';

const PASSWORD = 'e2e only passphrase';

async function ready(page: Page): Promise<void> {
    await page.waitForLoadState('networkidle');
    await page.waitForFunction(() => (window as unknown as { Livewire?: unknown }).Livewire !== undefined);
}

/** Signs a platform account in and enrols its authenticator (fresh E2E database: no factor yet). */
async function platformPerson(browser: Browser, email: string): Promise<Page> {
    const page = await (await browser.newContext()).newPage();
    await page.goto('/platform/login');
    await ready(page);
    await page.getByLabel('Email address').fill(email);
    await page.getByLabel('Password').fill(PASSWORD);
    await page.getByRole('button', { name: 'Sign in' }).click();
    await expect(page).toHaveURL(/\/platform\/mfa\/enrol$/);
    await ready(page);
    const key = (await page.getByTestId('manual-key').innerText()).replace(/\s/g, '');
    await page.getByLabel('6-digit code from the app').fill(totp(key));
    await page.getByRole('button', { name: 'Turn on two-step login' }).click();
    await page.getByRole('button', { name: /I have saved my codes/ }).click();
    await expect(page).toHaveURL(/\/platform$/);

    return page;
}

async function confirm(page: Page, button: string, yes: string): Promise<void> {
    await page.getByRole('button', { name: button, exact: true }).click();
    await page.getByRole('dialog').getByRole('button', { name: yes }).click();
}

test('onboard a school end to end, then the new School Administrator activates, enrols MFA and sees the checklist', async ({ browser, request }, testInfo) => {
    test.setTimeout(240_000);
    const run = `${testInfo.project.name}.r${testInfo.retry}`;
    const schoolName = `E2E Demo Mission School ${testInfo.project.name === 'mobile' ? 'M' : 'D'}${testInfo.retry}`;
    const adminEmail = `new.admin.${run}@e2e.test`;

    // 1. The preparer creates the record and sends it for approval.
    const maker = await platformPerson(browser, `onboarding.${run}@e2e.test`);
    await maker.goto('/platform/onboarding/new');
    await ready(maker);
    await expectNoSeriousA11yViolations(maker, testInfo);
    await maker.getByLabel('Official school name').fill(schoolName);
    await maker.getByLabel('School category').selectOption({ label: 'Mission' });
    await maker.getByLabel('County').selectOption({ label: '01 E2E County' });
    await expect(maker.getByLabel('District').locator('option', { hasText: '01001 E2E District' })).toHaveCount(1);
    await maker.getByLabel('District').selectOption({ label: '01001 E2E District' });
    await maker.getByLabel('Primary').check();
    await maker.getByLabel('Address or community').fill('Old Road community, Gbarnga');
    await maker.getByLabel('Estimated enrolment').fill('350');
    await maker.getByLabel('Operating currency').selectOption({ label: 'Liberian dollars (LRD)' });
    await maker.getByLabel("Principal's full name").fill('Musu Kollie');
    await maker.getByLabel("Principal's phone").fill('+231 770 000 001');
    await maker.getByRole('textbox', { name: 'Full name (required)', exact: true }).fill('Varney Flomo');
    await maker.getByRole('textbox', { name: 'Email (required)', exact: true }).fill(adminEmail);
    await maker.getByRole('button', { name: 'Save draft' }).click();
    await expect(maker).toHaveURL(/\/platform\/onboarding\/ONB-[A-Z0-9]{8}$/);
    const recordUrl = new URL(maker.url()).pathname;
    await ready(maker);
    await expectNoSeriousA11yViolations(maker, testInfo);
    await confirm(maker, 'Send for approval', 'Yes, send it');
    await expect(maker.locator('[data-onboarding-status="submitted"]')).toBeVisible();
    // AC1: the preparer cannot approve their own record.
    await expect(maker.locator('[data-other-approver]')).toBeVisible();

    // 2. A different administrator approves it.
    const checker = await platformPerson(browser, `approver.${run}@e2e.test`);
    await checker.goto(recordUrl);
    await ready(checker);
    await confirm(checker, 'Approve', 'Yes, approve');
    await expect(checker.locator('[data-onboarding-status="approved"]')).toBeVisible();

    // 3. The preparer (who also holds tenant.provision) starts set-up; the queue worker provisions the school.
    await maker.reload();
    await ready(maker);
    await confirm(maker, 'Set up the school', 'Yes, set it up');
    await expect(maker.getByText('Set-up: Set up (some steps open later)')).toBeVisible({ timeout: 150_000 });
    // Prompt 15 wired the academic-structure hook (P12-F4, D15-3): the step is done with an empty default (Q-027).
    await expect(maker.locator('[data-step="academic_structure"][data-step-status="done"]')).toBeVisible();
    await expect(maker.locator('[data-step="sms_allocation"][data-step-status="pending_hook"]')).toBeVisible();
    const code = (await maker.locator('[data-school-code]').innerText()).replace(/\D/g, '');
    expect(code).toMatch(/^01001\d{3}$/);

    // 4. The invitation is in Mailpit. Since Prompt 18 the applicant also gets the application status emails at the same
    // address (the onboarding notices go through the Notification Engine), so the invitation is found by its subject.
    const mailpit = process.env.MAILPIT_URL ?? 'http://mailpit:8025';
    let link = '';
    await expect.poll(async () => {
        const found = await (await request.get(`${mailpit}/api/v1/search`, { params: { query: `to:"${adminEmail}" subject:"Your AfroLandTech SMS invitation"` } })).json();
        if (!found.messages?.length) return '';
        const message = await (await request.get(`${mailpit}/api/v1/message/${found.messages[0].ID}`)).json();
        link = (String(message.Text).match(/\/school\/activate\/\d{8}\/[A-Za-z0-9]{48}/) ?? [''])[0];
        return link;
    }, { timeout: 30_000 }).not.toBe('');

    // 5. The new School Administrator activates the account, signs in with the school code and must enrol MFA.
    const admin = await (await browser.newContext()).newPage();
    await admin.goto(link);
    await ready(admin);
    await expectNoSeriousA11yViolations(admin, testInfo);
    await admin.getByLabel('Choose a password').fill('kakata market road 2026');
    await admin.getByLabel('Type the password again').fill('kakata market road 2026');
    await admin.getByRole('button', { name: 'Save password and continue' }).click();
    await expect(admin).toHaveURL(/\/school\/login$/);
    await ready(admin);
    await admin.getByLabel('School code').fill(code);
    await admin.getByLabel('Username or email').fill(adminEmail);
    await admin.getByLabel('Password').fill('kakata market road 2026');
    await admin.getByRole('button', { name: 'Sign in' }).click();
    await expect(admin).toHaveURL(/\/school\/mfa\/enrol$/);
    await expect(admin.getByText('Your role needs two-step login')).toBeVisible();
    await ready(admin);
    const key = (await admin.getByTestId('manual-key').innerText()).replace(/\s/g, '');
    await admin.getByLabel('6-digit code from the app').fill(totp(key));
    await admin.getByRole('button', { name: 'Turn on two-step login' }).click();
    await admin.getByRole('button', { name: /I have saved my codes/ }).click();
    await expect(admin).toHaveURL(/\/school$/);
    await ready(admin);
    await expect(admin.getByText('Getting your school ready')).toBeVisible();
    await expect(admin.getByText('0 of 7 steps done')).toBeVisible();

    // The single-use link no longer works.
    await admin.goto(link);
    await expect(admin.getByTestId('activation-invalid')).toBeVisible();
});
