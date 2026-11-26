// Writes docs/evidence/latest/playwright/summary.txt: one line per test and project plus totals. This small text
// file is what scripts/evidence.sh copies into the evidence folder; the HTML report stays out of git.
import { mkdirSync, writeFileSync } from 'node:fs';
import { dirname } from 'node:path';
import type { FullResult, Reporter, TestCase, TestResult } from '@playwright/test/reporter';

export default class SummaryReporter implements Reporter {
    private readonly lines: string[] = [];
    private readonly counts: Record<string, number> = {};

    constructor(private readonly options: { outputFile: string }) {}

    onTestEnd(test: TestCase, result: TestResult): void {
        const project = test.parent.project()?.name ?? '?';
        const status = test.outcome() === 'flaky' ? 'flaky' : result.status;
        if (result.retry === test.retries || result.status === 'passed') {
            this.counts[status] = (this.counts[status] ?? 0) + 1;
            this.lines.push(`${status.padEnd(8)} [${project}] ${test.titlePath().slice(2).join(' › ')} (${result.duration} ms)`);
        }
    }

    onEnd(result: FullResult): void {
        const totals = Object.entries(this.counts).map(([k, v]) => `${k}: ${v}`).join(', ');
        const body = [`Playwright run: ${result.status} at ${new Date().toISOString()} (${Math.round(result.duration)} ms)`, `Totals: ${totals || 'no tests'}`, '', ...this.lines, ''].join('\n');
        mkdirSync(dirname(this.options.outputFile), { recursive: true });
        writeFileSync(this.options.outputFile, body);
    }
}
