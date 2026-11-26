// Browser tests (Prompt 03, UI-03, §24.1, §30.5). Runs in the pinned Playwright container of the test stack
// (`make e2e`); the image tag in compose.test.yaml must match @playwright/test in package.json.
import { defineConfig } from '@playwright/test';

const reportDir = 'docs/evidence/latest/playwright';

export default defineConfig({
    testDir: 'tests/e2e',
    outputDir: `${reportDir}/test-results`,
    fullyParallel: true,
    forbidOnly: true,
    retries: process.env.CI ? 1 : 0,
    timeout: 60_000,
    reporter: [
        ['list'],
        ['junit', { outputFile: `${reportDir}/junit.xml` }],
        ['json', { outputFile: `${reportDir}/results.json` }],
        ['html', { outputFolder: `${reportDir}/html`, open: 'never' }],
        ['./tests/e2e/support/summary-reporter.ts', { outputFile: `${reportDir}/summary.txt` }],
    ],
    use: {
        baseURL: process.env.BASE_URL ?? 'http://web:8080',
        trace: 'retain-on-failure',
        screenshot: 'only-on-failure',
        // No test may depend on the public internet (playwright-browser-testing skill).
        serviceWorkers: 'block',
    },
    projects: [
        {
            name: 'desktop-chromium',
            grepInvert: /@mobile/,
            use: { browserName: 'chromium', viewport: { width: 1280, height: 800 } },
        },
        {
            // Low-end Android phone (§24, §30.5): 360×640 with 3G throttling applied through CDP (tests/e2e/support/test.ts).
            name: 'mobile',
            use: {
                browserName: 'chromium',
                viewport: { width: 360, height: 640 },
                deviceScaleFactor: 2,
                isMobile: true,
                hasTouch: true,
                network: '3g',
            },
        },
    ],
});
