// Prompt 09 security review SEC9-01 and code review S9: the confirmation dialog shows school-entered text as text
// (never HTML), and a failed Livewire request shows a plain-language toast instead of an error frame.
import type { Page } from '@playwright/test';
import { expect, test } from '../support/test';

async function gallery(page: Page): Promise<void> {
    await page.goto('/dev/components');
    await page.waitForLoadState('networkidle');
    await page.waitForFunction(() => (window as unknown as { Livewire?: unknown }).Livewire !== undefined);
}

test('SEC9-01: an HTML payload in a confirmation title or button never runs', async ({ page }) => {
    await gallery(page);
    const payload = '<img src=x onerror="window.__xss=1">';
    void page.evaluate((p) => (window as unknown as { altAsk: (o: object) => Promise<boolean> }).altAsk({
        title: `Delete ${p}?`, text: p, confirmText: `Yes ${p}`, cancelText: `No ${p}`, danger: true,
    }), payload);

    const dialog = page.getByRole('dialog');
    await expect(dialog).toContainText(`Delete ${payload}?`);
    // SweetAlert2's template always holds one hidden <img class="swal2-image">; no other image may appear.
    await expect(dialog.locator('img:not(.swal2-image)')).toHaveCount(0);
    await expect(dialog.locator('img.swal2-image')).toBeHidden();
    await expect(page.getByRole('button', { name: `No ${payload}` })).toBeVisible();
    expect(await page.evaluate(() => (window as unknown as { __xss?: number }).__xss)).toBeUndefined();
    await page.keyboard.press('Escape');
});

for (const [status, title] of [[403, 'Not allowed'], [419, 'Page expired'], [500, 'Something went wrong']] as const) {
    test(`S9: a failed Livewire request (${status}) shows a plain-language toast, not an error frame`, async ({ page }) => {
        await gallery(page);
        await page.route('**/livewire*/update', (route) => route.fulfill({
            status, contentType: 'text/html',
            body: status === 500 ? '<html><body><p>Reference number: <strong>ERR-ABCDEFGHJK</strong></p></body></html>' : '<html><body>no</body></html>',
        }));
        await page.locator('[data-table-search]').fill('Gbarnga');

        const toast = page.locator('[data-toast="error"]');
        await expect(toast).toContainText(title);
        await expect(toast).toHaveAttribute('role', 'alert');
        if (status === 500) await expect(toast).toContainText('ERR-ABCDEFGHJK');
        await expect(page.locator('#livewire-error')).toHaveCount(0);
        await expect(page.locator('iframe')).toHaveCount(0);
    });
}
