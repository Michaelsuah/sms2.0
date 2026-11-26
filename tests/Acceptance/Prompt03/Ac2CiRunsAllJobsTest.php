<?php

declare(strict_types=1);

// Prompt 03 AC2: CI runs all jobs on a pull request and they are green. The green run is evidence recorded from
// GitHub (docs/evidence/PROMPT_03/). This test proves the workflow runs on pull requests to main and contains the
// jobs the prompt requires. SEC-07, OPS-02.

test('AC2: the workflow runs on every pull request to main', function () {
    expect((string) file_get_contents(base_path('.github/workflows/ci.yml')))
        ->toMatch("/^on:\n  pull_request:\n    branches: \[main\]$/m");
});

test('AC2: the workflow has every job the prompt requires', function (string $job, string $runs) {
    $workflow = (string) file_get_contents(base_path('.github/workflows/ci.yml'));

    expect($workflow)->toContain("    name: {$job}\n")->toContain($runs);
})->with([
    'lint (Pint)' => ['Lint (Pint)', 'run: make lint'],
    'static analysis (PHPStan)' => ['Static analysis (PHPStan)', 'run: make stan'],
    'tests (Pest, test stack)' => ['Tests (Pest)', 'run: make pest'],
    'isolation group step' => ['Tests (Pest)', 'run: make isolation'],
    'hook test suite' => ['Claude Code hook tests', 'run: make test-hooks'],
    'frontend build' => ['Frontend build and dependency policy', 'run: make npm-build'],
    'e2e (Playwright)' => ['E2E (Playwright + axe)', 'run: make e2e'],
    'security (Gitleaks)' => ['Security scanners', 'run: scripts/scan.sh gitleaks'],
    'security (Trivy)' => ['Security scanners', 'run: scripts/scan.sh trivy'],
    'security (audits)' => ['Security scanners', 'run: scripts/scan.sh audit'],
    'docs integrity' => ['Docs integrity', 'run: make docs-integrity'],
]);

test('AC2: composer and npm are cached and junit, coverage and the Playwright report are uploaded', function () {
    $workflow = (string) file_get_contents(base_path('.github/workflows/ci.yml'));
    $setup = (string) file_get_contents(base_path('.github/actions/setup-stack/action.yml'));

    expect($setup)->toContain("vendor\n          node_modules")->toContain("hashFiles('composer.lock', 'package-lock.json')")
        ->and($workflow)
        ->toContain('docs/evidence/latest/pest/')
        ->toContain('docs/evidence/latest/coverage/')
        ->toContain('path: docs/evidence/latest/playwright/');
});
