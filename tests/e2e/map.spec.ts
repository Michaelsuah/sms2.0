// Prompt 14 (§8.8.4, §8.8.5, §24.1, §30.5, MAP-02–MAP-04): the School Network Map in a real browser, on desktop and on
// the throttled 360 px phone. The base map comes from the self-hosted tile server with the generated test fixture
// release (make e2e). Checks: the OpenStreetMap attribution is visible; MapLibre is downloaded only on map pages; the
// list is usable within the low-bandwidth budget; when the tile service fails the map says "Map unavailable" while the
// list and typed coordinates keep working.
import type { Page, Request } from '@playwright/test';
import { expectNoSeriousA11yViolations } from './support/axe';
import { expect, test } from './support/test';
import { totp } from './support/totp';

const PASSWORD = 'e2e only passphrase';
// Low-bandwidth budget for the list on Fast 3G (IMPL-REC, ADR 0019): a test threshold, not a network measurement.
const LIST_BUDGET_MS = 20_000;

async function ready(page: Page): Promise<void> {
    await page.waitForLoadState('networkidle');
    await page.waitForFunction(() => (window as unknown as { Livewire?: unknown }).Livewire !== undefined);
}

async function signIn(page: Page, email: string): Promise<void> {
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
}

const isMapLibre = (r: Request): boolean => /maplibre/i.test(r.url());

test('School Network Map: attribution, MapLibre only on map pages, list within budget, and tile failure', async ({ page }, testInfo) => {
    test.setTimeout(240_000);
    const requests: Request[] = [];
    const consoleErrors: string[] = [];
    page.on('request', (r) => requests.push(r));
    page.on('console', (m) => { if (m.type() === 'error') consoleErrors.push(m.text()); });

    await signIn(page, `map.${testInfo.project.name}.r${testInfo.retry}@e2e.test`);

    // 1. A page without a map never downloads MapLibre (low-end phones, §8.8.4).
    await page.goto('/platform/console');
    await ready(page);
    expect(requests.filter(isMapLibre)).toHaveLength(0);

    // 2. The map page: the list is usable within the budget, then the map loads with the visible attribution.
    const started = Date.now();
    await page.goto('/platform/map');
    await expect(page.getByRole('cell', { name: /E2E Mapped Academy/ })).toBeVisible({ timeout: LIST_BUDGET_MS });
    const listMs = Date.now() - started;
    await expect(page.locator('.maplibregl-ctrl-attrib')).toContainText('© OpenStreetMap contributors', { timeout: 60_000 });
    await expect(page.locator('[data-map-unavailable]')).toBeHidden();
    expect(requests.filter(isMapLibre).length).toBeGreaterThan(0);
    // The tile worker is served and starts: without it MapLibre shows the controls but draws no tiles.
    expect(requests.some((r) => /maplibre-gl-worker-[\w-]+\.js$/.test(r.url()) && r.url().length > 0)).toBe(true);
    expect(consoleErrors.filter((e) => /Worker failed|Failed to fetch worker/i.test(e))).toEqual([]);
    await ready(page);
    await expectNoSeriousA11yViolations(page, testInfo);
    await testInfo.attach('map-timings.json', { body: JSON.stringify({ project: testInfo.project.name, listVisibleMs: listMs }), contentType: 'application/json' });

    // 3. The tile service fails: "Map unavailable", the list still works.
    await page.route('**/tiles/**', (route) => route.abort('connectionrefused'));
    await page.reload();
    await expect(page.locator('[data-school-map] [data-map-unavailable]')).toBeVisible({ timeout: 30_000 });
    await expect(page.getByText('Map unavailable').first()).toBeVisible();
    await expect(page.getByRole('cell', { name: /E2E Mapped Academy/ })).toBeVisible();
    await page.getByLabel('Search by name or code').fill('Mapped');
    await expect(page.getByRole('cell', { name: /E2E Mapped Academy/ })).toBeVisible();

    // 4. ... and the onboarding form still takes typed coordinates; its map says it is unavailable.
    await page.goto('/platform/onboarding/new');
    await ready(page);
    await page.getByRole('button', { name: 'Place a pin on the map' }).click();
    await expect(page.locator('[data-location-picker] [data-map-unavailable]')).toBeVisible({ timeout: 30_000 });
    await page.getByLabel('Latitude').fill('6.995600');
    await page.getByLabel('Longitude').fill('-9.472100');
    await expect(page.getByText('How it was taken:')).toContainText('typed');
});
