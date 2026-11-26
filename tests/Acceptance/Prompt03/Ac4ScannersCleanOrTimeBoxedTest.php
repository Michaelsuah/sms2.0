<?php

declare(strict_types=1);

// Prompt 03 AC4: Gitleaks and Trivy are clean or have time-boxed documented exceptions (SEC-02, SEC-07, §18.5).
// The scanner reports are the evidence (docs/evidence/PROMPT_03/). This test proves that no exception exists
// outside the allowed, time-boxed form, and that the gates cannot pass by being switched off.

test('AC4: every Trivy exception is time-boxed and documented', function () {
    $lines = explode("\n", (string) file_get_contents(base_path('.trivyignore')));
    $undocumented = [];

    foreach ($lines as $i => $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }
        $documented = preg_match('/^\S+ exp:\d{4}-\d{2}-\d{2}$/', $line)
            && preg_match('/^# .+: .+\. Accepted by .+, \d{4}-\d{2}-\d{2}\.$/', trim($lines[$i - 1] ?? ''));
        if (! $documented) {
            $undocumented[] = $line;
        }
    }

    expect($undocumented)->toBe([]);
});

test('AC4: Trivy fails on HIGH and CRITICAL for fs, config and the app image, with no blanket exception', function () {
    $scan = (string) file_get_contents(base_path('scripts/scan.sh'));

    expect($scan)
        ->toContain('COMMON=(--severity HIGH,CRITICAL --exit-code 1 --ignorefile /src/.trivyignore')
        ->toContain('trivy fs "${COMMON[@]}"')
        ->toContain('trivy config "${COMMON[@]}"')
        ->toContain('trivy image "${COMMON[@]}"')
        ->toContain('docker save sms20-app:dev')
        ->not->toContain('--ignore-unfixed')
        ->not->toContain('--skip-update');
});

test('AC4: Gitleaks scans the git history with the default rules and fails on a finding', function () {
    expect((string) file_get_contents(base_path('scripts/scan.sh')))
        ->toContain('git /repo --config /repo/.gitleaks.toml --redact --no-banner --exit-code 1')
        ->and((string) file_get_contents(base_path('.gitleaks.toml')))->toContain("[extend]\nuseDefault = true");
});

test('AC4: Gitleaks also runs before each commit', function () {
    expect((string) file_get_contents(base_path('scripts/git-hooks/pre-commit')))
        ->toContain('git --pre-commit --staged')
        ->toContain('--exit-code 1');
});
