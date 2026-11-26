<?php

declare(strict_types=1);

// Prompt 03 AC1: `make test` and `make e2e` pass locally. The runs themselves are the evidence
// (docs/evidence/PROMPT_03/); this test proves the targets contain every required gate, so a green run means
// all of them ran. SEC-07, OPS-02, UI-03.

function makefileRecipe(string $target): string
{
    $makefile = (string) file_get_contents(base_path('Makefile'));
    preg_match('/^'.preg_quote($target, '/').':[^\n]*\n((?:\t[^\n]*\n)*)/m', $makefile, $m);

    return $m[0] ?? '';
}

test('AC1: make test runs test-fast and then e2e', function () {
    expect(makefileRecipe('test'))->toStartWith('test: test-fast e2e ');
});

test('AC1: make test-fast runs the hook tests, Gitleaks, Pint, PHPStan, Pest with coverage and the isolation group', function () {
    $makefile = (string) file_get_contents(base_path('Makefile'));

    expect(makefileRecipe('test-fast'))
        ->toContain('tests/hooks/run.sh && tests/hooks/self-test.sh')
        ->toContain('scripts/scan.sh gitleaks')
        ->toContain("XDEBUG_MODE=coverage app sh -c '$(PINT) && $(PHPSTAN) && $(PEST_MAIN) && $(PEST_ISO)'")
        ->and($makefile)
        ->toContain('PINT       := vendor/bin/pint --test')
        ->toContain('PHPSTAN    := vendor/bin/phpstan analyse')
        ->toContain('PEST_MAIN  := php artisan test --parallel --exclude-group=isolation --coverage-clover')
        ->toContain('&& php scripts/coverage-gate.php')
        ->toContain('PEST_ISO   := php artisan test --group=isolation');
});

test('AC1: make e2e runs Playwright in the test stack', function () {
    expect(makefileRecipe('e2e'))->toContain('$(TEST) --profile browser run --rm --quiet-pull playwright');
});

test('AC1: Playwright has the desktop-chromium and 360x640 throttled mobile projects', function () {
    $config = (string) file_get_contents(base_path('playwright.config.ts'));

    expect($config)
        ->toContain("name: 'desktop-chromium'")
        ->toContain("name: 'mobile'")
        ->toContain('viewport: { width: 360, height: 640 }')
        ->toContain("network: '3g'")
        ->and(base_path('tests/e2e/smoke.spec.ts'))->toBeFile()
        ->and((string) file_get_contents(base_path('tests/e2e/smoke.spec.ts')))->toContain('expectNoSeriousA11yViolations');
});
