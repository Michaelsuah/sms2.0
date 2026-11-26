// Writes docs/evidence/latest/playwright/summary.txt: one line per test and project plus totals. This small text
// file is what scripts/evidence.sh copies into the evidence folder; the HTML report stays out of git.
// Every test is listed with its final outcome (passed, flaky, failed, skipped), taken from the whole suite at the
// end of the run, so a skipped or retried test can never drop out of the summary (code review S-3).
import { mkdirSync, writeFileSync } from 'node:fs';
import { dirname } from 'node:path';
import type { FullResult, Reporter, Suite, TestCase } from '@playwright/test/reporter';

function finalStatus(test: TestCase): string {
    const outcome = test.outcome();
    if (outcome === 'expected') return test.results.at(-1)?.status === 'skipped' ? 'skipped' : 'passed';
    if (outcome === 'unexpected') return test.results.at(-1)?.status ?? 'failed';
    return outcome; // 'flaky' or 'skipped'
}

export default class SummaryReporter implements Reporter {
    private root?: Suite;

    constructor(private readonly options: { outputFile: string }) {}

    onBegin(_config: unknown, suite: Suite): void {
        this.root = suite;
    }

    onEnd(result: FullResult): void {
        const counts: Record<string, number> = {};
        const lines = (this.root?.allTests() ?? []).map((test) => {
            const status = finalStatus(test);
            counts[status] = (counts[status] ?? 0) + 1;
            const duration = test.results.reduce((total, r) => total + r.duration, 0);
            const attempts = test.results.length > 1 ? `, ${test.results.length} attempts` : '';
            return `${status.padEnd(8)} [${test.parent.project()?.name ?? '?'}] ${test.titlePath().slice(2).join(' › ')} (${duration} ms${attempts})`;
        });
        const totals = Object.entries(counts).map(([k, v]) => `${k}: ${v}`).join(', ');
        const body = [`Playwright run: ${result.status} at ${new Date().toISOString()} (${Math.round(result.duration)} ms)`, `Totals: ${totals || 'no tests'}`, '', ...lines, ''].join('\n');
        mkdirSync(dirname(this.options.outputFile), { recursive: true });
        writeFileSync(this.options.outputFile, body);
    }
}
