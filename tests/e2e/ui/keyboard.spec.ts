// Prompt 09 AC4 (§30.5 keyboard navigation, visible focus): the modal traps focus and gives it back; the data table
// rows move with the arrow keys; tabs follow the WAI-ARIA pattern; the dropdown and the confirmation close with Escape.
import type { Page } from '@playwright/test';
import { expect, test } from '../support/test';

async function gallery(page: Page): Promise<void> {
    await page.goto('/dev/components');
    await page.waitForLoadState('networkidle');
    await page.waitForFunction(() => (window as unknown as { Livewire?: unknown }).Livewire !== undefined);
}

test('AC4: the modal traps focus while open, closes with Escape and returns focus to the opener', async ({ page }) => {
    await gallery(page);
    const opener = page.locator('[data-open-modal]');
    await opener.focus();
    await page.keyboard.press('Enter');

    const dialog = page.getByRole('dialog', { name: 'Add a class' });
    await expect(dialog).toBeVisible();
    await expect.poll(() => dialog.evaluate((d) => d.contains(document.activeElement))).toBe(true);

    // Tab and Shift+Tab never leave the dialog.
    for (let i = 0; i < 8; i++) {
        await page.keyboard.press('Tab');
        expect(await dialog.evaluate((d) => d.contains(document.activeElement))).toBe(true);
    }
    for (let i = 0; i < 4; i++) {
        await page.keyboard.press('Shift+Tab');
        expect(await dialog.evaluate((d) => d.contains(document.activeElement))).toBe(true);
    }

    await page.keyboard.press('Escape');
    await expect(dialog).toBeHidden();
    await expect(opener).toBeFocused();
});

test('AC4: data table rows move with ArrowDown, ArrowUp, Home and End (roving focus)', { tag: '@desktop' }, async ({ page }) => {
    await gallery(page);
    const rows = page.locator('[data-table="school"] table [data-table-row]');
    await expect(rows).toHaveCount(15);

    await rows.first().focus();
    await page.keyboard.press('ArrowDown');
    await expect(rows.nth(1)).toBeFocused();
    await expect(rows.nth(1)).toHaveAttribute('tabindex', '0');
    await expect(rows.first()).toHaveAttribute('tabindex', '-1');
    await page.keyboard.press('End');
    await expect(rows.last()).toBeFocused();
    await page.keyboard.press('Home');
    await expect(rows.first()).toBeFocused();
    await page.keyboard.press('ArrowUp');
    await expect(rows.first()).toBeFocused();
});

test('AC4: sortable headers and search work from the keyboard', { tag: '@desktop' }, async ({ page }) => {
    await gallery(page);
    const sort = page.locator('[data-table="school"] [data-sort="students"]');
    await sort.focus();
    await page.keyboard.press('Enter');
    await expect(page.locator('[data-table="school"] th[aria-sort="ascending"]')).toHaveCount(1);

    await page.locator('[data-table-search]').fill('Gbarnga');
    await expect(page.locator('[data-table="school"] table [data-table-row]')).not.toHaveCount(15);
});

test('AC4: tabs switch with the arrow keys and only the selected tab is in the Tab order', async ({ page }) => {
    await gallery(page);
    const tabs = page.getByRole('tablist', { name: 'Student record' }).getByRole('tab');
    await tabs.first().focus();
    await page.keyboard.press('ArrowRight');
    await expect(tabs.nth(1)).toBeFocused();
    await expect(tabs.nth(1)).toHaveAttribute('aria-selected', 'true');
    await expect(tabs.first()).toHaveAttribute('tabindex', '-1');
    await expect(page.getByText('Present 58 of 60 days this period.')).toBeVisible();
});

test('AC4: the dropdown closes with Escape and focus returns to its button', async ({ page }) => {
    await gallery(page);
    const trigger = page.locator('[data-gallery="dropdown"] button').first();
    await trigger.focus();
    await page.keyboard.press('Enter');
    await expect(trigger).toHaveAttribute('aria-expanded', 'true');
    await page.keyboard.press('Escape');
    await expect(trigger).toHaveAttribute('aria-expanded', 'false');
    await expect(trigger).toBeFocused();
});

test('the confirmation states what will happen, focuses Cancel for a destructive action, and Escape does nothing', async ({ page }) => {
    await gallery(page);
    await page.locator('[data-gallery="confirm"]').click();
    const dialog = page.getByRole('dialog');
    await expect(dialog).toContainText('Grade 10C will be deleted');
    await expect(page.getByRole('button', { name: 'Cancel' })).toBeFocused();
    await page.keyboard.press('Escape');
    await expect(dialog).toBeHidden();
});

test('toasts appear as live messages and can be dismissed', async ({ page }) => {
    await gallery(page);
    await page.locator('[data-toast-demo="success"]').click();
    const toast = page.locator('[data-toast="success"]');
    await expect(toast).toContainText('The class list was saved.');
    await expect(toast).toHaveAttribute('role', 'status');
    await page.locator('[data-toast-demo="error"]').click();
    await expect(page.locator('[data-toast="error"]')).toHaveAttribute('role', 'alert');
    await toast.getByRole('button', { name: 'Dismiss message' }).click();
    await expect(toast).toHaveCount(0);
});

test('phones sort with a labelled select and see cards instead of the table', { tag: '@mobile' }, async ({ page }) => {
    await gallery(page);
    await expect(page.locator('[data-table="school"] table')).toBeHidden();
    const sort = page.getByLabel('Sort by');
    await sort.selectOption('students:desc');
    await expect(page.locator('[data-table-cards] li').first()).toContainText('1,008');
});
