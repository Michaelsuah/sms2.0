// Smoke test (Prompt 03 task 3): the welcome page loads and has no serious or critical accessibility violation,
// on desktop and on the throttled 360×640 mobile project. Tests tagged @mobile run only in the mobile project
// (the desktop project excludes them with grepInvert), so nothing is reported as skipped.
import { expectNoSeriousA11yViolations } from './support/axe';
import { expect, test } from './support/test';

test('the welcome page loads and passes the accessibility gate', async ({ page }, testInfo) => {
    const response = await page.goto('/');

    expect(response?.status()).toBe(200);
    await expect(page).toHaveTitle(/\S/);
    await expect(page.locator('html')).toHaveAttribute('lang', /\S/);
    await expectNoSeriousA11yViolations(page, testInfo);
});

test('the welcome page fits a 360 px screen without horizontal scrolling', { tag: '@mobile' }, async ({ page }) => {
    await page.goto('/');

    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    expect(overflow).toBeLessThanOrEqual(0);
});

test('the mobile project really is throttled', { tag: '@mobile' }, async ({ page }) => {
    await page.goto('/');

    // With 562.5 ms of added latency, the first response byte cannot arrive sooner than that.
    const waited = await page.evaluate(() => {
        const [nav] = performance.getEntriesByType('navigation') as PerformanceNavigationTiming[];
        return nav.responseStart - nav.requestStart;
    });
    expect(waited).toBeGreaterThanOrEqual(500);
});
