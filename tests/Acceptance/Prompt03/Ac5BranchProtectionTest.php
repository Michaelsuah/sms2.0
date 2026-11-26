<?php

declare(strict_types=1);

// Prompt 03 AC5: branch protection is applied or documented. This test proves the documentation states the
// required checks, one review and no force-push to main, and that the checks match the CI jobs.

test('AC5: branch protection is documented with one review, required checks and no force-push', function () {
    expect((string) file_get_contents(base_path('docs/engineering/branch-protection.md')))
        ->toContain('| Required approving reviews | **1**')
        ->toContain('| Allow force pushes | **No** |')
        ->toContain('| Require status checks to pass | Yes')
        ->toContain('<!-- required-checks:start -->');
});

test('AC5: every documented required check is a CI job', function () {
    preg_match('/<!-- required-checks:start -->(.*?)<!-- required-checks:end -->/s', (string) file_get_contents(base_path('docs/engineering/branch-protection.md')), $m);
    preg_match_all('/^\| `([^`]+)` \|/m', $m[1], $checks);
    $workflow = (string) file_get_contents(base_path('.github/workflows/ci.yml'));

    expect($checks[1])->toHaveCount(9)
        ->each(fn ($check) => $check->toBeString()->and($workflow)->toContain("    name: {$check->value}\n"));
});

test('AC5: a script applies the documented protection only after confirmation', function () {
    expect((string) file_get_contents(base_path('scripts/apply-branch-protection.sh')))
        ->toContain('read -r -p')
        ->toContain('allow_force_pushes: false')
        ->toContain('required_approving_review_count: 1');
});
