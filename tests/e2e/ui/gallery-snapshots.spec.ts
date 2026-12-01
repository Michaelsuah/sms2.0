// Prompt 09 §12: visual snapshots of the component gallery at desktop (1280) and phone (360) widths. Baselines live in
// tests/e2e/__snapshots__ and are refreshed with `make e2e-update-snapshots` after an intended visual change.
import { expect, test } from '../support/test';

test('the component gallery looks as approved', async ({ page }) => {
    await page.goto('/dev/components');
    await page.waitForLoadState('networkidle');
    await page.waitForFunction(() => (window as unknown as { Livewire?: unknown }).Livewire !== undefined);
    await expect(page.locator('[data-gallery="table"] [data-table]')).toBeVisible();

    await expect(page).toHaveScreenshot('gallery.png', { fullPage: true });
});
