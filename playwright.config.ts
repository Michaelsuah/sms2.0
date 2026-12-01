// Browser tests (Prompt 03, UI-03, §24.1, §30.5). Runs in the pinned Playwright container of the test stack
// (`make e2e`); the image tag in compose.test.yaml must match @playwright/test in package.json.
import { defineConfig } from '@playwright/test';

const reportDir = 'docs/evidence/latest/playwright';

export default defineConfig({
    testDir: 'tests/e2e',
    // Only spec files are tests; the baseline folder can never contribute code (SEC9-09).
    testIgnore: ['**/__snapshots__/**'],
    // Prompt 09: committed visual baselines (gallery). The folder is the only writable part of the repository in the
    // browser container only during `make e2e-update-snapshots` (compose.snapshots.yaml); refresh after an intended
    // visual change.
    snapshotPathTemplate: 'tests/e2e/__snapshots__/{testFileName}/{arg}-{projectName}{ext}',
    expect: { toHaveScreenshot: { animations: 'disabled', caret: 'hide', maxDiffPixelRatio: 0.01 } },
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
            // @desktop tests use controls that exist only from md up (table headers and rows): phones get their own tests.
            grepInvert: /@desktop/,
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
