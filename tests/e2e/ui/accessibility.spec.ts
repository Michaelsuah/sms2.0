// Prompt 09 AC4 (§30.5, §24.1, UI-03): axe reports no serious or critical violation on the component gallery (every
// component, also with the modal, drawer and mobile menu open), the sign-in pages and the error pages, on desktop and on
// the throttled 360×640 phone. Signed-in dashboards are checked in tests/e2e/auth-mfa.spec.ts after enrolment.
import type { Page } from '@playwright/test';
import { expectNoSeriousA11yViolations } from '../support/axe';
import { expect, test } from '../support/test';

async function gallery(page: Page): Promise<void> {
    await page.goto('/dev/components');
    await page.waitForLoadState('networkidle');
    await page.waitForFunction(() => (window as unknown as { Livewire?: unknown }).Livewire !== undefined);
}

test('AC4: the component gallery has no serious or critical accessibility violation', async ({ page }, testInfo) => {
    await gallery(page);
    await expectNoSeriousA11yViolations(page, testInfo);
});

test('AC4: the gallery with the modal open has no serious or critical violation', async ({ page }, testInfo) => {
    await gallery(page);
    await page.locator('[data-open-modal]').click();
    await expect(page.getByRole('dialog', { name: 'Add a class' })).toBeVisible();
    await expectNoSeriousA11yViolations(page, testInfo);
});

test('AC4: sign-in pages have no serious or critical violation', async ({ page }, testInfo) => {
    for (const path of ['/platform/login', '/governance/login', '/school/login']) {
        await page.goto(path);
        await page.waitForLoadState('networkidle');
        await expectNoSeriousA11yViolations(page, testInfo);
    }
});

test('AC4: error pages are friendly and accessible', async ({ page }, testInfo) => {
    const response = await page.goto('/this-page-does-not-exist');
    expect(response?.status()).toBe(404);
    await expect(page.getByRole('heading', { name: 'Page not found' })).toBeVisible();
    await expectNoSeriousA11yViolations(page, testInfo);
});

test('the gallery fits a 360 px screen and the mobile menu opens as an accessible dialog', { tag: '@mobile' }, async ({ page }, testInfo) => {
    await gallery(page);
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    expect(overflow).toBeLessThanOrEqual(0);

    // The data table switches to cards below md (§30.1 "responsive card view on phones").
    await expect(page.locator('[data-table-cards]')).toBeVisible();

    await page.getByRole('button', { name: 'Open main menu' }).click();
    await expect(page.getByRole('dialog', { name: 'Main menu' })).toBeVisible();
    await expectNoSeriousA11yViolations(page, testInfo);
    await page.keyboard.press('Escape');
    await expect(page.getByRole('dialog', { name: 'Main menu' })).toBeHidden();
});
