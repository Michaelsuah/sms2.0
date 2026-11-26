<?php

declare(strict_types=1);

// Prompt 03: guards that keep the quality gates themselves from drifting or being weakened quietly
// (SEC-07, OPS-02, §18.5; protocol rule "never skip or weaken a test").

function repoFile(string $relativePath): string
{
    return (string) file_get_contents(dirname(__DIR__, 3).'/'.$relativePath);
}

/** Job names that branch protection requires (docs/engineering/branch-protection.md, between the markers). */
function requiredCheckNames(): array
{
    preg_match('/<!-- required-checks:start -->(.*?)<!-- required-checks:end -->/s', repoFile('docs/engineering/branch-protection.md'), $m);
    preg_match_all('/^\| `([^`]+)` \|/m', $m[1] ?? '', $names);

    return $names[1];
}

test('the Playwright container matches @playwright/test exactly', function () {
    $version = json_decode(repoFile('package.json'), true)['devDependencies']['@playwright/test'];

    expect($version)->toMatch('/^\d+\.\d+\.\d+$/')
        ->and(repoFile('compose.test.yaml'))->toContain("image: mcr.microsoft.com/playwright:v{$version}-noble");
});

test('scanner images are pinned to exact versions', function () {
    expect(repoFile('scripts/scanner-versions.env'))
        ->toMatch('/^GITLEAKS_IMAGE=zricethezav\/gitleaks:v\d+\.\d+\.\d+$/m')
        ->toMatch('/^TRIVY_IMAGE=aquasec\/trivy:\d+\.\d+\.\d+$/m');
});

test('every Trivy exception has a reason, an acceptance and an expiry at most 90 days ahead', function () {
    $lines = explode("\n", repoFile('.trivyignore'));
    $problems = [];

    foreach ($lines as $i => $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }
        $previous = trim($lines[$i - 1] ?? '');
        if (! preg_match('/^\S+ exp:(\d{4}-\d{2}-\d{2})$/', $line, $m)) {
            $problems[] = 'line '.($i + 1).': missing exp:YYYY-MM-DD';

            continue;
        }
        if (strtotime($m[1]) > strtotime('+90 days')) {
            $problems[] = 'line '.($i + 1).': expiry more than 90 days ahead';
        }
        if (! preg_match('/^# .+: .+\. Accepted by .+, \d{4}-\d{2}-\d{2}\.$/', $previous)) {
            $problems[] = 'line '.($i + 1).': the comment line above must give target, reason, who accepted it and when';
        }
    }

    expect($problems)->toBe([]);
});

describe('the CI workflow', function () {
    beforeEach(function () {
        $this->workflow = repoFile('.github/workflows/ci.yml');
    });

    test('runs every required check as a job', function () {
        preg_match_all('/^    name: (.+)$/m', $this->workflow, $jobNames);

        expect(requiredCheckNames())->not->toBeEmpty()
            ->and(array_diff(requiredCheckNames(), $jobNames[1]))->toBe([]);
    });

    test('pins every third-party action to a full commit SHA', function () {
        preg_match_all('/uses:\s*([^\s#]+)/', $this->workflow.repoFile('.github/actions/setup-stack/action.yml'), $uses);
        $unpinned = array_filter($uses[1], fn (string $use) => ! str_starts_with($use, './') && ! preg_match('/@[0-9a-f]{40}$/', $use));

        expect($uses[1])->not->toBeEmpty()->and(array_values($unpinned))->toBe([]);
    });

    test('has read-only permissions, no secrets, no privileged trigger and no deployment', function () {
        expect($this->workflow)->toMatch('/^permissions:\n  contents: read$/m')
            ->not->toMatch('/\$\{\{\s*secrets\./')
            ->not->toContain('pull_request_target')
            ->not->toMatch('/^\s+environment:/m')
            ->not->toMatch('/^  [a-z0-9_-]*deploy[a-z0-9_-]*:/mi')
            ->not->toContain('write-all');
    });

    test('runs the isolation group as its own step', function () {
        expect($this->workflow)->toContain('run: make isolation');
    });

    test('runs the documented scanners and the dependency policy', function () {
        expect($this->workflow)
            ->toContain('scripts/scan.sh gitleaks')
            ->toContain('scripts/scan.sh trivy')
            ->toContain('scripts/scan.sh audit')
            ->toContain('make deps-policy')
            ->toContain('make docs-integrity')
            ->toContain('make test-hooks')
            ->toContain('make e2e');
    });
});

test('the Trivy gate fails on HIGH and CRITICAL with exceptions only from .trivyignore', function () {
    expect(repoFile('scripts/scan.sh'))
        ->toContain('--severity HIGH,CRITICAL --exit-code 1 --ignorefile /src/.trivyignore')
        ->not->toContain('--ignore-unfixed');
});
