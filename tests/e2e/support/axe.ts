// Accessibility gate (UI-03, §24.1, §30.5): fails on any axe violation with impact "serious" or "critical".
// Minor and moderate findings are returned so a spec can attach them, but they do not fail the test yet.
import AxeBuilder from '@axe-core/playwright';
import type { Page, TestInfo } from '@playwright/test';

export const BLOCKING_IMPACTS = ['serious', 'critical'] as const;

type AxeResults = Awaited<ReturnType<AxeBuilder['analyze']>>;
type Violation = AxeResults['violations'][number];

export function blockingViolations(violations: Violation[]): Violation[] {
    return violations.filter((v) => (BLOCKING_IMPACTS as readonly string[]).includes(v.impact ?? ''));
}

export function describeViolations(violations: Violation[]): string {
    return violations
        .map((v) => `[${v.impact}] ${v.id}: ${v.help} (${v.nodes.length} element(s))\n  ${v.helpUrl}\n  ${v.nodes.map((n) => n.target.join(' ')).join('\n  ')}`)
        .join('\n');
}

/** Runs axe (WCAG 2.0–2.2 A/AA tags) on the current page and throws when a serious or critical violation is found. */
export async function expectNoSeriousA11yViolations(page: Page, testInfo?: TestInfo): Promise<AxeResults> {
    const results = await new AxeBuilder({ page })
        .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'])
        .analyze();

    if (testInfo) {
        await testInfo.attach('axe-results.json', { body: JSON.stringify(results.violations, null, 2), contentType: 'application/json' });
    }

    const blocking = blockingViolations(results.violations);
    if (blocking.length > 0) {
        throw new Error(`Serious or critical accessibility violations:\n${describeViolations(blocking)}`);
    }

    return results;
}
