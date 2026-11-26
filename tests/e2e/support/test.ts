// Shared Playwright test object. Every spec imports `test` and `expect` from here, not from @playwright/test,
// so the mobile project's network throttling is always applied.
import { test as base, expect } from '@playwright/test';

export type NetworkProfile = 'none' | '3g';

/**
 * Throttling values of the Chrome DevTools "Fast 3G" preset (562.5 ms latency, 1.6 Mbit/s down, 750 kbit/s up).
 * This is a repeatable test profile for low-bandwidth behaviour (§24.1), not a measurement of Liberian networks.
 */
export const FAST_3G = {
    offline: false,
    latency: 562.5,
    downloadThroughput: (1.6 * 1024 * 1024) / 8,
    uploadThroughput: (750 * 1024) / 8,
} as const;

export const test = base.extend<{ network: NetworkProfile }>({
    network: ['none', { option: true }],
    page: async ({ page, network, browserName }, use) => {
        if (network === '3g') {
            if (browserName !== 'chromium') {
                throw new Error('3G throttling uses the Chrome DevTools Protocol and needs Chromium.');
            }
            const cdp = await page.context().newCDPSession(page);
            await cdp.send('Network.enable');
            await cdp.send('Network.emulateNetworkConditions', FAST_3G);
        }
        await use(page);
    },
});

export { expect };
