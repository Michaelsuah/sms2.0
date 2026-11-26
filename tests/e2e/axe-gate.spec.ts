// Negative controls for the accessibility gate: it must fail on serious/critical violations and pass clean markup.
// Uses inline HTML only (no network), so it proves the helper itself rather than any page.
import { expectNoSeriousA11yViolations } from './support/axe';
import { expect, test } from './support/test';

test('the gate fails on a critical violation (image without alternative text)', async ({ page }) => {
    await page.setContent('<!doctype html><html lang="en"><head><title>x</title></head><body><main><h1>x</h1><img src="data:image/gif;base64,R0lGODlhAQABAAAAACw="></main></body></html>');

    await expect(expectNoSeriousA11yViolations(page)).rejects.toThrow(/critical\] image-alt/);
});

test('the gate fails on a serious violation (insufficient colour contrast)', async ({ page }) => {
    await page.setContent('<!doctype html><html lang="en"><head><title>x</title></head><body><main><h1>x</h1><p style="color:#bbb;background:#fff">Low contrast text</p></main></body></html>');

    await expect(expectNoSeriousA11yViolations(page)).rejects.toThrow(/serious\] color-contrast/);
});

test('the gate passes accessible markup', async ({ page }) => {
    await page.setContent('<!doctype html><html lang="en"><head><title>x</title></head><body><main><h1>Accessible</h1><p>Readable text.</p></main></body></html>');

    await expect(expectNoSeriousA11yViolations(page)).resolves.toBeDefined();
});
