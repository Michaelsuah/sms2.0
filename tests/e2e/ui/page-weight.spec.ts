// Prompt 09 AC6 / task 7 (§24.1): the first load of a signed-in-type page (sign-in, with Livewire) uses at most 200 KB
// of gzipped JS+CSS, a public page at most 100 KB. Measured in the browser from what the page actually loads; the
// figures are attached and written to docs/evidence/latest/playwright/page-weight-<project>.json.
import { writeFileSync } from 'node:fs';
import { gzipSync } from 'node:zlib';
import type { Page } from '@playwright/test';
import { expect, test } from '../support/test';

const BUDGET = { signedIn: 200 * 1024, public: 100 * 1024 };

async function weigh(page: Page, path: string): Promise<{ total: number; files: Record<string, number> }> {
    const files: Record<string, number> = {};
    const pending: Promise<void>[] = [];
    page.on('response', (response) => {
        const type = response.request().resourceType();
        if (type !== 'script' && type !== 'stylesheet') return;
        pending.push(response.body().then((body) => { files[new URL(response.url()).pathname] = gzipSync(body, { level: 9 }).length; }).catch(() => {}));
    });
    await page.goto(path);
    await page.waitForLoadState('networkidle');
    await Promise.all(pending);

    return { total: Object.values(files).reduce((a, b) => a + b, 0), files };
}

test('AC6: page weight is within budget on first load', async ({ page }, testInfo) => {
    const signedIn = await weigh(page, '/school/login');
    const publicPage = await weigh(await page.context().newPage(), '/');
    const result = { measuredAt: new Date().toISOString(), project: testInfo.project.name, budget: BUDGET, signedIn, public: publicPage };

    await testInfo.attach('page-weight.json', { body: JSON.stringify(result, null, 2), contentType: 'application/json' });
    writeFileSync(`docs/evidence/latest/playwright/page-weight-${testInfo.project.name}.json`, JSON.stringify(result, null, 2));

    expect(signedIn.total).toBeLessThanOrEqual(BUDGET.signedIn);
    expect(publicPage.total).toBeLessThanOrEqual(BUDGET.public);
    expect(Object.keys(publicPage.files).some((f) => f.includes('livewire'))).toBe(false);
    expect(Object.keys(signedIn.files).some((f) => f.includes('sweetalert2'))).toBe(false);
});
